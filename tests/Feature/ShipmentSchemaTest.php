<?php

namespace Tests\Feature;

use App\Enums\ShipmentStatus;
use App\Models\Shipment;
use App\Models\ShippingLabel;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ShipmentSchemaTest extends TestCase
{
    use RefreshDatabase;

    /** A user can own multiple shipments, and a label inherits its owner through its shipment. */
    public function test_shipment_and_label_relationships_preserve_ownership(): void
    {
        $owner = User::factory()->create();
        $pending = Shipment::factory()->for($owner)->create();
        $purchased = Shipment::factory()->for($owner)->purchased()->create();
        $label = ShippingLabel::factory()->for($purchased)->create();

        $this->assertEqualsCanonicalizing(
            [$pending->id, $purchased->id],
            $owner->shipments->modelKeys(),
        );
        $this->assertTrue($pending->user->is($owner));
        $this->assertNull($pending->shippingLabel);
        $this->assertTrue($purchased->shippingLabel->is($label));
        $this->assertTrue($label->shipment->is($purchased));
        $this->assertTrue($label->shipment->user->is($owner));
    }

    /** Each child row requires an existing parent. */
    #[TestWith([Shipment::class, 'user_id'])]
    #[TestWith([ShippingLabel::class, 'shipment_id'])]
    public function test_orphaned_shipment_and_label_inserts_are_rejected(string $model, string $foreignKey): void
    {
        $this->assertMysqlRejects(
            fn () => $model::factory()->create([$foreignKey => 999_999]),
            1452,
        );
    }

    /** Deleting a parent with dependents must preserve both the parent and its related records. */
    public function test_deleting_a_parent_with_dependents_is_restricted(): void
    {
        $label = ShippingLabel::factory()->create();
        $shipment = $label->shipment;
        $owner = $shipment->user;

        $this->assertMysqlRejects(fn () => $owner->delete(), 1451);
        $this->assertMysqlRejects(fn () => $shipment->delete(), 1451);

        $this->assertModelExists($owner);
        $this->assertModelExists($shipment);
        $this->assertModelExists($label);
    }

    /** A distinct external label ID still cannot produce a second label for the same shipment. */
    public function test_a_shipment_cannot_have_two_local_labels(): void
    {
        $label = ShippingLabel::factory()->create();

        $this->assertMysqlRejects(
            fn () => ShippingLabel::factory()->for($label->shipment)->create(),
            1062,
        );

        $this->assertSame([$label->id], ShippingLabel::where('shipment_id', $label->shipment_id)->pluck('id')->all());
    }

    /** External shipment and label IDs stay unique across different parent records. */
    #[TestWith([Shipment::class, 'easypost_shipment_id'])]
    #[TestWith([ShippingLabel::class, 'easypost_label_id'])]
    public function test_external_shipment_and_label_ids_are_unique(string $model, string $externalId): void
    {
        $original = $model::factory()->create();

        $this->assertMysqlRejects(
            fn () => $model::factory()->create([$externalId => $original->{$externalId}]),
            1062,
        );
    }

    /** Compare values read directly from MySQL so model casts cannot hide a precision mismatch. */
    public function test_quote_and_parcel_values_round_trip_without_precision_loss(): void
    {
        $deadline = '2026-12-09 12:15:00';
        $shipment = Shipment::factory()->create([
            'rate_amount' => '12345678.90',
            'weight' => '16.125',
            'length' => '8.001',
            'width' => '6.234',
            'height' => '4.567',
            'expires_at' => $deadline,
        ]);

        $stored = DB::table('shipments')->where('id', $shipment->id)->first();

        $this->assertSame('12345678.90', $stored->rate_amount);
        $this->assertSame('16.125', $stored->weight);
        $this->assertSame('8.001', $stored->length);
        $this->assertSame('6.234', $stored->width);
        $this->assertSame('4.567', $stored->height);
        $this->assertSame('02108', $shipment->fresh()->from_address['zip']);
        $this->assertSame($deadline, $stored->expires_at);
    }

    /** Omit status and revision on insert to exercise the database defaults. */
    public function test_new_shipments_default_to_pending_and_revision_one(): void
    {
        $attributes = Shipment::factory()->make()->getAttributes();
        unset($attributes['status'], $attributes['quote_revision']);
        $attributes['created_at'] = now();
        $attributes['updated_at'] = now();

        $id = DB::table('shipments')->insertGetId($attributes);
        $shipment = Shipment::findOrFail($id);

        $this->assertSame(ShipmentStatus::Pending, $shipment->status);
        $this->assertSame(1, $shipment->quote_revision);
        $this->assertNull($shipment->purchased_at);
        $this->assertNull($shipment->shippingLabel);
    }

    private function assertMysqlRejects(callable $operation, int $errorCode): void
    {
        try {
            $operation();
        } catch (QueryException $exception) {
            $this->assertSame($errorCode, $exception->errorInfo[1]);

            return;
        }

        $this->fail("Expected MySQL to reject the operation with error {$errorCode}.");
    }
}
