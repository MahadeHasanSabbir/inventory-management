<?php

namespace App\Models;

use App\Enums\ShopPageType;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasCompanySlug;
use App\Models\Concerns\HasImages;
use App\Models\Concerns\RecordsActivity;
use App\Models\Concerns\Translatable;
use App\Support\Shop\ShopHtml;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A text page of the online shop: about us, a blog post, a campaign.
 *
 * @property int $id
 * @property int $company_id
 * @property ShopPageType $type
 * @property string $slug
 * @property string $title
 * @property string|null $excerpt
 * @property string|null $body HTML, sanitised when saved
 * @property string|null $image_path
 * @property string|null $meta_title
 * @property string|null $meta_description
 * @property Carbon|null $published_at null: a draft
 * @property bool $in_menu
 * @property int $position in the menu
 */
#[Fillable(['type', 'slug', 'title', 'excerpt', 'body', 'image_path', 'meta_title', 'meta_description', 'published_at', 'in_menu', 'position'])]
class ShopPage extends Model
{
    use BelongsToCompany, HasCompanySlug, HasImages, RecordsActivity, Translatable;

    /**
     * @var list<string>
     */
    public array $translatable = ['title', 'excerpt', 'body', 'meta_title', 'meta_description'];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'type' => 'page',
        'excerpt' => null,
        'body' => null,
        'image_path' => null,
        'meta_title' => null,
        'meta_description' => null,
        'published_at' => null,
        'in_menu' => false,
        'position' => 0,
    ];

    protected function casts(): array
    {
        return [
            'type' => ShopPageType::class,
            'published_at' => 'datetime',
            'in_menu' => 'boolean',
            'position' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (ShopPage $page): void {
            if ($page->isDirty('body')) {
                $page->setTranslations('body', array_map(
                    fn (?string $html): string => ShopHtml::clean((string) $html),
                    $page->getTranslations('body'),
                ));
            }
        });
    }

    protected function slugSource(): string
    {
        return (string) $this->getTranslation('title', 'en');
    }

    /**
     * @param  Builder<ShopPage>  $query
     */
    public function scopePublished(Builder $query): void
    {
        $query->where('published_at', '<=', now());
    }
}
