<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_guest_cannot_open_or_update_profile(): void
    {
        $this->get(route('profile.edit'))->assertRedirectToRoute('login');
        $this->put(route('profile.update'), [])->assertRedirectToRoute('login');
        $this->put(route('profile.password'), [])->assertRedirectToRoute('login');
    }

    public function test_customer_sees_profile_navigation_and_no_new_reservation_button(): void
    {
        $user = User::factory()->create(['role' => 'user']);

        $this->actingAs($user)->get(route('my-booking'))->assertOk()->assertSee('My Profile')->assertDontSee('New reservation');
        $this->get(route('profile.edit'))->assertOk()->assertSee('Personal information')->assertSee('Change password')->assertSee($user->email)->assertDontSee($user->password);
    }

    #[TestWith(['owner'])]
    #[TestWith(['manager'])]
    #[TestWith(['staff'])]
    public function test_management_has_reservation_button_and_cannot_edit_customer_profile(string $role): void
    {
        $user = User::factory()->create(['role' => $role]);

        $this->actingAs($user)->get(route('bookings.index'))->assertOk()->assertSee('New reservation');
        $this->get(route('profile.edit'))->assertForbidden();
        $this->put(route('profile.update'), [])->assertForbidden();
        $this->put(route('profile.password'), [])->assertForbidden();
    }

    public function test_profile_updates_only_current_user_and_ignores_privileged_fields(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $other = User::factory()->create(['role' => 'user', 'name' => 'Other Customer']);

        $this->actingAs($user)->put(route('profile.update'), $this->details($user) + ['id' => $other->id, 'user_id' => $other->id, 'role' => 'owner', 'is_active' => false, 'password' => 'injected-password'])
            ->assertRedirectToRoute('profile.edit')->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertSame('Updated Customer', $user->name);
        $this->assertSame('09171234567', $user->phone);
        $this->assertSame('Manila', $user->address);
        $this->assertSame('user', $user->role);
        $this->assertTrue($user->is_active);
        $this->assertTrue(Hash::check('password', $user->password));
        $this->assertSame('Other Customer', $other->fresh()->name);
    }

    public function test_email_and_username_change_requires_current_password(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $details = array_replace($this->details($user), ['email' => 'updated@example.test', 'username' => 'updated_customer']);

        $this->actingAs($user)->put(route('profile.update'), $details)->assertSessionHasErrors('current_password');
        $this->put(route('profile.update'), $details + ['current_password' => 'wrong'])->assertSessionHasErrors('current_password');
        $this->put(route('profile.update'), $details + ['current_password' => 'password'])->assertRedirectToRoute('profile.edit')->assertSessionHasNoErrors();

        $this->assertSame('updated@example.test', $user->fresh()->email);
        $this->assertSame('updated_customer', $user->fresh()->username);
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_existing_email_and_username_cannot_be_taken(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $other = User::factory()->create(['role' => 'user']);

        $this->actingAs($user)->put(route('profile.update'), array_replace($this->details($user), ['email' => $other->email, 'username' => $other->username, 'current_password' => 'password']))->assertSessionHasErrors(['email', 'username']);

        $this->assertSame($user->email, $user->fresh()->email);
    }

    public function test_invalid_profile_details_are_rejected(): void
    {
        $user = User::factory()->create(['role' => 'user']);

        $this->actingAs($user)->put(route('profile.update'), ['name' => '', 'username' => 'invalid username', 'email' => 'invalid', 'phone' => str_repeat('1', 41), 'address' => str_repeat('x', 2001)])->assertSessionHasErrors(['name', 'username', 'email', 'phone', 'address']);

        $this->assertSame($user->name, $user->fresh()->name);
    }

    public function test_password_change_verifies_current_password_and_rotates_remember_token(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $oldToken = $user->remember_token;

        $this->actingAs($user)->put(route('profile.password'), ['current_password' => 'password', 'password' => 'new-secure-password', 'password_confirmation' => 'new-secure-password'])->assertRedirectToRoute('profile.edit')->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('new-secure-password', $user->fresh()->password));
        $this->assertNotSame($oldToken, $user->fresh()->remember_token);
        $this->assertAuthenticatedAs($user);
    }

    #[TestWith(['wrong', 'new-secure-password', 'new-secure-password', 'current_password'])]
    #[TestWith(['password', 'short', 'short', 'password'])]
    #[TestWith(['password', 'new-secure-password', 'different-password', 'password'])]
    public function test_invalid_password_change_keeps_existing_password(string $current, string $password, string $confirmation, string $field): void
    {
        $user = User::factory()->create(['role' => 'user']);

        $this->actingAs($user)->put(route('profile.password'), ['current_password' => $current, 'password' => $password, 'password_confirmation' => $confirmation])->assertSessionHasErrorsIn('passwordUpdate', $field);

        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    public function test_customer_uploads_private_photo_shown_in_profile_and_navigation(): void
    {
        Storage::fake('local');
        $user = User::factory()->create(['role' => 'user']);

        $this->actingAs($user)->put(route('profile.photo.update'), ['photo' => UploadedFile::fake()->image('portrait.jpg', 400, 400)])->assertRedirectToRoute('profile.edit')->assertSessionHasNoErrors();

        Storage::disk('local')->assertExists($user->fresh()->profile_photo_path);
        $user->refresh();
        $this->get(route('profile.photo'))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get(route('profile.edit'))->assertOk()->assertSee(route('profile.photo'))->assertSee('Change photo');
        $this->assertArrayNotHasKey('profile_photo_path', $user->fresh()->toArray());
    }

    public function test_replacing_photo_deletes_old_photo_after_saving_new_one(): void
    {
        Storage::fake('local');
        $user = User::factory()->create(['role' => 'user']);
        Storage::disk('local')->put('profile-photos/old.jpg', 'old-image');
        $user->forceFill(['profile_photo_path' => 'profile-photos/old.jpg'])->save();

        $this->actingAs($user)->put(route('profile.photo.update'), ['photo' => UploadedFile::fake()->image('new.png')])->assertSessionHasNoErrors();

        Storage::disk('local')->assertMissing('profile-photos/old.jpg');
        Storage::disk('local')->assertExists($user->fresh()->profile_photo_path);
    }

    public function test_invalid_or_oversized_photo_does_not_change_profile(): void
    {
        Storage::fake('local');
        $user = User::factory()->create(['role' => 'user']);

        $this->actingAs($user)->put(route('profile.photo.update'), ['photo' => UploadedFile::fake()->create('script.php', 1, 'application/x-php')])->assertSessionHasErrorsIn('profilePhoto', 'photo');
        $this->put(route('profile.photo.update'), ['photo' => UploadedFile::fake()->image('large.jpg')->size(2049)])->assertSessionHasErrorsIn('profilePhoto', 'photo');
        $this->put(route('profile.photo.update'), ['photo' => UploadedFile::fake()->image('wide.jpg', 5000, 2)])->assertSessionHasErrorsIn('profilePhoto', 'photo');

        $this->assertNull($user->fresh()->profile_photo_path);
        Storage::disk('local')->assertDirectoryEmpty('profile-photos');
    }

    public function test_photo_endpoint_never_returns_another_customers_photo(): void
    {
        Storage::fake('local');
        $owner = User::factory()->create(['role' => 'user']);
        $other = User::factory()->create(['role' => 'user']);
        $owner->forceFill(['profile_photo_path' => 'profile-photos/private.jpg'])->save();
        Storage::disk('local')->put('profile-photos/private.jpg', 'private-image');

        $this->actingAs($other)->get(route('profile.photo', ['user_id' => $owner->id]))->assertNotFound();
        $this->get(route('profile.edit'))->assertOk()->assertDontSee('private.jpg');
    }

    public function test_guests_and_staff_cannot_upload_customer_photo(): void
    {
        $this->put(route('profile.photo.update'), [])->assertRedirectToRoute('login');
        $staff = User::factory()->create(['role' => 'staff']);

        $this->actingAs($staff)->put(route('profile.photo.update'), [])->assertForbidden();
        $this->get(route('profile.photo'))->assertForbidden();
    }

    /** @return array<string, string> */
    private function details(User $user): array
    {
        return ['name' => 'Updated Customer', 'username' => $user->username, 'email' => $user->email, 'phone' => '09171234567', 'address' => 'Manila'];
    }
}
