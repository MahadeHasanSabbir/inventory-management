<?php

namespace App\Models;

use App\Enums\ShopLayout;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasCompanySlug;
use App\Models\Concerns\HasImages;
use App\Models\Concerns\RecordsActivity;
use App\Models\Concerns\Translatable;
use Database\Factories\CategoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use InvalidArgumentException;

/**
 * Product category; nested through parent_id.
 *
 * @property int $id
 * @property int|null $parent_id
 * @property string $name
 * @property string $slug
 * @property int $position
 * @property bool $is_active
 * @property string|null $image_path
 * @property ShopLayout|null $shop_layout null: as the parent category
 */
#[Fillable(['parent_id', 'name', 'slug', 'position', 'is_active', 'image_path', 'shop_layout'])]
class Category extends Model
{
    use BelongsToCompany, HasCompanySlug, HasImages, RecordsActivity, Translatable;

    /** @use HasFactory<CategoryFactory> */
    use HasFactory;

    public const string PATH_SEPARATOR = ' › ';

    /**
     * @var list<string>
     */
    public array $translatable = ['name'];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'parent_id' => null,
        'position' => 0,
        'is_active' => true,
        'image_path' => null,
        'shop_layout' => null,
    ];

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'is_active' => 'boolean',
            'shop_layout' => ShopLayout::class,
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Category $category): void {
            if ($category->parent_id !== null && $category->exists
                && in_array($category->parent_id, [$category->id, ...$category->descendantIds()], true)) {
                throw new InvalidArgumentException('A category cannot be placed inside itself.');
            }
        });
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'parent_id');
    }

    /**
     * @return HasMany<Category, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(Category::class, 'parent_id');
    }

    /**
     * @return HasMany<Product, $this>
     */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    /**
     * Ids of every category below this one.
     *
     * @return list<int>
     */
    public function descendantIds(): array
    {
        $childrenOf = static::query()->whereNotNull('parent_id')->pluck('parent_id', 'id')
            ->groupBy(fn (int $parentId): int => $parentId, preserveKeys: true)
            ->map(fn ($group): array => $group->keys()->all());

        $ids = [];
        $queue = [$this->id];

        while ($queue !== []) {
            foreach ($childrenOf->get(array_shift($queue), []) as $childId) {
                if (! in_array($childId, $ids, true)) {
                    $ids[] = $childId;
                    $queue[] = $childId;
                }
            }
        }

        return $ids;
    }

    /**
     * Select options labelled with their full path ("Food › Drinks"), in tree order.
     * Leaving out a category also leaves out everything below it (for "parent" pickers).
     *
     * @return array<int, string>
     */
    public static function options(?Category $except = null): array
    {
        $all = static::query()->orderBy('position')->get();
        $excluded = $except?->exists ? [$except->id, ...$except->descendantIds()] : [];

        $byParent = $all->groupBy(fn (Category $category): int => $category->parent_id ?? 0);
        $options = [];

        $walk = function (int $parentId, string $prefix) use (&$walk, &$options, $byParent, $excluded): void {
            $siblings = $byParent->get($parentId, collect())->sortBy([['position', 'asc'], ['name', 'asc']]);

            foreach ($siblings as $category) {
                if (in_array($category->id, $excluded, true)) {
                    continue;
                }

                $label = $prefix.$category->name;
                $options[$category->id] = $label;
                $walk($category->id, $label.self::PATH_SEPARATOR);
            }
        };

        $walk(0, '');

        return $options;
    }

    protected function slugSource(): string
    {
        return (string) $this->getTranslation('name', 'en');
    }
}
