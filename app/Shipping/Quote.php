<?php

namespace App\Shipping;

use App\Enums\ShipmentStatus;
use DateTimeImmutable;
use DateTimeInterface;

final readonly class Quote
{
    public function __construct(
        public int $userId,
        public string $easyPostShipmentId,
        public string $easyPostRateId,
        public string $carrier,
        public string $amount,
        public string $currency,
        public int $revision,
        public ShipmentStatus $status,
        public DateTimeImmutable $expiresAt,
        public ?DateTimeImmutable $purchasedAt = null,
    ) {}

    public function isUsable(): bool
    {
        return $this->currency === 'USD' && self::supportsAmount($this->amount);
    }

    public static function supportsAmount(string $amount): bool
    {
        // DECIMAL(10,2) allows up to eight whole digits and two fractional digits.
        return preg_match('/\A[0-9]{1,8}(?:\.[0-9]{1,2})?\z/', $amount) === 1;
    }

    /**
     * Evaluate confirmation eligibility. The purchase claim must enforce
     * these rules atomically against the current shipment row.
     */
    public function allows(
        int $userId,
        string $reviewedRateId,
        int $reviewedRevision,
        DateTimeInterface $now,
    ): bool {
        return $this->userId === $userId
            && $this->status === ShipmentStatus::Pending
            && $this->purchasedAt === null
            && $this->expiresAt > $now
            && $this->carrier === 'USPS'
            && $this->isUsable()
            && preg_match('/\Ashp_[a-zA-Z0-9]+\z/', $this->easyPostShipmentId) === 1
            && preg_match('/\Arate_[a-zA-Z0-9]+\z/', $this->easyPostRateId) === 1
            && $this->easyPostRateId === $reviewedRateId
            && $reviewedRevision > 0
            && $this->revision === $reviewedRevision;
    }
}
