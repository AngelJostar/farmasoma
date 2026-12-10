<?php

namespace App\Support;

use App\Models\PurchaseOrder;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;

final class InventoryOrderAccess
{
    public static function scope(Builder $query, User $user): Builder
    {
        if ($user->canManageAllRecordsIn('inventory')) {
            return $query;
        }

        $assignments = $user->normalizedCompanyAssignments();
        if ($assignments === []) {
            return $query->whereRaw('1 = 0');
        }

        $filterByWarehouse = Schema::hasColumn('purchase_orders', 'warehouse');

        return $query->where(function (Builder $outer) use ($assignments, $filterByWarehouse): void {
            foreach ($assignments as $assignment) {
                $outer->orWhere(function (Builder $inner) use ($assignment, $filterByWarehouse): void {
                    $inner->whereHas('company', fn (Builder $company) => $company->where('name', $assignment['name']));

                    if ($filterByWarehouse && $assignment['warehouses'] !== []) {
                        $inner->whereIn('warehouse', $assignment['warehouses']);
                    }
                });
            }
        });
    }

    public static function authorize(PurchaseOrder $order, User $user): void
    {
        abort_unless(self::scope(PurchaseOrder::query(), $user)->whereKey($order->id)->exists(), 403);
    }
}
