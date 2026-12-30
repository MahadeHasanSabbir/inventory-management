<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * An address a product had before its slug was changed. Written by Product.
 *
 * @property int $id
 * @property int $product_id
 * @property string $slug
 */
#[Fillable(['product_id', 'slug'])]
class ProductSlug extends Model
{
    use BelongsToCompany;
}
