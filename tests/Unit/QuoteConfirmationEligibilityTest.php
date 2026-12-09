<?php

namespace Tests\Unit;

use App\Enums\ShipmentStatus;
use App\Shipping\QuoteConfirmationEligibility;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class QuoteConfirmationEligibilityTest extends TestCase
{
    /** The owner can confirm the current pending quote one second before it expires. */
    public function test_current_quote_is_eligible_just_before_the_deadline(): void
    {
        $this->assertTrue(QuoteConfirmationEligibility::allows(
            $this->pendingQuote(),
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
        $this->assertFalse(QuoteConfirmationEligibility::allows(
            array_replace($this->pendingQuote(), $changes),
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
            'purchased_at' => new DateTimeImmutable('2026-12-09T12:10:00Z'),
        ]];
        yield 'missing saved shipment ID' => [['easypost_shipment_id' => '']];
        yield 'missing saved rate ID' => [['easypost_rate_id' => ''], 10, ''];
        yield 'other carrier' => [['carrier' => 'UPS']];
        yield 'other currency' => [['currency' => 'CAD']];
        yield 'invalid stored amount' => [['rate_amount' => '-0.01']];
    }

    private function pendingQuote(): array
    {
        return [
            'user_id' => 10,
            'easypost_shipment_id' => 'shp_example',
            'easypost_rate_id' => 'rate_example',
            'carrier' => 'USPS',
            'rate_amount' => '8.50',
            'currency' => 'USD',
            'quote_revision' => 2,
            'status' => ShipmentStatus::Pending,
            'expires_at' => new DateTimeImmutable('2026-12-09T12:15:00Z'),
            'purchased_at' => null,
        ];
    }
}
