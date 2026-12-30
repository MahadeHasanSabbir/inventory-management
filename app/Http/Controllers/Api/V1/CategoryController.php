<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\CategoryResource;
use App\Models\Category;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\QueryParam;
use Knuckles\Scribe\Attributes\Response;

#[Group('Catalog', 'Categories and products. Needs the `catalog:read` ability.')]
class CategoryController extends Controller
{
    /**
     * List categories
     *
     * Every category, parents before children, so a shop can build the tree from `parent_id`.
     */
    #[QueryParam('include', 'string', 'Add `translations` for the name in every language.', required: false, example: 'translations')]
    #[QueryParam('locale', 'string', 'Language of names: `en` or `bn`. Defaults to Accept-Language, then the company language.', required: false, example: 'en')]
    #[Response(['data' => [['id' => 1, 'parent_id' => null, 'name' => 'Beverages', 'slug' => 'beverages', 'position' => 0, 'is_active' => true]]])]
    public function index(): AnonymousResourceCollection
    {
        return CategoryResource::collection(
            Category::query()->orderByRaw('parent_id is not null')->orderBy('parent_id')->orderBy('position')->orderBy('id')->get(),
        );
    }
}
