<?php

namespace Tests\Unit;

use App\Shipping\QuoteAmount;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

class QuoteAmountTest extends TestCase
{
    /** Accept nonnegative USD amounts that fit DECIMAL(10,2). */
    #[TestWith(['8.50', 'USD', true])]
    #[TestWith(['0.00', 'USD', true])]
    #[TestWith(['99999999.99', 'USD', true])]
    #[TestWith(['-0.01', 'USD', false])]
    #[TestWith(['free', 'USD', false])]
    #[TestWith(['8.501', 'USD', false])]
    #[TestWith(['100000000.00', 'USD', false])]
    #[TestWith(['8.50', 'CAD', false])]
    public function test_quote_requires_a_nonnegative_usd_amount_within_supported_precision(
        string $amount,
        string $currency,
        bool $expected,
    ): void {
        $this->assertSame($expected, QuoteAmount::isUsable($amount, $currency));
    }
}
