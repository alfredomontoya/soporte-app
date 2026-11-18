<?php

namespace App\Actions\Catalog;

use App\Models\ServiceCategory;
use Illuminate\Support\Str;

/** Creates or updates a catalog category. */
class SaveServiceCategoryAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(array $data, ?ServiceCategory $category = null): ServiceCategory
    {
        $category ??= new ServiceCategory;

        if (empty($data['slug'])) {
            $data['slug'] = Str::slug((string) $data['name']);
        }

        $category->fill($data)->save();

        return $category;
    }
}
