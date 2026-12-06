<?php

namespace App\Actions\Inventory;

use App\Enums\TrackingMode;
use App\Models\ProductVariant;
use App\Models\SerialNumber;
use App\Models\StockCount;
use App\Models\StockCountLine;
use App\Services\Inventory\StockException;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * One scan while counting: a barcode or SKU adds 1 to that item's line, a
 * serial number ticks that unit off. Lines are created for items not yet on
 * the count.
 */
final class ScanIntoStockCount
{
    public function __invoke(StockCount $count, string $code): StockCountLine
    {
        $code = trim($code);

        if (! $count->isDraft()) {
            throw StockException::because('not_draft');
        }

        if ($code === '') {
            throw StockException::because('scan_not_found', ['code' => $code]);
        }

        return DB::transaction(function () use ($count, $code): StockCountLine {
            $variant = ProductVariant::query()->with('product')
                ->where(fn ($query) => $query->where('barcode', $code)->orWhere('sku', $code))
                ->first();

            if ($variant === null) {
                $serial = SerialNumber::query()->where('serial', $code)->first();

                if ($serial === null) {
                    throw StockException::because('scan_not_found', ['code' => $code]);
                }

                $line = $count->lineFor($serial->product_variant_id, null);
                $serials = $line->serials ?? [];

                if (in_array($serial->serial, $serials, true)) {
                    throw StockException::because('serial_duplicate', ['serial' => $serial->serial]);
                }

                $serials[] = $serial->serial;
                $line->forceFill(['serials' => $serials, 'counted' => (string) count($serials)])->save();

                return $line;
            }

            $item = ['item' => $variant->displayName()];

            if (! $variant->product->track_stock) {
                throw StockException::because('not_tracked', $item);
            }

            if ($variant->product->tracking_mode === TrackingMode::Serial) {
                throw StockException::because('scan_serial_instead', $item);
            }

            $batchId = null;

            if ($variant->product->tracking_mode === TrackingMode::Batch) {
                $batchLines = $count->lines()->where('product_variant_id', $variant->id)->get();

                if ($batchLines->count() !== 1) {
                    throw StockException::because('scan_choose_batch', $item);
                }

                $batchId = $batchLines->first()?->batch_id;
            }

            $line = $count->lineFor($variant->id, $batchId);
            $line->forceFill(['counted' => (string) BigDecimal::of($line->counted ?? '0')->plus(1)->toScale(3)])->save();

            return $line;
        });
    }
}
