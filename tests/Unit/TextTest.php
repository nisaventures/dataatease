<?php

namespace Tests\Unit;

use App\Support\Text;
use PHPUnit\Framework\TestCase;

class TextTest extends TestCase
{
    public function test_names_ending_with_a_period_do_not_get_a_second_one(): void
    {
        $this->assertSame('Screening for Sample Client Inc. It takes 10 minutes.', Text::fill('Screening for {company}. It takes 10 minutes.', ['{company}' => 'Sample Client Inc.']));
        $this->assertSame('Screening for Acme. Done.', Text::fill('Screening for {company}. Done.', ['{company}' => 'Acme']));
        $this->assertSame('Acme Inc., Atlanta', Text::fill('{company}, Atlanta', ['{company}' => 'Acme Inc.']));
        $this->assertSame('Sample Client Inc.', Text::sentenceEnd('Sample Client Inc.'));
        $this->assertSame('Acme.', Text::sentenceEnd('Acme'));
    }
}
