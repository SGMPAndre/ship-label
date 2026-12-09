<?php

namespace Database\Factories;

use App\Enums\ShipmentStatus;
use App\Models\Shipment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Shipment> */
class ShipmentFactory extends Factory
{
    public function definition(): array
    {
        $address = [
            'name' => 'Example Sender',
            'street1' => '100 Example Way',
            'street2' => null,
            'city' => 'Boston',
            'state' => 'MA',
            'zip' => '02108',
            'country' => 'US',
        ];

        return [
            'user_id' => User::factory(),
            'easypost_shipment_id' => 'shp_'.Str::random(32),
            'from_address' => $address,
            'to_address' => array_replace($address, [
                'name' => 'Example Recipient',
                'street1' => '200 Example Way',
            ]),
            'weight' => '16.000',
            'length' => '8.000',
            'width' => '6.000',
            'height' => '4.000',
            'easypost_rate_id' => 'rate_'.Str::random(32),
            'carrier' => 'USPS',
            'service' => 'Priority',
            'rate_amount' => '8.50',
            'currency' => 'USD',
            'expires_at' => now()->addMinutes(15),
        ];
    }

    public function purchased(): static
    {
        return $this->state(fn () => [
            'status' => ShipmentStatus::Purchased,
            'purchased_at' => now(),
        ]);
    }
}
