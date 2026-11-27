<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();

        $adminRole = DB::table('roles')
            ->where('name', 'ADMIN')
            ->value('id');

        $staffRole = DB::table('roles')
            ->where('name', 'STAFF')
            ->value('id');

        $customerRole = DB::table('roles')
            ->where('name', 'CUSTOMER')
            ->value('id');

        $users = [
            [
                'role_id' => $adminRole,
                'full_name' => 'Quản trị viên',
                'email' => 'admin@vietthinh.vn',
                'password' => Hash::make('Admin@123'),
                'phone' => '0900000001',
                'avatar' => null,
                'status' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'role_id' => $staffRole,
                'full_name' => 'Nhân viên bán hàng',
                'email' => 'staff@vietthinh.vn',
                'password' => Hash::make('Staff@123'),
                'phone' => '0900000002',
                'avatar' => null,
                'status' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'role_id' => $customerRole,
                'full_name' => 'Nguyễn Văn An',
                'email' => 'customer1@gmail.com',
                'password' => Hash::make('Customer@123'),
                'phone' => '0900000003',
                'avatar' => null,
                'status' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'role_id' => $customerRole,
                'full_name' => 'Trần Thị Bình',
                'email' => 'customer2@gmail.com',
                'password' => Hash::make('Customer@123'),
                'phone' => '0900000004',
                'avatar' => null,
                'status' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ];

        foreach ($users as $user) {
            DB::table('users')->updateOrInsert(
                ['email' => $user['email']],
                $user
            );
        }
    }
}
