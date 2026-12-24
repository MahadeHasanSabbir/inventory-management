<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * An order that used a coupon. Deleted when the order is cancelled, so the
 * coupon can be used again.
 *
 * @property int $id
 * @property int $company_id
 * @property int $shop_coupon_id
 * @property int $sales_order_id
 * @property string $phone as BdPhone writes it
 */
#[Fillable(['shop_coupon_id', 'sales_order_id', 'phone'])]
class ShopCouponUse extends Model
{
    use BelongsToCompany;
}
