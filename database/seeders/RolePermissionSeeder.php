<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $permissions = [
            // Lead & Tele-Sales
            'leads.view',
            'leads.manage',
            'leads.assign_visit',
            'leads.handle_reverted',

            // Quotations
            'quotations.generate',
            'quotations.view_all',
            'quotations.share_whatsapp',

            // Sales Executive Site Visits & KYC
            'visits.view_assigned',
            'visits.upload_selfie',
            'visits.revert',
            'visits.submit_assessment',
            'visits.upload_kyc',
            'visits.convert_to_project',

            // Installer
            'installations.view_assigned',
            'installations.scan_barcodes',
            'installations.verify_work_order',
            'installations.upload_photos',
            'installations.upload_voice_note',
            'installations.capture_security_cheque',

            // Documentator
            'documentation.view_incoming',
            'documentation.upload_docs',
            'documentation.forward_subsidy',

            // Subsidy Team
            'subsidy.view_pending',
            'subsidy.update_central',
            'subsidy.update_state',
            'subsidy.close_project',

            // Admin
            'admin.dashboard',
            'admin.employees.manage',
            'admin.inventory.manage',
            'admin.reports.view',
            'admin.projects.manage',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        $rolePermissions = [
            'admin' => $permissions,
            'tele_sales' => [
                'leads.view',
                'leads.manage',
                'leads.assign_visit',
                'leads.handle_reverted',
                'quotations.generate',
                'quotations.share_whatsapp',
            ],
            'sales_executive' => [
                'leads.view',
                'quotations.generate',
                'quotations.share_whatsapp',
                'visits.view_assigned',
                'visits.upload_selfie',
                'visits.revert',
                'visits.submit_assessment',
                'visits.upload_kyc',
                'visits.convert_to_project',
            ],
            'installer' => [
                'installations.view_assigned',
                'installations.scan_barcodes',
                'installations.verify_work_order',
                'installations.upload_photos',
                'installations.upload_voice_note',
                'installations.capture_security_cheque',
            ],
            'documentator' => [
                'documentation.view_incoming',
                'documentation.upload_docs',
                'documentation.forward_subsidy',
            ],
            'subsidy_team' => [
                'subsidy.view_pending',
                'subsidy.update_central',
                'subsidy.update_state',
                'subsidy.close_project',
            ],
        ];

        foreach ($rolePermissions as $roleName => $perms) {
            $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
            $role->syncPermissions($perms);
        }
    }
}
