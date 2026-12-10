<?php

namespace App\Shipping;

use App\Exceptions\ShipmentConfirmationException;
use App\Exceptions\ShipmentCreationException;
use App\Exceptions\ShipmentVerificationException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

final class EasyPostClient
{
    private const SHIPMENTS_URL = 'https://api.easypost.com/v2/shipments';

    private const CREATION_FAILED = 'Unable to create a shipment with EasyPost.';

    private const PURCHASE_UNCONFIRMED = 'The purchase outcome is unknown. Verify its status before buying postage again.';

    /** @return array{id: string, rates: list<mixed>} */
    public function createShipment(FromAddress $fromAddress, ToAddress $toAddress, Parcel $parcel): array
    {
        // Configure only an EasyPost test API key, even on a deployed app.
        // EasyPost determines the mode from the key. We verify it on the response.
        $key = $this->configuredTestKey();
        if ($key === null) {
            throw new ShipmentCreationException('An EasyPost test key must be configured.');
        }

        try {
            $response = $this->request($key)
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
        if (! is_string($id) || strlen($id) > 255 || preg_match('/\Ashp_[a-zA-Z0-9]+\z/', $id) !== 1) {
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

    public function requireTestKey(): void
    {
        $this->testKeyForPurchase();
    }

    public function buyShipment(string $shipmentId, string $rateId): PurchasedLabelMetadata
    {
        $key = $this->testKeyForPurchase();
        $url = self::SHIPMENTS_URL.'/'.$shipmentId;
        $this->verifyTestShipment($url, $shipmentId, $key);

        try {
            $response = $this->request($key)->post($url.'/buy', ['rate' => ['id' => $rateId]]);
        } catch (ConnectionException) {
            throw new ShipmentConfirmationException(
                self::PURCHASE_UNCONFIRMED,
                ShipmentConfirmationException::PURCHASE_UNKNOWN,
            );
        }

        $shipment = $response->json();
        if ($response->clientError() && ! in_array($response->status(), [408, 429], true)) {
            $code = $shipment['code'] ?? null;
            if (in_array($code, ['SHIPMENT.MISSING_RATE', 'SHIPMENT.RATE.CARRIER_ACCOUNT_INVALID'], true)) {
                throw new ShipmentConfirmationException(
                    'EasyPost rejected the saved rate. A new shipment quotation is required.',
                    ShipmentConfirmationException::RATE_REJECTED,
                );
            }

            if ($code === 'SHIPMENT.MISSING_INFORMATION') {
                throw new ShipmentConfirmationException(
                    'EasyPost rejected the purchase because shipment information was missing. Review the shipment details.',
                    ShipmentConfirmationException::PURCHASE_REJECTED,
                );
            }
        }

        if (! $response->successful()
            || ($shipment['id'] ?? null) !== $shipmentId
            || ($shipment['mode'] ?? null) !== 'test'
            || ($shipment['selected_rate']['id'] ?? null) !== $rateId) {
            throw new ShipmentConfirmationException(
                self::PURCHASE_UNCONFIRMED,
                ShipmentConfirmationException::PURCHASE_UNKNOWN,
            );
        }

        // A confirmed purchase can lack the metadata needed to save its label.
        $labelId = $shipment['postage_label']['id'] ?? null;
        $labelUrl = $shipment['postage_label']['label_url'] ?? null;
        $trackingCode = $shipment['tracking_code'] ?? null;

        return new PurchasedLabelMetadata(
            labelId: is_string($labelId) ? $labelId : null,
            labelUrl: is_string($labelUrl) ? $labelUrl : null,
            trackingCode: is_string($trackingCode) ? $trackingCode : null,
        );
    }

    private function verifyTestShipment(string $url, string $shipmentId, string $key): void
    {
        $message = 'EasyPost did not verify the saved shipment in test mode.';
        try {
            $response = $this->request($key)->get($url);
        } catch (ConnectionException) {
            throw new ShipmentVerificationException($message);
        }

        $shipment = $response->json();
        if (! $response->successful()
            || ($shipment['id'] ?? null) !== $shipmentId
            || ($shipment['mode'] ?? null) !== 'test') {
            throw new ShipmentVerificationException($message);
        }
    }

    private function request(string $key): PendingRequest
    {
        return Http::asJson()->withBasicAuth($key, '')->withoutRedirecting();
    }

    private function configuredTestKey(): ?string
    {
        $key = config('services.easypost.test_key');

        return is_string($key) && trim($key) !== '' ? $key : null;
    }

    private function testKeyForPurchase(): string
    {
        return $this->configuredTestKey()
            ?? throw new ShipmentVerificationException('An EasyPost test key must be configured.');
    }
}
