<?php

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        // Role contoh hanya dibuat saat pemasangan pertama, agar role yang diganti nama atau dihapus tidak muncul lagi.
        $baru = Role::query()->doesntExist();

        Role::firstOrCreate(['is_superadmin' => true], ['name' => 'Super Admin']);

        if ($baru) {
            Role::create(['name' => 'Admin']);
            Role::create(['name' => 'User']);
        }
    }
}
