<?php

namespace App\Shipping;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

final class EasyPostClient
{
    private const SHIPMENTS_URL = 'https://api.easypost.com/v2/shipments';

    private const CREATION_FAILED = 'Unable to create a shipment with EasyPost.';

    /** @return array{id: string, rates: list<mixed>} */
    public function createShipment(FromAddress $fromAddress, ToAddress $toAddress, Parcel $parcel): array
    {
        // Configure only an EasyPost test API key, even on a deployed app.
        // EasyPost determines the mode from the key. We verify it on the response.
        $key = config('services.easypost.test_key');
        if (! is_string($key) || trim($key) === '') {
            throw new ShipmentCreationException('An EasyPost test key must be configured.');
        }

        try {
            $response = Http::asJson()
                ->withBasicAuth($key, '')
                ->withoutRedirecting()
                ->post(self::SHIPMENTS_URL, [
                    'shipment' => [
                        'from_address' => $fromAddress->fields,
                        'to_address' => $toAddress->fields,
                        'parcel' => $parcel->toArray(),
                    ],
                ]);
        } catch (ConnectionException) {
            throw new ShipmentCreationException(self::CREATION_FAILED);
        }

        if (! $response->successful()) {
            throw new ShipmentCreationException(self::CREATION_FAILED);
        }

        $shipment = $response->json();
        $id = $shipment['id'] ?? null;
        if (! is_string($id) || preg_match('/\Ashp_[a-zA-Z0-9]+\z/', $id) !== 1) {
            throw new ShipmentCreationException(self::CREATION_FAILED);
        }

        if (($shipment['mode'] ?? null) !== 'test') {
            throw new ShipmentCreationException('EasyPost did not return a test-mode shipment.');
        }

        $rates = $shipment['rates'] ?? null;

        return [
            'id' => $id,
            'rates' => is_array($rates) && array_is_list($rates) ? $rates : [],
        ];
    }
}
