<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class SuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        $role = Role::where('is_superadmin', true)->firstOrFail();

        if ($role->users()->exists()) {
            return;
        }

        $configured = config('app.seed_admin_password');
        $password = $configured ?: Str::password(16, symbols: false);

        User::create([
            'name' => 'Super Admin',
            'email' => 'superadmin@template.test',
            'password' => $password,
            'role_id' => $role->id,
        ]);

        $this->command?->info('Super Admin dibuat: superadmin@template.test');

        if (! $configured) {
            $this->command?->warn("Password Super Admin (hanya ditampilkan sekali): $password");
        }
    }
}
