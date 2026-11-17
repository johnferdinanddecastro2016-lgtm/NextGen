<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\ResortSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class PaymentAccountSettingsTest extends TestCase
{
    use LazilyRefreshDatabase;

    #[TestWith(['gcash', 'settings.gcash.update', 'gcash_qr', 'GCash'])]
    #[TestWith(['bank_transfer', 'settings.bank.update', 'bank_qr', 'Bank Transfer'])]
    public function test_owner_saves_account_and_customer_sees_tappable_qr(string $method, string $route, string $field, string $label): void
    {
        Storage::fake('public');
        config(['services.paymongo.secret_key' => null]);
        $owner = User::factory()->create(['role' => 'owner']);
        $customer = User::factory()->create(['role' => 'user']);
        $booking = Booking::factory()->create(['created_by' => $customer->id, 'status' => 'confirmed', 'payment_method' => $method]);

        $this->actingAs($owner)->put(route($route), $this->details($method) + [$field => UploadedFile::fake()->image('qr.png'), 'bank_qr_path' => 'unsafe.png'])->assertSessionHasNoErrors();

        $account = ResortSetting::paymentAccount($method);
        $this->assertSame('Resort Merchant', $account['account_name']);
        $this->assertNotSame('unsafe.png', $account['qr_path']);
        Storage::disk('public')->assertExists($account['qr_path']);
        $this->actingAs($customer)->get(route('bookings.show', $booking))->assertOk()->assertSee($label.' payment QR')->assertSee('Tap the '.$label.' QR picture to enlarge.')->assertSee('data-payment-preview', false);
    }

    public function test_bank_qr_can_be_replaced_and_removed_without_changing_gcash(): void
    {
        Storage::fake('public');
        $owner = User::factory()->create(['role' => 'owner']);
        ResortSetting::create(['key' => 'gcash_account_name', 'value' => 'GCash Merchant']);
        $this->actingAs($owner)->put(route('settings.bank.update'), $this->details('bank_transfer') + ['bank_qr' => UploadedFile::fake()->image('first.png')])->assertSessionHasNoErrors();
        $old = ResortSetting::paymentAccount('bank_transfer')['qr_path'];

        $this->put(route('settings.bank.update'), $this->details('bank_transfer') + ['bank_qr' => UploadedFile::fake()->image('second.png')])->assertSessionHasNoErrors();

        $current = ResortSetting::paymentAccount('bank_transfer')['qr_path'];
        Storage::disk('public')->assertMissing($old);
        Storage::disk('public')->assertExists($current);
        $this->put(route('settings.bank.update'), $this->details('bank_transfer') + ['remove_bank_qr' => true])->assertSessionHasNoErrors();
        Storage::disk('public')->assertMissing($current);
        $this->assertEmpty(ResortSetting::paymentAccount('bank_transfer')['qr_path']);
        $this->assertSame('GCash Merchant', ResortSetting::paymentAccount('gcash')['account_name']);
    }

    #[TestWith(['staff'])]
    #[TestWith(['manager'])]
    #[TestWith(['user'])]
    public function test_only_owner_can_view_or_change_payment_accounts(string $role): void
    {
        $user = User::factory()->create(['role' => $role]);

        $this->actingAs($user)->get(route('settings.gcash'))->assertForbidden();
        $this->put(route('settings.bank.update'), $this->details('bank_transfer'))->assertForbidden();
        $this->put(route('settings.gcash.update'), $this->details('gcash'))->assertForbidden();

        $this->assertDatabaseCount('resort_settings', 0);
    }

    public function test_owner_settings_page_contains_both_forms(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);

        $this->actingAs($owner)->get(route('settings.gcash'))->assertOk()->assertSee('Save GCash details')->assertSee('Save bank details')->assertSee('Bank transfer details');
    }

    public function test_invalid_bank_details_and_uploads_do_not_save_settings(): void
    {
        Storage::fake('public');
        $owner = User::factory()->create(['role' => 'owner']);

        $this->actingAs($owner)->put(route('settings.bank.update'), [])->assertSessionHasErrors(['bank_name', 'bank_account_name', 'bank_account_number']);
        $this->put(route('settings.bank.update'), array_replace($this->details('bank_transfer'), ['bank_account_number' => 'invalid-number']))->assertSessionHasErrors('bank_account_number');
        $this->put(route('settings.bank.update'), $this->details('bank_transfer') + ['bank_qr' => UploadedFile::fake()->create('script.php', 1, 'application/x-php')])->assertSessionHasErrors('bank_qr');
        $this->put(route('settings.bank.update'), $this->details('bank_transfer') + ['bank_qr' => UploadedFile::fake()->image('large.png')->size(4097)])->assertSessionHasErrors('bank_qr');

        $this->assertDatabaseCount('resort_settings', 0);
        Storage::disk('public')->assertDirectoryEmpty('uploads/payment-accounts');
    }

    /** @return array<string, string> */
    private function details(string $method): array
    {
        return $method === 'gcash'
            ? ['gcash_account_name' => 'Resort Merchant', 'gcash_number' => '09171234567']
            : ['bank_name' => 'Test Bank', 'bank_account_name' => 'Resort Merchant', 'bank_account_number' => '1234567890'];
    }
}
