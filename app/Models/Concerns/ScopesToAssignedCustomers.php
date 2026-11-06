<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

trait ScopesToAssignedCustomers
{
    protected static function bootScopesToAssignedCustomers(): void
    {
        static::addGlobalScope('assigned_customers', function (Builder $query): void {
            $user = Auth::guard('web')->user();
            if (! $user || $user->isSuperAdmin()) {
                return;
            }

            $customerIds = DB::table('customer_user')->where('user_id', $user->id)->select('customer_id');
            $query->whereIn($query->getModel()->qualifyColumn('customer_id'), $customerIds);
        });
    }
}
