<?php

namespace App\Enums;

enum ShipmentStatus: string
{
    case Pending = 'pending';
    case Purchasing = 'purchasing';
    case Purchased = 'purchased';
    case Failed = 'failed';
    case Unknown = 'unknown';
}
