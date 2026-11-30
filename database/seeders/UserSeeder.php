<?php

namespace Database\Seeders;

use App\Models\EmployeeProfile;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        // Admin User
        $admin = User::updateOrCreate(
            ['email' => 'admin@ztrackenergy.com'],
            [
                'name' => 'Ztrack Operations Admin',
                'phone' => '9999000001',
                'password' => Hash::make('Admin@12345'),
                'role' => 'admin',
                'sub_role' => null,
                'assigned_pincodes' => ['110001', '201301', '226001'],
                'max_daily_visits' => 20,
                'preferred_language' => 'en',
                'is_active' => true,
            ]
        );
        $admin->syncRoles(['admin']);

        $employees = [
            [
                'name' => 'Priya Sharma (Tele-Sales)',
                'email' => 'telesales@ztrackenergy.com',
                'phone' => '9999000002',
                'sub_role' => 'tele_sales',
                'designation' => 'Senior Tele-Sales Executive',
                'department' => 'Sales & Lead Desk',
                'assigned_pincodes' => ['110001', '110092', '201301', '201304', '226001'],
                'max_daily_visits' => 15,
                'preferred_language' => 'en',
                'pin_code' => null,
            ],
            [
                'name' => 'Rahul Verma (Sales Exec)',
                'email' => 'sales@ztrackenergy.com',
                'phone' => '9999000003',
                'sub_role' => 'sales_executive',
                'designation' => 'Field Solar Sales Executive',
                'department' => 'Field Sales',
                'assigned_pincodes' => ['110001', '201301', '201304'],
                'max_daily_visits' => 5,
                'preferred_language' => 'en',
                'pin_code' => null,
            ],
            [
                'name' => 'Amit Tiwari (Sales Exec Lucknow)',
                'email' => 'sales.lko@ztrackenergy.com',
                'phone' => '9999000004',
                'sub_role' => 'sales_executive',
                'designation' => 'Field Solar Sales Executive',
                'department' => 'Field Sales',
                'assigned_pincodes' => ['226001', '226010'],
                'max_daily_visits' => 6,
                'preferred_language' => 'en',
                'pin_code' => null,
            ],
            [
                'name' => 'Ramesh Yadav (Installer)',
                'email' => 'installer@ztrackenergy.com',
                'phone' => '9999000005',
                'sub_role' => 'installer',
                'designation' => 'Lead Solar Installer',
                'department' => 'EPC Installation',
                'assigned_pincodes' => ['110001', '201301', '226001'],
                'max_daily_visits' => 4,
                'preferred_language' => 'hi',
                'pin_code' => '1234',
            ],
            [
                'name' => 'Neha Gupta (Documentator)',
                'email' => 'docs@ztrackenergy.com',
                'phone' => '9999000006',
                'sub_role' => 'documentator',
                'designation' => 'Compliance & Agreement Officer',
                'department' => 'Documentation',
                'assigned_pincodes' => ['110001', '201301', '226001'],
                'max_daily_visits' => 10,
                'preferred_language' => 'en',
                'pin_code' => null,
            ],
            [
                'name' => 'Vikram Singh (Subsidy Team)',
                'email' => 'subsidy@ztrackenergy.com',
                'phone' => '9999000007',
                'sub_role' => 'subsidy_team',
                'designation' => 'Subsidy Acquisition Specialist',
                'department' => 'PM Surya Ghar & State Subsidy',
                'assigned_pincodes' => ['110001', '201301', '226001'],
                'max_daily_visits' => 10,
                'preferred_language' => 'en',
                'pin_code' => null,
            ],
        ];

        foreach ($employees as $emp) {
            $user = User::updateOrCreate(
                ['email' => $emp['email']],
                [
                    'name' => $emp['name'],
                    'phone' => $emp['phone'],
                    'password' => Hash::make('Ztrack@123'),
                    'role' => 'employee',
                    'sub_role' => $emp['sub_role'],
                    'assigned_pincodes' => $emp['assigned_pincodes'],
                    'max_daily_visits' => $emp['max_daily_visits'],
                    'pin_code' => $emp['pin_code'] ? Hash::make($emp['pin_code']) : null,
                    'preferred_language' => $emp['preferred_language'],
                    'is_active' => true,
                ]
            );

            $user->syncRoles([$emp['sub_role']]);

            EmployeeProfile::updateOrCreate(
                ['user_id' => $user->id],
                [
                    'sub_role' => $emp['sub_role'],
                    'designation' => $emp['designation'],
                    'department' => $emp['department'],
                    'assigned_pincodes' => $emp['assigned_pincodes'],
                    'max_daily_visits' => $emp['max_daily_visits'],
                    'preferred_language' => $emp['preferred_language'],
                    'joining_date' => now()->subMonths(6)->toDateString(),
                ]
            );
        }
    }
}
