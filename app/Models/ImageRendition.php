<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Which smaller copies exist of an uploaded picture (see ResponsiveImages).
 *
 * @property int $id
 * @property string $path the original
 * @property list<int> $widths ascending
 */
#[Fillable(['path', 'widths'])]
class ImageRendition extends Model
{
    use BelongsToCompany;

    protected function casts(): array
    {
        return ['widths' => 'array'];
    }
}
