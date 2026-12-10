<?php

namespace App\Shipping;

use App\Exceptions\ShipmentCreationException;
use App\Models\Shipment;
use App\Models\User;
use Illuminate\Database\QueryException;

final class CreateShipmentQuote
{
    public function __construct(private readonly EasyPostClient $easyPost) {}

    public function create(User $owner, array $validated): Shipment
    {
        $fromAddress = new FromAddress($validated['from_address']);
        $toAddress = new ToAddress($validated['to_address']);
        $parcel = new Parcel(
            weight: $validated['weight'],
            length: $validated['length'],
            width: $validated['width'],
            height: $validated['height'],
        );
        $shipment = $this->easyPost->createShipment($fromAddress, $toAddress, $parcel);

        $rate = $this->cheapestUsableRate($shipment['rates'], $shipment['id']);

        try {
            return $owner->shipments()->create([
                'easypost_shipment_id' => $shipment['id'],
                'from_address' => $fromAddress->fields,
                'to_address' => $toAddress->fields,
                ...$parcel->toArray(),
                'easypost_rate_id' => $rate['id'],
                'carrier' => $rate['carrier'],
                'service' => $rate['service'],
                'rate_amount' => $rate['rate'],
                'currency' => $rate['currency'],
                'expires_at' => now()->addMinutes(15),
            ]);
        } catch (QueryException) {
            // The failed insert contains private addresses in its bindings.
            throw new ShipmentCreationException('Unable to save the shipment quote. Please try again.');
        }
    }

    private function cheapestUsableRate(array $rates, string $shipmentId): array
    {
        $cheapestRate = null;
        $lowestCents = PHP_INT_MAX;

        foreach ($rates as $rate) {
            if (! is_array($rate) || ! $this->isUsableRate($rate, $shipmentId)) {
                continue;
            }

            $cents = $this->amountInCents($rate['rate']);
            if ($cents < $lowestCents) {
                $lowestCents = $cents;
                $cheapestRate = $rate;
            }
        }

        return $cheapestRate ?? throw new ShipmentCreationException(
            'No usable USPS rate in USD was returned for this shipment.',
        );
    }

    private function isUsableRate(array $rate, string $shipmentId): bool
    {
        $id = $rate['id'] ?? null;
        $service = $rate['service'] ?? null;
        $amount = $rate['rate'] ?? null;

        return ($rate['shipment_id'] ?? null) === $shipmentId
            && ($rate['mode'] ?? null) === 'test'
            && ($rate['carrier'] ?? null) === 'USPS'
            && ($rate['currency'] ?? null) === 'USD'
            && is_string($id) && strlen($id) <= 255 && preg_match('/\Arate_[a-zA-Z0-9]+\z/', $id) === 1
            && is_string($service) && trim($service) !== '' && mb_strlen($service) <= 100
            && is_string($amount) && Quote::supportsAmount($amount);
    }

    private function amountInCents(string $amount): int
    {
        [$dollars, $fraction] = array_pad(explode('.', $amount, 2), 2, '');

        return (int) $dollars * 100 + (int) str_pad($fraction, 2, '0');
    }
}
