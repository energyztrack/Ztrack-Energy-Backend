<?php

namespace App\Policies;

use App\Models\Quotation;
use App\Models\User;

class QuotationPolicy
{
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
