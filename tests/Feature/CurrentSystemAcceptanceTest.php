<?php

namespace Tests\Feature;

use App\BookingStatusNotification;
use App\BookingWorkflow;
use App\Models\Activity;
use App\Models\Booking;
use App\Models\Notification as CustomerNotice;
use App\Models\Resource;
use App\Models\User;
use App\Notifications\LoginOtpNotification;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class CurrentSystemAcceptanceTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function otpCode(): string
    {
        $code = '';
        Notification::assertSentOnDemand(LoginOtpNotification::class, function ($notification, $channels, $notifiable) use (&$code): bool {
            preg_match('/\\b[0-9]{6}\\b/', implode(' ', $notification->toMail($notifiable)->introLines), $matches);
            $code = $matches[0] ?? '';

            return $code !== '' && in_array('mail', $channels, true);
        });

        return $code;
    }

    private function prepareOtp(): User
    {
        config(['mail.default' => 'smtp', 'mail.from.address' => 'sender@example.test', 'mail.mailers.smtp.username' => 'sender@example.test', 'mail.mailers.smtp.password' => 'fake-app-password']);
        Notification::fake();

        return User::factory()->unverified()->create(['role' => 'user']);
    }

    public function test_customer_password_alone_does_not_log_in_and_email_receives_otp(): void
    {
        $user = $this->prepareOtp();
        $this->post(route('login.submit'), ['login' => $user->email, 'password' => 'password'])->assertRedirectToRoute('login.otp');
        $this->assertGuest();
        $this->assertMatchesRegularExpression('/^[0-9]{6}$/', $this->otpCode());
        $this->assertNull($user->fresh()->email_verified_at);
        $this->get(route('login.otp'))->assertOk()->assertSee('Verify and sign in');
    }

    #[TestWith([null])]
    #[TestWith(['customer.notifications'])]
    public function test_correct_otp_verifies_email_and_opens_rooms_and_facilities(?string $intendedRoute): void
    {
        $user = $this->prepareOtp();
        if ($intendedRoute !== null) {
            $this->withSession(['url.intended' => route($intendedRoute)]);
        }
        $this->post(route('login.submit'), ['login' => $user->email, 'password' => 'password']);
        $this->post(route('login.otp.verify'), ['code' => $this->otpCode()])->assertRedirectToRoute('resources.index')->assertSessionMissing('url.intended');
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_wrong_otp_does_not_verify_email_or_authenticate(): void
    {
        $user = $this->prepareOtp();
        $this->post(route('login.submit'), ['login' => $user->email, 'password' => 'password']);
        $code = $this->otpCode() === '111111' ? '222222' : '111111';
        $this->post(route('login.otp.verify'), ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_expired_otp_is_rejected(): void
    {
        $user = $this->prepareOtp();
        $this->post(route('login.submit'), ['login' => $user->email, 'password' => 'password']);
        $code = $this->otpCode();
        $this->travel(6)->minutes();
        $this->post(route('login.otp.verify'), ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_otp_cannot_be_used_by_a_different_session(): void
    {
        $user = $this->prepareOtp();
        $this->post(route('login.submit'), ['login' => $user->email, 'password' => 'password']);
        $code = $this->otpCode();
        $this->flushSession();
        $this->post(route('login.otp.verify'), ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_otp_resend_cooldown_prevents_duplicate_emails(): void
    {
        $user = $this->prepareOtp();
        $this->post(route('login.submit'), ['login' => $user->email, 'password' => 'password']);
        $this->post(route('login.otp.resend'))->assertSessionHasErrors('code');
        Notification::assertSentOnDemandTimes(LoginOtpNotification::class, 1);
    }

    public function test_disabled_account_cannot_complete_pending_otp(): void
    {
        $user = $this->prepareOtp();
        $this->post(route('login.submit'), ['login' => $user->email, 'password' => 'password']);
        $code = $this->otpCode();
        $user->update(['is_active' => false]);
        $this->post(route('login.otp.verify'), ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_changed_password_invalidates_pending_otp(): void
    {
        $user = $this->prepareOtp();
        $this->post(route('login.submit'), ['login' => $user->email, 'password' => 'password']);
        $code = $this->otpCode();
        $user->update(['password' => 'ChangedPassword123!']);
        $this->post(route('login.otp.verify'), ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_missing_email_configuration_cannot_silently_bypass_otp(): void
    {
        $user = User::factory()->unverified()->create(['role' => 'user']);
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.username' => null, 'mail.mailers.smtp.password' => null]);
        $this->post(route('login.submit'), ['login' => $user->email, 'password' => 'password'])->assertSessionHasErrors('login');
        $this->assertGuest();
    }

    public function test_customer_api_login_does_not_bypass_otp(): void
    {
        $user = $this->prepareOtp();
        $this->postJson('/api/v1/login', ['login' => $user->email, 'password' => 'password'])->assertOk()->assertJsonPath('otp_required', true);
        $this->assertGuest();
        $this->otpCode();
    }

    public function test_otp_return_to_deleted_booking_goes_to_booking_form(): void
    {
        $user = $this->prepareOtp();
        $this->withSession(['url.intended' => route('bookings.show', 999999)])->post(route('login.submit'), ['login' => $user->email, 'password' => 'password']);
        $this->post(route('login.otp.verify'), ['code' => $this->otpCode()])->assertRedirectToRoute('resources.index');
    }

    #[TestWith(['owner'])]
    #[TestWith(['manager'])]
    #[TestWith(['staff'])]
    public function test_customer_book_now_is_forbidden_to_staff_roles(string $role): void
    {
        $actor = User::factory()->create(['role' => $role]);
        $this->actingAs($actor)->get(route('customer.book'))->assertForbidden();
        $this->post(route('customer.book.store'), [])->assertForbidden();
    }

    public function test_guest_book_now_requires_login(): void
    {
        $this->get(route('customer.book'))->assertRedirectToRoute('login');
    }

    private function bookingData(Resource $room): array
    {
        return ['resource_id' => $room->id, 'guest_name' => 'QA Guest', 'guest_email' => 'fake@example.test', 'guest_phone' => '09171234567', 'guest_address' => 'Manila', 'check_in' => today()->addDays(20)->toDateString(), 'check_out' => today()->addDays(21)->toDateString(), 'guests' => 2, 'payment_method' => 'gcash', 'privacy_consent' => true];
    }

    public function test_customer_booking_uses_verified_account_email_and_starts_pending_without_notice(): void
    {
        Notification::fake();
        $user = User::factory()->create(['role' => 'user']);
        $room = Resource::factory()->create();
        $this->actingAs($user)->post(route('customer.book.store'), $this->bookingData($room) + ['status' => 'confirmed', 'total_amount' => 1])
            ->assertRedirectToRoute('customer.reservation')->assertSessionHasNoErrors();
        $booking = Booking::sole();
        $this->assertSame($user->email, $booking->guest_email);
        $this->assertSame('pending', $booking->status);
        $this->assertSame($user->id, $booking->customer_user_id);
        $this->assertSame('2500.00', $booking->total_amount);
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_unverified_customer_cannot_submit_booking(): void
    {
        $user = User::factory()->unverified()->create(['role' => 'user']);
        $room = Resource::factory()->create();
        $this->actingAs($user)->post(route('customer.book.store'), $this->bookingData($room))->assertSessionHasErrors('guest_email');
        $this->assertDatabaseCount('bookings', 0);
    }

    #[TestWith(['gcash'])]
    #[TestWith(['bank_transfer'])]
    public function test_staff_confirmation_before_payment_sends_exactly_one_pay_now_notice(string $method): void
    {
        Notification::fake();
        $staff = User::factory()->create(['role' => 'staff']);
        $user = User::factory()->create(['role' => 'user']);
        $booking = Booking::factory()->create(['customer_user_id' => $user->id, 'payment_method' => $method, 'status' => 'pending']);
        $this->actingAs($staff)->put(route('bookings.update', $booking), ['status' => 'confirmed'])->assertSessionHasNoErrors();
        $this->assertSame('confirmed', $booking->fresh()->status);
        $this->assertDatabaseCount('payments', 0);
        $this->put(route('bookings.update', $booking), ['status' => 'confirmed'])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('notifications', 1);
        $this->assertSame('Booking confirmed', CustomerNotice::sole()->title);
        Notification::assertSentOnDemand(BookingStatusNotification::class, fn ($notice) => $notice->status === 'confirmed');
        $message = (new BookingStatusNotification($booking->id, 'confirmed', $booking->resource->name, $booking->check_in->toDateString(), $booking->check_out->toDateString()))->toMail(new \stdClass);
        $this->assertStringContainsString('Please pay now', $message->subject);
    }

    public function test_pending_booking_does_not_accept_customer_payment(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $booking = Booking::factory()->create(['customer_user_id' => $user->id, 'payment_method' => 'cash', 'status' => 'pending']);
        $this->actingAs($user)->post(route('payments.submit', $booking), ['method' => 'cash'])->assertSessionHasErrors('method');
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_check_in_is_blocked_when_confirmed_booking_is_unpaid(): void
    {
        Notification::fake();
        $staff = User::factory()->create(['role' => 'staff']);
        $booking = Booking::factory()->create(['status' => 'confirmed']);
        $this->actingAs($staff)->put(route('bookings.update', $booking), ['status' => 'checked-in'])->assertSessionHasErrors('status');
        $this->assertSame('confirmed', $booking->fresh()->status);
    }

    public function test_upcoming_confirmed_reservation_sets_room_booked_and_cancellation_releases_it(): void
    {
        Notification::fake();
        $staff = User::factory()->create(['role' => 'staff']);
        $booking = Booking::factory()->create(['status' => 'pending']);
        $this->actingAs($staff)->put(route('bookings.update', $booking), ['status' => 'confirmed'])->assertSessionHasNoErrors();
        $this->assertSame('booked', $booking->resource->fresh()->status);
        $this->post(route('bookings.cancel', $booking), ['cancellation_reason' => 'QA cancellation'])->assertSessionHasNoErrors();
        $this->assertSame('available', $booking->resource->fresh()->status);
    }

    public function test_nonoverlapping_cottage_stays_do_not_artificially_exhaust_inventory(): void
    {
        $cottage = Resource::factory()->create(['type' => 'Cottage', 'quantity' => 4]);
        Booking::factory()->create(['resource_id' => $cottage->id, 'status' => 'confirmed', 'units' => 2, 'check_in' => today()->addDays(5), 'check_out' => today()->addDays(6)]);
        Booking::factory()->create(['resource_id' => $cottage->id, 'status' => 'confirmed', 'units' => 2, 'check_in' => today()->addDays(7), 'check_out' => today()->addDays(8)]);
        app(BookingWorkflow::class)->syncAvailability($cottage);
        $this->assertSame('available', $cottage->fresh()->status);
    }

    public function test_activity_date_filter_is_inclusive_and_paginates_ten_records(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $this->travelTo('2026-11-10 23:59:59');
        for ($number = 1; $number <= 12; $number++) {
            Activity::create(['user_id' => $owner->id, 'type' => 'qa_event', 'description' => 'Included-'.$number, 'created_at' => '2026-11-10 23:59:59', 'updated_at' => '2026-11-10 23:59:59']);
        }
        $this->travelTo('2026-11-11 00:00:00');
        Activity::create(['type' => 'qa_event', 'description' => 'Excluded']);
        $this->actingAs($owner)->get(route('activity-log', ['date_from' => '2026-11-10', 'date_to' => '2026-11-10']))
            ->assertOk()->assertViewHas('activities', fn ($rows) => $rows->perPage() === 10 && $rows->count() === 10 && $rows->total() === 12)
            ->assertDontSee('Excluded')->assertSee('date_from=2026-11-10', false);
    }

    #[TestWith([['date_from' => 'bad']])]
    #[TestWith([['date_from' => '2026-11-12', 'date_to' => '2026-11-11']])]
    public function test_activity_rejects_invalid_date_ranges(array $query): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $this->actingAs($owner)->get(route('activity-log', $query))->assertSessionHasErrors();
    }

    #[TestWith(['owner', '/owner-dashboard'])]
    #[TestWith(['owner', '/activity-log'])]
    #[TestWith(['owner', '/notifications'])]
    #[TestWith(['owner', '/settings/gcash'])]
    #[TestWith(['owner', '/settings/resort'])]
    #[TestWith(['owner', '/users'])]
    #[TestWith(['owner', '/reports'])]
    #[TestWith(['staff', '/staff-dashboard'])]
    #[TestWith(['staff', '/bookings'])]
    #[TestWith(['staff', '/guests'])]
    #[TestWith(['staff', '/payments'])]
    #[TestWith(['manager', '/dashboard'])]
    #[TestWith(['user', '/book-now'])]
    #[TestWith(['user', '/my-booking'])]
    #[TestWith(['user', '/my-payments'])]
    #[TestWith(['user', '/my-notifications'])]
    #[TestWith(['user', '/my-profile'])]
    public function test_current_role_pages_render_without_server_error(string $role, string $path): void
    {
        $user = User::factory()->create(['role' => $role]);
        $this->actingAs($user)->get($path)->assertOk();
    }

    public function test_staff_dashboard_omits_new_booking_and_settings_nav_has_one_selection(): void
    {
        $staff = User::factory()->create(['role' => 'staff']);
        $this->actingAs($staff)->get(route('staff.dashboard'))->assertOk()->assertDontSee('New booking');
        $owner = User::factory()->create(['role' => 'owner']);
        $response = $this->actingAs($owner)->get(route('settings.gcash'))->assertOk();
        $this->assertSame(1, substr_count($response->getContent(), 'aria-current="page"'));
    }

    public function test_gallery_accepts_more_than_four_images_and_appends_new_uploads(): void
    {
        Storage::fake('public');
        $owner = User::factory()->create(['role' => 'owner']);
        $room = Resource::factory()->create();
        $room->images()->create(['path' => 'existing.jpg']);
        $images = [];
        for ($image = 1; $image <= 6; $image++) {
            $images[] = UploadedFile::fake()->image('qa-'.$image.'.jpg');
        }
        $this->actingAs($owner)->put(route('resources.update', $room), [
            'name' => $room->name, 'type' => 'Room', 'rate' => 2500, 'capacity' => 4, 'status' => 'available', 'gallery' => $images,
        ])->assertSessionHasNoErrors();
        $this->assertSame(7, $room->images()->count());
        $this->get(route('resources.show', $room))->assertOk()->assertSee('photo 7 of 7')->assertSee('data-carousel-next', false);
    }
}
