<?php

namespace App\Http\Controllers\Ops\Catalogue;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductResultField;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** The findings form staff complete for a product. */
class ResultFieldController extends Controller
{
    public function store(Request $request, Product $product): RedirectResponse
    {
        $data = $this->validated($request);
        $key = Str::limit(Str::slug($data['label'], '_'), 50, '') ?: 'field';
        for ($base = $key, $i = 2; $product->resultFields()->where('key', $key)->exists(); $i++) {
            $key = "{$base}_{$i}";
        }

        $field = $product->resultFields()->create($data + ['key' => $key, 'sort' => (int) $product->resultFields()->max('sort') + 10]);
        $this->onlyFlag($product, $field);

        return $this->back($product, "Field “{$data['label']}” added.");
    }

    public function update(Request $request, Product $product, ProductResultField $field): RedirectResponse
    {
        $field->update($this->validated($request));
        $this->onlyFlag($product, $field);

        return $this->back($product, "Field “{$field->label}” saved.");
    }

    public function move(Request $request, Product $product, ProductResultField $field): RedirectResponse
    {
        $direction = $request->validate(['direction' => ['required', Rule::in(['up', 'down'])]])['direction'];
        $fields = $product->resultFields()->get()->values();
        $index = $fields->search(fn ($f) => $f->is($field));
        $swap = $fields->get($direction === 'up' ? $index - 1 : $index + 1);

        if ($swap) {
            [$a, $b] = [$field->sort, $swap->sort];
            if ($a === $b) {
                $b = $direction === 'up' ? $a - 1 : $a + 1;
            }
            $field->update(['sort' => $b]);
            $swap->update(['sort' => $a]);
        }

        return $this->back($product);
    }

    /** Standard grid, or one question per row (reference questionnaires). */
    public function layout(Request $request, Product $product): RedirectResponse
    {
        $product->update($request->validate(['result_layout' => ['required', Rule::in(array_keys(Product::RESULT_LAYOUTS))]]));

        return $this->back($product, 'Result form layout saved.');
    }

    public function destroy(Product $product, ProductResultField $field): RedirectResponse
    {
        if ($product->resultFields()->count() <= 1) {
            return $this->back($product, 'A product needs at least one result field.');
        }

        // Findings already saved keep their values (Part 5 stores them with the label).
        $field->delete();

        return $this->back($product, "Field “{$field->label}” removed.");
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'label' => ['required', 'string', 'max:120'],
            'type' => ['required', Rule::in(array_keys(config('screening.field_types')))],
            'options' => ['nullable', 'required_if:type,select', 'string', 'max:2000'],
            'is_required' => ['boolean'],
            'flag' => ['nullable', Rule::in(['none', 'yes', 'no'])],
        ], ['options.required_if' => 'List the choices, one per line.']);

        $data['options'] = $data['type'] === 'select'
            ? array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $data['options']))))
            : null;
        $data['is_required'] = $request->boolean('is_required');
        // Only a yes/no question can raise the flag, on the answer that needs review.
        $flag = $data['type'] === 'yes_no' ? ($data['flag'] ?? 'none') : 'none';
        unset($data['flag']);
        $data['is_record_flag'] = $flag !== 'none';
        $data['flag_when'] = $flag === 'no' ? 'no' : 'yes';

        return $data;
    }

    /** A search has one flag question: marking this one clears any other. */
    private function onlyFlag(Product $product, ProductResultField $field): void
    {
        if ($field->is_record_flag) {
            $product->resultFields()->whereKeyNot($field->id)->where('is_record_flag', true)->get()->each->update(['is_record_flag' => false]);
        }
    }

    private function back(Product $product, ?string $message = null): RedirectResponse
    {
        return to_route('ops.products.edit', [$product, 'tab' => 'results'])->with('status', $message);
    }
}
