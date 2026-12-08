<?php

namespace App\Policies;

use App\Models\Quotation;
use App\Models\User;

class QuotationPolicy
{
    /**
     * Row-level read access (IDOR guard): Admin/Super Admin, the creator, the lead's assigned
     * Tele-Sales / Sales Executive, or a Tele-Sales / Sales Executive department supervisor.
     */
    public function view(User $user, Quotation $quotation): bool
    {
        if ($user->isAdmin() || (int) $quotation->created_by_user_id === (int) $user->id) {
            return true;
        }

        if (!in_array($user->sub_role, ['tele_sales', 'sales_executive'], true)) {
            return false;
        }

        if ($user->isSupervisor()) {
            return true;
        }

        $lead = $quotation->relationLoaded('lead') ? $quotation->lead : $quotation->lead()->first();

        return $lead !== null && in_array((int) $user->id, [
            (int) $lead->tele_sales_id,
            (int) $lead->sales_executive_id,
        ], true);
    }
    /**
     * Creator (tele_sales or sales_executive) may edit their own quotation; Admin & Super Admin can edit all.
     */
    public function update(User $user, Quotation $quotation): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if (!in_array($user->sub_role, ['tele_sales', 'sales_executive'], true)) {
            return false;
        }

        return (int) $quotation->created_by_user_id === (int) $user->id;
    }
}
