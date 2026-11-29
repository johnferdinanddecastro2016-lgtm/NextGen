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
            ->where('email', config('auth.admin.email'))->whereNull('deleted_at')->first();

        if (! $owner) {
            return;
        }

        $password = config('auth.admin.password');
        if (! is_string($password) || strlen($password) < 16) {
            throw new RuntimeException('Set a unique ADMIN_PASSWORD of at least 16 characters before resetting the deployment owner.');
        }

        DB::table('users')->where('id', $owner->id)->update([
            'password' => Hash::make($password),
            'remember_token' => null,
            'updated_at' => now(),
        ]);
        DB::table('sessions')->where('user_id', $owner->id)->delete();
    }

    /**
     * Password resets cannot restore the previous credential.
     */
    public function down(): void {}
};
