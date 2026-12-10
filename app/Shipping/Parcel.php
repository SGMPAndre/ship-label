<?php

namespace App\Shipping;

final readonly class Parcel
{
    // Weight is in ounces. Length, width, and height are in inches.
    public function __construct(
        public string|int|float $weight,
        public string|int|float $length,
        public string|int|float $width,
        public string|int|float $height,
    ) {}

    public function toArray(): array
    {
        return [
            'weight' => $this->weight,
            'length' => $this->length,
            'width' => $this->width,
            'height' => $this->height,
        ];
    }
}
