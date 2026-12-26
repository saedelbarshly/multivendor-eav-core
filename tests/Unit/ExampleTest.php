<?php

namespace Tests\Unit;

use PhpOffice\PhpSpreadsheet\Calculation\Statistical\Distributions\F;
use PHPUnit\Framework\TestCase;

class ExampleTest extends TestCase
{
    /**
     * A basic test example.
     */
    public function test_that_true_is_true(): void
    {
        $this->assertTrue(true);
    }

    public function test_that_false_is_false(): void
    {
        $this->assertFalse(false);
    }

    public function test_it_calculates_vat_for_decimal_amount()
    {
        $amount = 250.75;
        $expectedVat = 250.75 * 0.12;

        $this->assertEquals($expectedVat, vat($amount));
    }
}
