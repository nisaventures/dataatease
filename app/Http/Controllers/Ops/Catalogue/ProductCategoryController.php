<?php

namespace App\Http\Controllers\Ops\Catalogue;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Support\Text;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Search categories: add, rename, reorder, hide and delete (Products > Search categories). */
class ProductCategoryController extends Controller
{
    public function index(): View
    {
        return view('ops.products.categories', [
            'categories' => ProductCategory::query()->orderBy('sort')->orderBy('name')->get(),
            'counts' => Product::withTrashed()->selectRaw('category, count(*) as total')->groupBy('category')->pluck('total', 'category'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('newCategory', $this->rules());

        $category = ProductCategory::create([
            'key' => $this->uniqueKey($data['name']),
            'name' => $data['name'],
            'sort' => $data['sort'] ?? ((int) ProductCategory::max('sort') + 10),
            'is_active' => true,
        ]);

        return back()->with('status', "Category “{$category->name}” added. You can now choose it for products.");
    }

    public function update(Request $request, ProductCategory $category): RedirectResponse
    {
        $data = $request->validateWithBag('category'.$category->id, $this->rules($category));

        $category->update(['name' => $data['name'], 'sort' => $data['sort'] ?? $category->sort, 'is_active' => $request->boolean('is_active')]);

        return back()->with('status', "Category “{$category->name}” saved.");
    }

    public function destroy(ProductCategory $category): RedirectResponse
    {
        if ($category->is_system) {
            return back()->with('warning', "“{$category->name}” is used by the system and cannot be deleted. You can rename it or hide it instead.");
        }
        $used = Product::withTrashed()->where('category', $category->key)->count();
        if ($used > 0) {
            return back()->with('warning', "“{$category->name}” cannot be deleted because {$used} ".Str::plural('product', $used).' use it. Move them to another category first, or hide this category.');
        }

        $category->delete();

        return back()->with('status', "Category “{$category->name}” deleted.");
    }

    private function rules(?ProductCategory $category = null): array
    {
        // Names are stored in Title Case, so the duplicate check compares the Title Case form.
        if (is_string(request('name'))) {
            request()->merge(['name' => Text::title(trim(request('name')))]);
        }

        return [
            'name' => ['required', 'string', 'max:60', Rule::unique('product_categories', 'name')->ignore($category?->id)],
            'sort' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    /** A stable key for products to store, made from the first name given. */
    private function uniqueKey(string $name): string
    {
        $base = Str::limit(Str::slug($name, '_'), 24, '') ?: 'category';
        $key = $base;
        for ($i = 2; ProductCategory::where('key', $key)->exists(); $i++) {
            $key = $base.'_'.$i;
        }

        return $key;
    }
}
