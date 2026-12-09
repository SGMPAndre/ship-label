<?php

namespace App\Http\Middleware;

use App\Models\Shipment;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

//Middleware to check authentication of shipment view
class EnsureShipmentOwner
{
    public function handle(Request $request, Closure $next): Response
    {
        $shipment = $request->route('shipment');
        $userId = $request->user()?->getKey();

        abort_unless(
            $shipment instanceof Shipment && $userId !== null && $userId === $shipment->user_id,
            403,
        );

        return $next($request);
    }
}
