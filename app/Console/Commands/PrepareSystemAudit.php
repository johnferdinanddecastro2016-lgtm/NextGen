<?php

namespace App\Console\Commands;

use App\Models\Activity;
use App\Models\Booking;
use App\Models\ResortSetting;
use App\Models\Resource;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

#[Signature('resort:prepare-system-audit')]
#[Description('Create isolated test fixtures; refuses production and non-audit databases')]
class PrepareSystemAudit extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $database = str_replace('\\', '/', (string) DB::connection()->getDatabaseName());
        if (! app()->environment('testing') || ! str_ends_with($database, '/qa-20261112/audit.sqlite')) {
            $this->error('Refusing to write fixtures outside the dedicated audit database.');

            return self::FAILURE;
        }
        if (User::exists()) {
            $this->error('Audit database already contains fixtures.');

            return self::FAILURE;
        }
        $password = 'AuditPass2026!';
        $accounts = [];
        foreach (['owner', 'manager', 'staff', 'user'] as $role) {
            $accounts[$role] = User::factory()->create(['name' => 'QA '.ucfirst($role), 'username' => 'qa_'.$role, 'email' => 'qa-'.$role.'@example.test', 'password' => $password, 'role' => $role, 'email_verified_at' => null]);
        }
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aN4UAAAAASUVORK5CYII=');
        for ($number = 1; $number <= 7; $number++) {
            Storage::disk('public')->put('audit/photo-'.$number.'.png', $png);
        }
        $resources = Resource::factory()->count(12)->sequence(fn ($sequence): array => ['name' => 'QA Room '.str_pad((string) ($sequence->index + 1), 2, '0', STR_PAD_LEFT), 'image' => 'audit/photo-1.png'])->create();
        $cottage = Resource::factory()->create(['name' => 'QA Cottage', 'type' => 'Cottage', 'quantity' => 4, 'image' => 'audit/photo-1.png']);
        for ($photo = 2; $photo <= 7; $photo++) {
            $cottage->images()->create(['path' => 'audit/photo-'.$photo.'.png']);
        }
        for ($index = 1; $index <= 12; $index++) {
            Booking::factory()->create(['resource_id' => $resources[$index - 1]->id, 'created_by' => $accounts['owner']->id, 'customer_user_id' => $accounts['user']->id, 'guest_name' => 'QA Booking '.$index, 'guest_email' => $accounts['user']->email, 'payment_method' => 'gcash', 'check_in' => today()->addDays(20), 'check_out' => today()->addDays(21)]);
            Activity::create(['user_id' => $accounts['owner']->id, 'type' => 'audit_fixture', 'description' => 'QA activity '.$index]);
        }
        foreach (['contact_phone' => '09174444444', 'contact_email' => 'qa-resort@example.test', 'address' => 'QA Test Resort Manila', 'gcash_number' => '09171234567', 'gcash_account_name' => 'QA Resort', 'bank_name' => 'QA Bank', 'bank_account_name' => 'QA Resort', 'bank_account_number' => '1234567890'] as $key => $value) {
            ResortSetting::create(['key' => $key, 'value' => $value]);
        }
        $this->info('Dedicated QA fixtures ready. No live accounts or database records were changed.');

        return self::SUCCESS;
    }
}
