<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $owner = DB::table('users')->where('username', 'admin')->where('role', 'owner')
            ->whereNull('deleted_at')->first();
        if (! $owner) {
            return;
        }

        $email = config('auth.admin.email');
        $password = config('auth.admin.password');
        if (! is_string($email) || ! filter_var($email, FILTER_VALIDATE_EMAIL)
            || ! is_string($password) || strlen($password) < 12) {
            throw new RuntimeException('Configure a valid ADMIN_EMAIL and an ADMIN_PASSWORD of at least 12 characters.');
        }

        if (DB::table('users')->where('email', $email)->where('id', '!=', $owner->id)->exists()) {
            throw new RuntimeException('ADMIN_EMAIL already belongs to another account. No account was changed.');
        }

        DB::table('users')->where('id', $owner->id)->update([
            'email' => $email,
            'password' => Hash::make($password),
            'remember_token' => null,
            'updated_at' => now(),
        ]);
        DB::table('sessions')->where('user_id', $owner->id)->delete();
    }

    /**
     * Previous credentials cannot be recovered by rolling back.
     */
    public function down(): void {}
};
