<?php

namespace Database\Factories;

use App\Models\Shipment;
use App\Models\ShippingLabel;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<ShippingLabel> */
class ShippingLabelFactory extends Factory
{
    public function definition(): array
    {
        return [
            'shipment_id' => Shipment::factory()->purchased(),
            'easypost_label_id' => 'pl_'.Str::random(32),
            'file_path' => fn (array $attributes) => "shipping-labels/{$attributes['shipment_id']}/label.png",
            'mime_type' => 'image/png',
        ];
    }
}
