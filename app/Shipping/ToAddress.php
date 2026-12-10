<?php

namespace App\Shipping;

final readonly class ToAddress
{
    /** @param array<string, string|null> $fields Validated destination address fields. */
    public function __construct(public array $fields) {}
}
