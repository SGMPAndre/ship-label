<?php

namespace App\Exceptions;

use RuntimeException;

final class LabelUnavailableException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('The shipment was purchased, but its label is unavailable.');
    }
}
