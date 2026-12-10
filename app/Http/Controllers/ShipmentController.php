<?php

namespace App\Http\Controllers;

use App\Exceptions\LabelUnavailableException;
use App\Exceptions\ShipmentConfirmationException;
use App\Http\Requests\ConfirmShipmentRequest;
use App\Models\Shipment;
use App\Shipping\ConfirmShipment;
use App\Shipping\StoreShippingLabel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

class ShipmentController extends Controller
{
    public function confirm(
        ConfirmShipmentRequest $request,
        Shipment $shipment,
        ConfirmShipment $confirmation,
        StoreShippingLabel $storeLabel,
    ): Response|JsonResponse {
        $validated = $request->validated();

        try {
            $purchase = $confirmation->confirm(
                $request->user(),
                $shipment->id,
                $validated['rate_id'],
                (int) $validated['quote_revision'],
            );
        } catch (ShipmentConfirmationException $exception) {
            if ($exception->reason !== null && $request->expectsJson()) {
                return response()->json([
                    'code' => $exception->reason,
                    'message' => $exception->getMessage(),
                ], 409);
            }

            abort(409, $exception->getMessage());
        }

        try {
            $storeLabel->store($purchase['shipment'], $purchase['label']);
        } catch (LabelUnavailableException $exception) {
            return response()->json([
                'code' => 'label_unavailable',
                'message' => $exception->getMessage(),
            ], 409);
        }

        return response()->noContent();
    }
}
