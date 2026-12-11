<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

class RolesAndAdminSeeder extends Seeder
{
    public function run(): void
    {
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
        foreach (['admin', 'editor', 'facilitator', 'group_leader', 'learner'] as $r) {
            Role::findOrCreate($r, 'web');
        }

        // The demo password is public (this repo is open source), so production never uses it:
        // set ADMIN_PASSWORD, or a random one is generated and printed once.
        $password = env('ADMIN_PASSWORD');
        $generated = false;
        if (! $password) {
            $password = app()->isProduction() ? Str::password(20) : 'ChangeMe!2026';
            $generated = app()->isProduction();
        }

        // firstOrCreate: re-running the seeder must never reset an existing admin's password.
        $admin = User::firstOrCreate(['email' => env('ADMIN_EMAIL', 'admin@acpmtraininghub.test')], [
            'first_name' => 'Site', 'last_name' => 'Administrator', 'name' => 'Site Administrator',
            'password' => Hash::make($password),
            'email_verified_at' => now(),
        ]);
        $admin->syncRoles(['admin']);

        if ($generated && $admin->wasRecentlyCreated) {
            $this->command?->warn("Admin {$admin->email} created with password: {$password}  (shown once; change it after signing in)");
        }
    }
}
