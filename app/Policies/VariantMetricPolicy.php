<?php

namespace App\Policies;

use App\Models\User;
use App\Models\VariantMetric;
use App\Policies\Concerns\ReadOnlyRecords;

/**
 * Reorder suggestions: worked out by the forecast, never edited. Turning them
 * into orders is purchase-order creation (PurchaseOrderPolicy::create).
 */
class VariantMetricPolicy extends TenantModelPolicy
{
    use ReadOnlyRecords;

    public function viewAny(User $user): bool
    {
        return $this->can($user, 'purchasing.view') && $this->hasFeature('forecasting');
    }

    public function view(User $user, VariantMetric $metric): bool
    {
        return $this->can($user, 'purchasing.view', $metric);
    }
}
