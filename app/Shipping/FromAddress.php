<?php

namespace App\Shipping;

final readonly class FromAddress
{
    /** @param array<string, string|null> $fields Validated origin address fields. */
    public function __construct(public array $fields) {}
}
