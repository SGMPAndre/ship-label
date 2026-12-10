<?php

namespace App\Http\Controllers;

use App\Exceptions\ShipmentConfirmationException;
use App\Http\Requests\ConfirmShipmentRequest;
use App\Models\Shipment;
use App\Shipping\ConfirmShipment;
use Illuminate\Http\Response;

class ShipmentController extends Controller
{
    public function confirm(
        ConfirmShipmentRequest $request,
        Shipment $shipment,
        ConfirmShipment $confirmation,
    ): Response {
        $validated = $request->validated();

        try {
            $confirmation->confirm(
                $request->user(),
                $shipment->id,
                $validated['rate_id'],
                (int) $validated['quote_revision'],
            );
        } catch (ShipmentConfirmationException $exception) {
            abort(409, $exception->getMessage());
        }

        return response()->noContent();
    }
}
