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

        $superAdminOnlyPermissions = [
            'super_admin.admins.manage',
            'super_admin.form_definitions.manage',
            'super_admin.audit_logs.view',
        ];

        $operationalPermissions = [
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

            // Operations Manager (Project Review, Inventory Issue & Installer Assignment)
            'manager.projects.view',
            'manager.inventory.issue',
            'manager.installer.assign',

            // Installer (NO audio/voice_note permissions)
            'installations.view_assigned',
            'installations.log_equipment_serials',
            'installations.upload_proofs',

            // Documentator
            'documentation.view_incoming',
            'documentation.upload_docs',
            'documentation.forward_subsidy',

            // Subsidy Team
            'subsidy.view_pending',
            'subsidy.update_status',

            // Collection Team
            'collection.view_projects',
            'collection.reconcile',

            // Admin Oversight
            'admin.dashboard',
            'admin.employees.manage',
            'admin.inventory.manage',
            'admin.inventory.resupply',
            'admin.reports.view',
            'admin.projects.manage',
            'admin.projects.reassign',
        ];

        $allPermissions = array_merge($superAdminOnlyPermissions, $operationalPermissions);

        foreach ($allPermissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        $rolePermissions = [
            'super_admin' => $allPermissions,
            'admin' => $operationalPermissions,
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
            'manager' => [
                'manager.projects.view',
                'manager.inventory.issue',
                'manager.installer.assign',
            ],
            'installer' => [
                'installations.view_assigned',
                'installations.log_equipment_serials',
                'installations.upload_proofs',
            ],
            'documentator' => [
                'documentation.view_incoming',
                'documentation.upload_docs',
                'documentation.forward_subsidy',
            ],
            'subsidy_team' => [
                'subsidy.view_pending',
                'subsidy.update_status',
            ],
            'collection_team' => [
                'collection.view_projects',
                'collection.reconcile',
            ],
        ];

        foreach ($rolePermissions as $roleName => $perms) {
            $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
            $role->syncPermissions($perms);
        }
    }
}
