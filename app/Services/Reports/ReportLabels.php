<?php

namespace App\Services\Reports;

use App\Enums\SalesChannel;
use App\Models\Category;
use App\Models\Customer;
use App\Models\ProductVariant;
use App\Models\Warehouse;
use Carbon\CarbonImmutable;

/**
 * Names for the keys reports group rows by: one query per group, not per row.
 */
final class ReportLabels
{
    /**
     * A name and an optional second line (e.g. the SKU) per key.
     *
     * @param  array<int, mixed>  $keys
     * @return array<string, array{0: string, 1: string|null}>
     */
    public static function for(string $group, array $keys): array
    {
        $labels = [];

        switch ($group) {
            case 'day':
            case 'week':
            case 'month':
                foreach ($keys as $key) {
                    $date = CarbonImmutable::parse((string) $key);
                    $labels[(string) $key] = [match ($group) {
                        'day' => $date->translatedFormat('j M Y'),
                        'week' => __('reports.sales.week_of', ['date' => $date->translatedFormat('j M Y')]),
                        default => $date->translatedFormat('F Y'),
                    }, null];
                }
                break;
            case 'item':
                foreach (ProductVariant::withTrashed()->with('product')->findMany($keys) as $variant) {
                    $labels[(string) $variant->id] = [$variant->displayName(), $variant->sku];
                }
                break;
            case 'category':
                foreach (Category::query()->findMany($keys) as $category) {
                    $labels[(string) $category->id] = [$category->name, null];
                }
                break;
            case 'customer':
                foreach (Customer::query()->findMany($keys) as $customer) {
                    $labels[(string) $customer->id] = [$customer->name, $customer->code];
                }
                break;
            case 'warehouse':
                foreach (Warehouse::query()->findMany($keys) as $warehouse) {
                    $labels[(string) $warehouse->id] = [$warehouse->name, null];
                }
                break;
            case 'channel':
                foreach ($keys as $key) {
                    $labels[(string) $key] = [SalesChannel::tryFrom((string) $key)?->getLabel() ?? (string) $key, null];
                }
                break;
        }

        return $labels;
    }

    /**
     * For rows without a key (walk-in sales, items without a category) or
     * whose record has gone.
     */
    public static function fallback(string $group, string $key): string
    {
        return match (true) {
            $key === '' && $group === 'customer' => __('reports.sales.walk_in'),
            $key === '' && $group === 'category' => __('reports.uncategorised'),
            $key === '' => __('reports.none'),
            default => '#'.$key,
        };
    }
}
