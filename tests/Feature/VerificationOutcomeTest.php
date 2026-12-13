<?php

namespace Tests\Feature;

use App\Models\OrderSearch;
use App\Models\Product;
use App\Models\SearchResult;
use App\Services\Reports;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A record found clears a verification but flags a record search. */
class VerificationOutcomeTest extends TestCase
{
    use RefreshDatabase;

    private function outcome(string $category, ?bool $recordFound, array $data = []): array
    {
        $product = new Product(['name' => 'Test', 'category' => $category]);
        $product->setRelation('resultFields', collect());
        $search = new OrderSearch(['record_found' => $recordFound]);
        $search->setRelation('product', $product);
        $search->setRelation('results', collect([new SearchResult(['state' => 'final', 'record_found' => $recordFound, 'data' => $data])]));

        return app(Reports::class)->outcome($search);
    }

    public function test_record_found_in_a_verification_is_a_good_outcome(): void
    {
        $this->assertSame(['label' => 'Verified', 'flag' => false, 'clear' => true], $this->outcome('verification', true));
        $this->assertSame(['label' => 'Not Verified', 'flag' => true, 'clear' => false], $this->outcome('verification', false));
    }

    public function test_record_found_in_a_record_search_needs_review(): void
    {
        $this->assertSame(['label' => 'Record Found', 'flag' => true, 'clear' => false], $this->outcome('criminal', true));
        $this->assertSame(['label' => 'Clear', 'flag' => false, 'clear' => true], $this->outcome('criminal', false));
    }
}
