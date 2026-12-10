<?php

namespace App\Shipping;

final readonly class PurchasedLabelMetadata
{
    public function __construct(
        public ?string $labelId,
        public ?string $labelUrl,
        public ?string $trackingCode,
    ) {}
}
