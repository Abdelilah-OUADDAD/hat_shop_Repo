<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Customers\Enums\UserRole;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use RuntimeException;

/** Creates the first administrator. Credentials come from the environment: nothing is hardcoded. */
class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $email = config('shop.admin.email') ?: (app()->isProduction() ? null : 'admin@example.test');
        $password = config('shop.admin.password');

        if (! $email || (! $password && app()->isProduction())) {
            throw new RuntimeException('Set ADMIN_EMAIL and ADMIN_PASSWORD in the environment before seeding in production.');
        }

        $user = User::firstOrNew(['email' => $email]);
        if ($user->exists) {
            return;                       // never overwrite an existing account's password
        }

        $generated = ! $password;
        $password ??= Str::password(16);
        $user->fill(['name' => 'Administrator', 'password' => $password, 'locale' => 'fr']);
        $user->role = UserRole::Admin;    // role is intentionally not mass-assignable
        $user->email_verified_at = now();
        $user->save();

        if ($generated) {
            $this->command?->warn("Admin created: {$email} / {$password}   (generated once: store it now, change it after first login)");
        }
    }
}
