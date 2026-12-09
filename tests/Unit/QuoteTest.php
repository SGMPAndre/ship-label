<?php

namespace Tests\Unit;

use App\Enums\ShipmentStatus;
use App\Shipping\Quote;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

class QuoteTest extends TestCase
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
        $quote = $this->pendingQuote(['amount' => $amount, 'currency' => $currency]);

        $this->assertSame($expected, $quote->isUsable());
    }

    /** The owner can confirm the current pending quote one second before it expires. */
    public function test_current_quote_is_eligible_just_before_the_deadline(): void
    {
        $this->assertTrue($this->pendingQuote()->allows(
            userId: 10,
            reviewedRateId: 'rate_example',
            reviewedRevision: 2,
            now: new DateTimeImmutable('2026-12-09T12:14:59Z'),
        ));
    }

    /** Change one eligibility input at a time to isolate what prevents confirmation. */
    #[DataProvider('ineligibleConfirmations')]
    public function test_confirmation_rejects_an_ineligible_quote(
        array $changes,
        int $userId = 10,
        string $reviewedRateId = 'rate_example',
        int $reviewedRevision = 2,
        string $now = '2026-12-09T12:14:59Z',
    ): void {
        $this->assertFalse($this->pendingQuote($changes)->allows(
            $userId,
            $reviewedRateId,
            $reviewedRevision,
            new DateTimeImmutable($now),
        ));
    }

    public static function ineligibleConfirmations(): iterable
    {
        yield 'another owner' => [[], 11];
        yield 'wrong rate ID' => [[], 10, 'rate_other'];
        yield 'old revision with the same rate ID' => [[], 10, 'rate_example', 1];
        yield 'exact deadline' => [[], 10, 'rate_example', 2, '2026-12-09T12:15:00Z'];
        yield 'past the deadline' => [[], 10, 'rate_example', 2, '2026-12-09T12:15:01Z'];
        yield 'already claimed' => [['status' => ShipmentStatus::Purchasing]];
        yield 'already purchased' => [['status' => ShipmentStatus::Purchased]];
        yield 'failed' => [['status' => ShipmentStatus::Failed]];
        yield 'outcome unknown' => [['status' => ShipmentStatus::Unknown]];
        yield 'pending row with a recorded purchase' => [[
            'purchasedAt' => new DateTimeImmutable('2026-12-09T12:10:00Z'),
        ]];
        yield 'missing saved shipment ID' => [['easyPostShipmentId' => '']];
        yield 'missing saved rate ID' => [['easyPostRateId' => ''], 10, ''];
        yield 'other carrier' => [['carrier' => 'UPS']];
        yield 'other currency' => [['currency' => 'CAD']];
        yield 'invalid stored amount' => [['amount' => '-0.01']];
    }

    private function pendingQuote(array $changes = []): Quote
    {
        return new Quote(...array_replace([
            'userId' => 10,
            'easyPostShipmentId' => 'shp_example',
            'easyPostRateId' => 'rate_example',
            'carrier' => 'USPS',
            'amount' => '8.50',
            'currency' => 'USD',
            'revision' => 2,
            'status' => ShipmentStatus::Pending,
            'expiresAt' => new DateTimeImmutable('2026-12-09T12:15:00Z'),
        ], $changes));
    }
}
