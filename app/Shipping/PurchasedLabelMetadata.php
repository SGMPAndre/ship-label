<?php

namespace App\Shipping;

//This class was created to make the metadata more strucutred
final readonly class PurchasedLabelMetadata
{
    public function __construct(
        public ?string $labelId,
        public ?string $labelUrl,
        public ?string $trackingCode,
    ) {}
}
