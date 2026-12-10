<?php

namespace App\Http\Controllers;

use App\Enums\ShipmentStatus;
use App\Exceptions\LabelUnavailableException;
use App\Exceptions\ShipmentConfirmationException;
use App\Exceptions\ShipmentCreationException;
use App\Http\Requests\ConfirmShipmentRequest;
use App\Http\Requests\StoreShipmentRequest;
use App\Models\Shipment;
use App\Shipping\ConfirmShipment;
use App\Shipping\CreateShipmentQuote;
use App\Shipping\StoreShippingLabel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class ShipmentController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('Shipments/Create');
    }

    public function store(StoreShipmentRequest $request, CreateShipmentQuote $quotes): RedirectResponse
    {
        try {
            $shipment = $quotes->create($request->user(), $request->validated());
        } catch (ShipmentCreationException $exception) {
            return to_route('dashboard')->withErrors(['shipment' => $exception->getMessage()]);
        }

        return to_route('shipments.review', $shipment);
    }

    public function review(Request $request, Shipment $shipment): HttpResponse
    {
        $now = now();
        $expired = $shipment->expires_at->lte($now);

        $status = $shipment->status === ShipmentStatus::Pending && $expired
            ? 'expired'
            : $shipment->status->value;

        return Inertia::render('Shipments/Review', [
            'shipment' => $shipment->only([
                'from_address', 'to_address', 'weight', 'length', 'width', 'height',
                'carrier', 'service', 'rate_amount', 'currency', 'quote_revision',
            ]),
            'rate_id' => $shipment->easypost_rate_id,
            'expires_at' => $shipment->expires_at->toIso8601String(),
            'status' => $status,
            'confirm_url' => route('shipments.confirm', $shipment, absolute: false),
        ])->toResponse($request)->header('Cache-Control', 'private, no-store');
    }

    public function confirm(
        ConfirmShipmentRequest $request,
        Shipment $shipment,
        ConfirmShipment $confirmation,
        StoreShippingLabel $storeLabel,
    ): HttpResponse {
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

            if ($request->header('X-Inertia')) {
                return to_route('shipments.review', $shipment)
                    ->withErrors(['confirmation' => $exception->getMessage()]);
            }

            abort(409, $exception->getMessage());
        }

        try {
            $label = $storeLabel->store($purchase['shipment'], $purchase['label']);
        } catch (LabelUnavailableException $exception) {
            if ($request->header('X-Inertia')) {
                return to_route('shipments.review', $shipment)
                    ->withErrors(['confirmation' => $exception->getMessage()]);
            }

            return response()->json([
                'code' => 'label_unavailable',
                'message' => $exception->getMessage(),
            ], 409);
        }

        if ($request->header('X-Inertia')) {
            return to_route('labels.details', $label);
        }

        return response()->noContent();
    }
}
