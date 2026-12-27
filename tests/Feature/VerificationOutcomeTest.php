<?php

namespace Tests\Feature;

use App\Models\OrderSearch;
use App\Models\Product;
use App\Models\ProductResultField;
use App\Models\SearchResult;
use App\Services\Reports;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Each search's Result Form says which answer needs review: No in a verification, Yes in a record search. */
class VerificationOutcomeTest extends TestCase
{
    use RefreshDatabase;

    private function outcome(string $flagWhen, ?bool $recordFound, array $data = []): array
    {
        $product = new Product(['name' => 'Test']);
        $product->setRelation('resultFields', collect([new ProductResultField(['key' => 'found', 'type' => 'yes_no', 'is_record_flag' => true, 'flag_when' => $flagWhen])]));
        $search = new OrderSearch(['record_found' => $recordFound]);
        $search->setRelation('product', $product);
        $search->setRelation('results', collect([new SearchResult(['state' => 'final', 'record_found' => $recordFound, 'data' => $data])]));

        return app(Reports::class)->outcome($search);
    }

    public function test_record_found_in_a_verification_is_a_good_outcome(): void
    {
        $this->assertSame(['label' => 'Verified', 'flag' => false, 'clear' => true], $this->outcome('no', true));
        $this->assertSame(['label' => 'Not Verified', 'flag' => true, 'clear' => false], $this->outcome('no', false));
    }

    public function test_record_found_in_a_record_search_needs_review(): void
    {
        $this->assertSame(['label' => 'Record Found', 'flag' => true, 'clear' => false], $this->outcome('yes', true));
        $this->assertSame(['label' => 'Clear', 'flag' => false, 'clear' => true], $this->outcome('yes', false));
    }
}
