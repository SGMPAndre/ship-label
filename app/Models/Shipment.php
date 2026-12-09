<?php

namespace App\Models;

use App\Enums\ShipmentStatus;
use Database\Factories\ShipmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'user_id',
    'easypost_shipment_id',
    'from_address',
    'to_address',
    'weight',
    'length',
    'width',
    'height',
    'easypost_rate_id',
    'carrier',
    'service',
    'rate_amount',
    'currency',
    'quote_revision',
    'status',
    'expires_at',
    'purchased_at',
])]
class Shipment extends Model
{
    /** @use HasFactory<ShipmentFactory> */
    use HasFactory;

    protected $attributes = [
        'quote_revision' => 1,
        'status' => ShipmentStatus::Pending->value,
    ];

    protected function casts(): array
    {
        return [
            'from_address' => 'array',
            'to_address' => 'array',
            'weight' => 'decimal:3',
            'length' => 'decimal:3',
            'width' => 'decimal:3',
            'height' => 'decimal:3',
            'rate_amount' => 'decimal:2',
            'quote_revision' => 'integer',
            'status' => ShipmentStatus::class,
            'expires_at' => 'datetime',
            'purchased_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function shippingLabel(): HasOne
    {
        return $this->hasOne(ShippingLabel::class);
    }
}
