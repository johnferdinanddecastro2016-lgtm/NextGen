<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\ResortSetting;
use App\Models\Resource;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class DocumentSystemFlowTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_home_and_role_access_match_document(): void
    {
        $this->get(route('home'))->assertRedirectToRoute('login');
        $this->get(route('login'))->assertOk()->assertSee('Sign in');
        $customer = User::factory()->create(['role' => 'user']);

        $this->actingAs($customer)->get(route('bookings.create'))->assertForbidden();
        $this->post(route('bookings.store'), [])->assertForbidden();
        $this->postJson('/api/v1/reservations', [])->assertForbidden();
        $this->postJson('/api/v1/bookings', [])->assertForbidden();
        $this->get(route('guests.index'))->assertForbidden();
        $this->get(route('reports.index'))->assertForbidden();
    }

    #[TestWith(['staff'])]
    #[TestWith(['manager'])]
    #[TestWith(['owner'])]
    public function test_staff_creates_pending_booking_with_guest_consent_and_customer_link(string $role): void
    {
        Notification::fake();
        $this->travelTo('2026-11-10 10:00:00');
        $staff = User::factory()->create(['role' => $role]);
        $customer = User::factory()->create(['role' => 'user']);
        $room = Resource::factory()->create(['rate' => 1000]);

        $this->actingAs($staff)->post(route('bookings.store'), $this->bookingData($room) + ['customer_user_id' => $customer->id])->assertSessionHasNoErrors();

        $booking = Booking::sole();
        $this->assertSame('pending', $booking->status);
        $this->assertSame($staff->id, $booking->created_by);
        $this->assertSame($customer->id, $booking->customer_user_id);
        $this->assertNotNull($booking->privacy_consented_at);
        $this->assertSame('2000.00', $booking->total_amount);
        $this->assertDatabaseHas('customers', ['id' => $booking->customer_id, 'phone' => '09171234567']);
        $this->assertDatabaseHas('activities', ['type' => 'booking_created', 'subject_id' => $booking->id]);
        $this->assertDatabaseHas('notification_deliveries', ['booking_id' => $booking->id, 'event' => 'pending']);
        $this->actingAs($customer)->get(route('my-booking'))->assertOk()->assertSee('Guest Example')->assertDontSee('New reservation');
        $this->get(route('bookings.show', $booking))->assertOk();
    }

    #[TestWith(['gcash'])]
    #[TestWith(['bank_transfer'])]
    #[TestWith(['card'])]
    public function test_confirmation_allows_payment_but_unverified_transfer_blocks_arrival(string $method): void
    {
        Notification::fake();
        Storage::fake('local');
        $staff = User::factory()->create(['role' => 'staff']);
        $booking = Booking::factory()->create(['status' => 'pending', 'payment_method' => $method, 'total_amount' => 2000, 'deposit_amount' => 700]);

        $this->actingAs($staff)->put(route('bookings.update', $booking), ['status' => 'confirmed'])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('payments', 0);
        $this->post(route('payments.store'), ['booking_id' => $booking->id, 'method' => $method, 'amount' => 700, 'reference' => 'VERIFIED123', 'receipt' => UploadedFile::fake()->image('receipt.jpg')])->assertSessionHasNoErrors();
        $payment = Payment::sole();
        $this->assertSame('pending', $payment->status);
        Storage::disk('local')->assertExists($payment->receipt_path);
        $this->put(route('bookings.update', $booking), ['status' => 'checked-in'])->assertSessionHasErrors('status');
        $this->patch(route('payments.review', $payment), ['status' => 'paid', 'review_notes' => 'Verified against received provider transaction'])->assertSessionHasNoErrors();
        $this->put(route('bookings.update', $booking), ['status' => 'confirmed'])->assertSessionHasNoErrors();

        $this->assertSame('confirmed', $booking->fresh()->status);
        $this->assertSame('paid', $payment->fresh()->status);
        $this->put(route('bookings.update', $booking), ['status' => 'checked-in'])->assertSessionHasErrors('status');
        $this->post(route('payments.store'), ['booking_id' => $booking->id, 'method' => 'cash', 'amount' => 1300])->assertSessionHasNoErrors();
        $this->put(route('bookings.update', $booking), ['status' => 'checked-in'])->assertSessionHasNoErrors();
        $this->assertSame('checked-in', $booking->fresh()->status);
        $this->assertDatabaseHas('notification_deliveries', ['booking_id' => $booking->id, 'event' => 'confirmed']);
    }

    public function test_cash_and_remaining_balance_are_checked_before_arrival(): void
    {
        Notification::fake();
        $staff = User::factory()->create(['role' => 'staff']);
        $booking = Booking::factory()->create(['status' => 'pending', 'payment_method' => 'cash', 'total_amount' => 2000, 'deposit_amount' => 700]);

        $this->actingAs($staff)->post(route('payments.store'), ['booking_id' => $booking->id, 'method' => 'cash', 'amount' => 700])->assertSessionHasNoErrors();
        $this->put(route('bookings.update', $booking), ['status' => 'confirmed'])->assertSessionHasNoErrors();
        $this->put(route('bookings.update', $booking), ['status' => 'checked-in'])->assertSessionHasErrors('status');
        $this->post(route('payments.store'), ['booking_id' => $booking->id, 'method' => 'cash', 'amount' => 1300])->assertSessionHasNoErrors();
        $this->put(route('bookings.update', $booking), ['status' => 'checked-in'])->assertSessionHasNoErrors();

        $this->assertSame('checked-in', $booking->fresh()->status);
    }

    public function test_guest_fields_and_consent_are_required(): void
    {
        $staff = User::factory()->create(['role' => 'staff']);
        $room = Resource::factory()->create();

        $this->actingAs($staff)->post(route('bookings.store'), array_replace($this->bookingData($room), ['guest_phone' => '', 'guest_address' => '', 'privacy_consent' => false]))->assertSessionHasErrors(['guest_phone', 'guest_address', 'privacy_consent']);

        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_guest_directory_saves_guest_and_prefills_booking(): void
    {
        $staff = User::factory()->create(['role' => 'staff']);

        $this->actingAs($staff)->post(route('guests.store'), ['name' => 'Guest Example', 'email' => 'guest@example.test', 'phone' => '09171234567', 'address' => 'Manila'])->assertSessionHasNoErrors();

        $guest = Customer::sole();
        $this->get(route('guests.index'))->assertOk()->assertSee('Guest Example');
        $this->get(route('bookings.create', ['guest_id' => $guest->id]))->assertOk()->assertSee('guest@example.test');
        $this->assertDatabaseHas('activities', ['type' => 'guest_created', 'subject_id' => $guest->id]);
    }

    public function test_registered_phone_and_reference_allow_guest_rescheduling(): void
    {
        Notification::fake();
        $this->travelTo('2026-11-10 10:00:00');
        $booking = Booking::factory()->create(['guest_phone' => '09171234567', 'check_in' => '2026-12-01', 'check_out' => '2026-12-03']);

        $this->post(route('customer.reservation.lookup'), ['reference' => $booking->reference, 'phone' => 'wrong'])->assertNotFound();
        $this->post(route('customer.reservation.lookup'), ['reference' => $booking->reference, 'phone' => '+63 917 123 4567'])->assertRedirectToRoute('customer.reservation');
        $this->get(route('customer.reservation'))->assertOk()->assertSee($booking->reference);
        $this->post(route('customer.reservation.change'), ['reference' => $booking->reference, 'phone' => '09171234567', 'action' => 'reschedule', 'check_in' => '2026-12-05', 'check_out' => '2026-12-07'])->assertRedirectToRoute('customer.reservation');

        $this->assertSame('2026-12-05', $booking->fresh()->check_in->toDateString());
    }

    public function test_upcoming_bookings_prevent_room_removal(): void
    {
        $staff = User::factory()->create(['role' => 'staff']);
        $booking = Booking::factory()->create();

        $this->actingAs($staff)->deleteJson('/api/v1/resources/'.$booking->resource_id)->assertUnprocessable()->assertJsonValidationErrors('resource');

        $this->assertModelExists($booking->resource);
    }

    public function test_owner_assigns_roles_and_manager_cannot_create_owner(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $manager = User::factory()->create(['role' => 'manager']);
        $data = ['name' => 'Team Member', 'username' => 'team_member', 'email' => 'team@example.test', 'password' => 'very-secure-password', 'password_confirmation' => 'very-secure-password', 'role' => 'manager'];

        $this->actingAs($owner)->post(route('users.store'), $data)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['username' => 'team_member', 'role' => 'manager']);
        $this->actingAs($manager)->post(route('users.store'), array_replace($data, ['username' => 'new_owner', 'email' => 'owner2@example.test', 'role' => 'owner']))->assertForbidden();
    }

    public function test_staff_api_confirmation_does_not_verify_pending_payments(): void
    {
        Notification::fake();
        $this->travelTo('2026-11-10 10:00:00');
        $staff = User::factory()->create(['role' => 'staff']);
        $room = Resource::factory()->create(['rate' => 1000]);

        $response = $this->actingAs($staff)->postJson('/api/v1/bookings', array_replace($this->bookingData($room), ['payment_method' => 'gcash']))->assertCreated()->assertJsonPath('status', 'pending');
        $booking = Booking::findOrFail($response->json('id'));
        $this->postJson('/api/v1/payments', ['booking_id' => $booking->id, 'method' => 'gcash', 'amount' => 700, 'reference' => 'APIREF123', 'paid_at' => today()->toDateString(), 'status' => 'paid'])->assertCreated()->assertJsonPath('status', 'pending');
        $this->patchJson('/api/v1/bookings/'.$booking->id, ['status' => 'confirmed'])->assertOk()->assertJsonPath('status', 'confirmed');
        $payment = Payment::sole();
        $this->assertSame('pending', $payment->status);
        $this->patchJson('/api/v1/bookings/'.$booking->id, ['status' => 'checked-in'])->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->patchJson('/api/v1/payments/'.$payment->id, ['status' => 'paid', 'review_notes' => 'Verified received transfer'])->assertOk();
        $this->patchJson('/api/v1/bookings/'.$booking->id, ['status' => 'confirmed'])->assertOk()->assertJsonPath('status', 'confirmed');
    }

    public function test_linked_customer_can_submit_proof_only_after_staff_confirmation(): void
    {
        Storage::fake('local');
        config(['services.paymongo.secret_key' => null, 'payments.gcash.number' => '09171234567', 'payments.gcash.account_name' => 'Resort']);
        $staff = User::factory()->create(['role' => 'staff']);
        $customer = User::factory()->create(['role' => 'user']);
        $other = User::factory()->create(['role' => 'user']);
        $booking = Booking::factory()->create(['created_by' => $staff->id, 'customer_user_id' => $customer->id, 'status' => 'pending', 'payment_method' => 'gcash']);

        $this->actingAs($customer)->post(route('payments.submit', $booking), ['method' => 'gcash', 'amount' => 1000, 'reference' => '1234567890123', 'receipt' => UploadedFile::fake()->image('proof.jpg')])->assertSessionHasErrors('method');
        $this->assertDatabaseCount('payments', 0);
        Storage::disk('local')->assertDirectoryEmpty('payment-receipts');
        $this->actingAs($staff)->put(route('bookings.update', $booking), ['status' => 'confirmed'])->assertSessionHasNoErrors();
        $this->actingAs($customer)->post(route('payments.submit', $booking), ['method' => 'gcash', 'amount' => 5000, 'reference' => '1234567890123', 'receipt' => UploadedFile::fake()->image('proof.jpg')])->assertSessionHasNoErrors();

        $payment = Payment::sole();
        $this->assertSame('pending', $payment->status);
        $this->get(route('payments.receipt', $payment))->assertOk()->assertDownload();
        $this->actingAs($other)->get(route('bookings.show', $booking))->assertNotFound();
        $this->get(route('payments.receipt', $payment))->assertNotFound();
    }

    public function test_owner_can_configure_resort_contacts_and_policies(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $data = array_intersect_key(ResortSetting::values(), array_flip(['resort_name', 'introduction', 'contact_phone', 'contact_email', 'address', 'check_in_time', 'check_out_time', 'cancellation_notice_hours', 'reschedule_notice_hours', 'booking_terms', 'cancellation_policy', 'rescheduling_policy', 'privacy_notice']));
        $data = array_replace($data, ['contact_phone' => '09171234567', 'contact_email' => 'resort@example.test', 'address' => 'Manila', 'booking_terms' => 'Verified deposit required.']);

        $this->actingAs($owner)->get(route('settings.resort'))->assertOk();
        $this->put(route('settings.resort.update'), $data)->assertSessionHasNoErrors()->assertRedirectToRoute('settings.resort');
        $this->assertDatabaseHas('resort_settings', ['key' => 'booking_terms', 'value' => 'Verified deposit required.']);
        $this->actingAs(User::factory()->create(['role' => 'staff']))->put(route('settings.resort.update'), $data)->assertForbidden();
    }

    public function test_signed_provider_event_verifies_payment_once_without_confirming_booking(): void
    {
        config(['services.paymongo.secret_key' => 'sk_test_fixture', 'services.paymongo.webhook_secret' => 'fixture-secret']);
        $booking = Booking::factory()->create(['status' => 'pending', 'payment_method' => 'gcash', 'total_amount' => 2000]);
        $payment = Payment::create(['booking_id' => $booking->id, 'amount' => 700, 'method' => 'gcash', 'status' => 'pending', 'provider_session_id' => 'cs_fixture']);
        $payload = json_encode(['data' => ['type' => 'event', 'attributes' => ['type' => 'checkout_session.payment.paid', 'data' => ['id' => 'cs_fixture', 'attributes' => ['payments' => [['id' => 'pay_fixture', 'attributes' => ['status' => 'paid', 'amount' => 70000, 'currency' => 'PHP']]]]]]]], JSON_THROW_ON_ERROR);
        $timestamp = (string) time();
        $signature = 't='.$timestamp.',te='.hash_hmac('sha256', $timestamp.'.'.$payload, 'fixture-secret');

        $this->call('POST', route('webhooks.paymongo'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_PAYMONGO_SIGNATURE' => 'invalid'], $payload)->assertUnauthorized();
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $this->call('POST', route('webhooks.paymongo'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_PAYMONGO_SIGNATURE' => $signature], $payload)->assertOk();
        }
        $this->assertSame('paid', $payment->fresh()->status);
        $this->assertSame('pending', $booking->fresh()->status);
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('activities', 1);
    }

    /** @return array<string, mixed> */
    private function bookingData(Resource $room): array
    {
        return ['resource_id' => $room->id, 'guest_name' => 'Guest Example', 'guest_email' => 'guest@example.test', 'guest_phone' => '09171234567', 'guest_address' => 'Manila', 'check_in' => '2026-12-01', 'check_out' => '2026-12-03', 'guests' => 2, 'payment_method' => 'cash', 'privacy_consent' => true];
    }
}
