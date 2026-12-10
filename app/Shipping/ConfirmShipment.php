<?php

namespace App\Shipping;

use App\Enums\ShipmentStatus;
use App\Exceptions\ShipmentConfirmationException;
use App\Exceptions\ShipmentVerificationException;
use App\Models\Shipment;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class ConfirmShipment
{
    public function __construct(private readonly EasyPostClient $easyPost) {}

    /** @return array{shipment: Shipment, label: PurchasedLabelMetadata} */
    public function confirm(User $owner, int $shipmentId, string $reviewedRateId, int $quoteRevision): array
    {
        $this->easyPost->requireTestKey();

        if (DB::transactionLevel() !== 0) {
            throw new ShipmentConfirmationException('Shipment confirmation requires a committed purchase claim.');
        }

        $shipment = $this->claim($owner->id, $shipmentId, $reviewedRateId, $quoteRevision);

        try {
            $label = $this->easyPost->buyShipment($shipment->easypost_shipment_id, $shipment->easypost_rate_id);
        } catch (ShipmentVerificationException $exception) {
            // Verification stopped the operation before any buy was sent.
            $this->finishClaim($shipment, ShipmentStatus::Pending);
            throw $exception;
        } catch (ShipmentConfirmationException $exception) {
            $status = match ($exception->reason) {
                ShipmentConfirmationException::RATE_REJECTED,
                ShipmentConfirmationException::PURCHASE_REJECTED => ShipmentStatus::Failed,
                default => ShipmentStatus::Unknown,
            };
            $this->finishClaim($shipment, $status);
            throw $exception;
        }

        return [
            'shipment' => $this->finishClaim($shipment, ShipmentStatus::Purchased),
            'label' => $label,
        ];
    }

    private function claim(int $ownerId, int $shipmentId, string $reviewedRateId, int $quoteRevision): Shipment
    {
        return DB::transaction(function () use ($ownerId, $shipmentId, $reviewedRateId, $quoteRevision) {
            $shipment = Shipment::query()
                ->whereKey($shipmentId)
                ->where('user_id', $ownerId)
                ->lockForUpdate()
                ->first();

            if ($shipment === null) {
                throw new ShipmentConfirmationException('The shipment quote cannot be confirmed.');
            }

            $quote = new Quote(
                userId: $shipment->user_id,
                easyPostShipmentId: $shipment->easypost_shipment_id,
                easyPostRateId: $shipment->easypost_rate_id,
                carrier: $shipment->carrier,
                amount: $shipment->rate_amount,
                currency: $shipment->currency,
                revision: $shipment->quote_revision,
                status: $shipment->status,
                expiresAt: $shipment->expires_at->toImmutable(),
                purchasedAt: $shipment->purchased_at?->toImmutable(),
            );

            if (! $quote->allows($ownerId, $reviewedRateId, $quoteRevision, now())
                || ! $shipment->update(['status' => ShipmentStatus::Purchasing])) {
                throw new ShipmentConfirmationException('The shipment quote cannot be confirmed.');
            }

            return $shipment;
        });
    }

    private function finishClaim(Shipment $shipment, ShipmentStatus $status): Shipment
    {
        $updated = Shipment::query()
            ->whereKey($shipment->id)
            ->where('status', ShipmentStatus::Purchasing->value)
            ->where('quote_revision', $shipment->quote_revision)
            ->whereNull('purchased_at')
            ->update([
                'status' => $status->value,
                'purchased_at' => $status === ShipmentStatus::Purchased ? now() : null,
            ]);

        if ($updated !== 1) {
            throw new ShipmentConfirmationException('The shipment purchase claim could not be finalized.');
        }

        return $shipment->refresh();
    }
}
