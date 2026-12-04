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
        // Super Admin User
        $superAdmin = User::updateOrCreate(
            ['email' => 'superadmin@ztrackenergy.com'],
            [
                'name' => 'Ztrack Super Admin',
                'phone' => '9999000000',
                'password' => Hash::make('SuperAdmin@12345'),
                'role' => 'super_admin',
                'sub_role' => null,
                'preferred_language' => 'en',
                'is_active' => true,
            ]
        );
        $superAdmin->syncRoles(['super_admin']);

        // Admin User
        $admin = User::updateOrCreate(
            ['email' => 'admin@ztrackenergy.com'],
            [
                'name' => 'Ztrack Operations Admin',
                'phone' => '9999000001',
                'password' => Hash::make('Admin@12345'),
                'role' => 'admin',
                'sub_role' => null,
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
                'employee_code' => 'ZEMP-0001',
                'designation' => 'Senior Tele-Sales Executive',
                'department' => 'Sales & Lead Desk',
                'assigned_pincodes' => ['110001', '110092', '201001', '201301', '201304', '226001'],
                'max_daily_visits' => 15,
                'preferred_language' => 'en',
                'pin' => null,
            ],
            [
                'name' => 'Rahul Verma (Sales Exec)',
                'email' => 'sales@ztrackenergy.com',
                'phone' => '9999000003',
                'sub_role' => 'sales_executive',
                'employee_code' => 'ZEMP-0002',
                'designation' => 'Field Solar Sales Executive',
                'department' => 'Field Sales',
                'assigned_pincodes' => ['110001', '201001', '201301', '201304'],
                'max_daily_visits' => 5,
                'preferred_language' => 'en',
                'pin' => null,
            ],
            [
                'name' => 'Amit Tiwari (Sales Exec Lucknow)',
                'email' => 'sales.lko@ztrackenergy.com',
                'phone' => '9999000004',
                'sub_role' => 'sales_executive',
                'employee_code' => 'ZEMP-0003',
                'designation' => 'Field Solar Sales Executive',
                'department' => 'Field Sales',
                'assigned_pincodes' => ['226001', '226010'],
                'max_daily_visits' => 6,
                'preferred_language' => 'en',
                'pin' => null,
            ],
            [
                'name' => 'Suresh Verma (Operations Manager)',
                'email' => 'manager@ztrack.com',
                'phone' => '9999000009',
                'sub_role' => 'manager',
                'employee_code' => 'ZEMP-0008',
                'designation' => 'Operations & Inventory Manager',
                'department' => 'Operations & Dispatch',
                'assigned_pincodes' => ['110001', '201001', '201301', '226001'],
                'max_daily_visits' => 15,
                'preferred_language' => 'en',
                'pin' => null,
            ],
            [
                'name' => 'Ramesh Yadav (Installer)',
                'email' => 'installer@ztrackenergy.com',
                'phone' => '9999000005',
                'sub_role' => 'installer',
                'employee_code' => 'ZEMP-0004',
                'designation' => 'Lead Solar Installer',
                'department' => 'EPC Installation',
                'assigned_pincodes' => ['110001', '201001', '201301', '226001'],
                'max_daily_visits' => 4,
                'preferred_language' => 'hi',
                'pin' => '1234',
            ],
            [
                'name' => 'Neha Gupta (Documentator)',
                'email' => 'docs@ztrackenergy.com',
                'phone' => '9999000006',
                'sub_role' => 'documentator',
                'employee_code' => 'ZEMP-0005',
                'designation' => 'Compliance & Agreement Officer',
                'department' => 'Documentation',
                'assigned_pincodes' => ['110001', '201001', '201301', '226001'],
                'max_daily_visits' => 10,
                'preferred_language' => 'en',
                'pin' => null,
            ],
            [
                'name' => 'Vikram Singh (Subsidy Team)',
                'email' => 'subsidy@ztrackenergy.com',
                'phone' => '9999000007',
                'sub_role' => 'subsidy_team',
                'employee_code' => 'ZEMP-0006',
                'designation' => 'Subsidy Acquisition Specialist',
                'department' => 'PM Surya Ghar & State Subsidy',
                'assigned_pincodes' => ['110001', '201001', '201301', '226001'],
                'max_daily_visits' => 10,
                'preferred_language' => 'en',
                'pin' => null,
            ],
            [
                'name' => 'Anjali Mehra (Collection Team)',
                'email' => 'collection@ztrackenergy.com',
                'phone' => '9999000008',
                'sub_role' => 'collection_team',
                'employee_code' => 'ZEMP-0007',
                'designation' => 'Subsidy & Payment Collection Officer',
                'department' => 'Finance & Collections',
                'assigned_pincodes' => ['110001', '201001', '201301', '226001'],
                'max_daily_visits' => 10,
                'preferred_language' => 'en',
                'pin' => null,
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
                    'pin_hash' => $emp['pin'] ? Hash::make($emp['pin']) : null,
                    'preferred_language' => $emp['preferred_language'],
                    'is_active' => true,
                ]
            );

            $user->syncRoles([$emp['sub_role']]);

            EmployeeProfile::updateOrCreate(
                ['user_id' => $user->id],
                [
                    'employee_code' => $emp['employee_code'],
                    'assigned_pincodes' => $emp['assigned_pincodes'],
                    'max_daily_visits' => $emp['max_daily_visits'],
                    'designation' => $emp['designation'],
                    'department' => $emp['department'],
                    'joining_date' => now()->subMonths(6)->toDateString(),
                ]
            );
        }
    }
}
