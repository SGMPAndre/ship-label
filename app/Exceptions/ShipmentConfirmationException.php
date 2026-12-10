<?php

namespace App\Exceptions;

use RuntimeException;

class ShipmentConfirmationException extends RuntimeException
{
    public const RATE_REJECTED = 'rate_rejected';

    public const PURCHASE_REJECTED = 'purchase_rejected';

    public const PURCHASE_UNKNOWN = 'purchase_unknown';

    public function __construct(string $message, public readonly ?string $reason = null)
    {
        parent::__construct($message);
    }
}
