<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

trait ScopesThroughCustomerRelation
{
    protected static function bootScopesThroughCustomerRelation(): void
    {
        static::addGlobalScope('assigned_customers', function (Builder $query): void {
            $user = Auth::guard('web')->user();
            if (! $user || $user->isSuperAdmin()) {
                return;
            }
            $ids = DB::table('customer_user')->where('user_id', $user->id)->select('customer_id');
            $relation = static::CUSTOMER_SCOPE_RELATION;
            $query->whereHas($relation, fn (Builder $related) => $related->whereIn('customer_id', $ids));
        });
    }
}
