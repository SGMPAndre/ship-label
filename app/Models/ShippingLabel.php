<?php

namespace App\Models;

use Database\Factories\ShippingLabelFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['shipment_id', 'easypost_label_id', 'file_path', 'mime_type', 'tracking_code'])]
class ShippingLabel extends Model
{
    /** @use HasFactory<ShippingLabelFactory> */
    use HasFactory;

    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class);
    }
}
