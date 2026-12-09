<?php

namespace Tests\Feature;

use App\Models\Shipment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ShipmentAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    /** Check both actors so a policy that denies everyone cannot pass. */
    #[TestWith(['view'])]
    #[TestWith(['confirm'])]
    public function test_only_the_shipment_owner_can_review_or_confirm_its_quote(string $ability): void
    {
        $shipment = Shipment::factory()->create();
        $otherUser = User::factory()->create();

        $this->assertTrue(Gate::forUser($shipment->user)->allows($ability, $shipment));
        $this->assertFalse(Gate::forUser($otherUser)->allows($ability, $shipment));
    }
}
