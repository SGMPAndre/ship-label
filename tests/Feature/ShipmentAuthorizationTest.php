<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureShipmentOwner;
use App\Models\Shipment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ShipmentAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    /** The owner reaches the handler, while the same request from another user is forbidden. */
    #[TestWith(['GET', 'review'])]
    #[TestWith(['POST', 'confirm'])]
    public function test_only_the_shipment_owner_can_review_or_confirm_its_quote(string $method, string $action): void
    {
        Route::match([$method], "/_test/shipments/{shipment}/{$action}", fn (Shipment $shipment) => response()->noContent())
            ->middleware(['web', 'auth', EnsureShipmentOwner::class]);

        $shipment = Shipment::factory()->create();
        $otherUser = User::factory()->create();
        $url = "/_test/shipments/{$shipment->id}/{$action}";

        $this->actingAs($shipment->user)->call($method, $url)->assertNoContent();
        $this->actingAs($otherUser)->call($method, $url)->assertForbidden();
    }
}
