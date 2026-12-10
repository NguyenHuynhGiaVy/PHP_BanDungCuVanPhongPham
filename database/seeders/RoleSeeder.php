<?php

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        Role::query()->firstOrCreate(
            ['name' => 'ADMIN'],
            ['description' => 'Quan tri vien he thong'],
        );

        Role::query()->firstOrCreate(
            ['name' => 'CUSTOMER'],
            ['description' => 'Khach hang mua sam'],
        );
    }
}
