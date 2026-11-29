<?php

namespace App\Console\Commands;

use App\Models\Resource;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

#[Signature('resort:initialize-deployment')]
#[Description('Initialize an empty deployment without changing existing accounts or spaces')]
class InitializeDeployment extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        if (User::withTrashed()->exists()) {
            $this->info('Existing deployment preserved.');

            return self::SUCCESS;
        }

        $credentials = ['email' => config('auth.admin.email'), 'password' => config('auth.admin.password')];
        if (Validator::make($credentials, ['email' => ['required', 'email'], 'password' => ['required', 'string', 'min:16']])->fails()) {
            $this->error('Configure ADMIN_EMAIL and a unique ADMIN_PASSWORD of at least 16 characters.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($credentials): void {
            User::create([
                'name' => 'Pascual Resort Admin',
                'username' => 'admin',
                'email' => $credentials['email'],
                'password' => $credentials['password'],
                'role' => 'owner',
            ]);

            if (! Resource::exists()) {
                $resources = json_decode(file_get_contents(database_path('seeders/deployment-resources.json')), true, 512, JSON_THROW_ON_ERROR);
                $resources = array_merge($resources, json_decode(file_get_contents(database_path('seeders/resort-collection.json')), true, 512, JSON_THROW_ON_ERROR));
                foreach ($resources as $resource) {
                    Resource::create($resource);
                }
            }
        });

        $this->info('Initial owner and spaces are ready.');

        return self::SUCCESS;
    }
}
