<?php

namespace Tests\Feature;

use App\Http\Requests\StoreShipmentRequest;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ShipmentInputValidationTest extends TestCase
{
    /** Accept a valid shipment and preserve leading zeros in both ZIP codes. */
    public function test_valid_us_addresses_and_parcel_are_accepted(): void
    {
        $validated = $this->validateShipment($this->validShipmentInput());

        $this->assertSame('US', $validated['from_address']['country']);
        $this->assertSame('02108', $validated['from_address']['zip']);
        $this->assertSame('US', $validated['to_address']['country']);
        $this->assertSame('02109', $validated['to_address']['zip']);
        $this->assertEquals(16.125, $validated['weight']);
    }

    /** Reject invalid or non-US addresses on either side and identify the offending field. */
    #[TestWith(['from_address', null])]
    #[TestWith(['to_address', null])]
    #[TestWith(['from_address.street1', null])]
    #[TestWith(['to_address.street1', null])]
    #[TestWith(['from_address.zip', 'ABC'])]
    #[TestWith(['to_address.zip', 'ABC'])]
    #[TestWith(['from_address.country', 'CA'])]
    #[TestWith(['to_address.country', 'CA'])]
    public function test_shipment_input_requires_valid_us_origin_and_destination(string $field, mixed $value): void
    {
        $this->assertInvalidShipmentField($field, $value);
    }

    /** Each parcel measurement must be present, positive, numeric, and fit the stored precision. */
    #[DataProvider('invalidParcelMeasurements')]
    public function test_parcel_requires_positive_supported_weight_and_dimensions(string $field, mixed $value): void
    {
        $this->assertInvalidShipmentField($field, $value);
    }

    public static function invalidParcelMeasurements(): iterable
    {
        foreach (['weight', 'length', 'width', 'height'] as $field) {
            foreach ([
                'missing' => null,
                'nonnumeric' => 'heavy',
                'zero' => '0',
                'negative' => '-0.001',
                'excess precision' => '1.0001',
                'overflow' => '10000000.000',
            ] as $case => $value) {
                yield "$field $case" => [$field, $value];
            }
        }
    }

    private function assertInvalidShipmentField(string $field, mixed $value): void
    {
        $input = $this->validShipmentInput();

        if ($value === null) {
            Arr::forget($input, $field);
        } else {
            Arr::set($input, $field, $value);
        }

        try {
            $this->validateShipment($input);
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($field, $exception->errors());

            return;
        }

        $this->fail("Expected validation to reject $field.");
    }

    private function validateShipment(array $input): array
    {
        $this->actingAs(User::factory()->make());
        $this->app['request']->replace($input);

        return $this->app->make(StoreShipmentRequest::class)->validated();
    }

    private function validShipmentInput(): array
    {
        $address = [
            'name' => 'Example Sender',
            'street1' => '100 Example Way',
            'city' => 'Boston',
            'state' => 'MA',
            'zip' => '02108',
            'country' => 'US',
            'phone' => '6175550100',
        ];

        return [
            'from_address' => $address,
            'to_address' => array_replace($address, [
                'name' => 'Example Recipient',
                'street1' => '200 Example Way',
                'zip' => '02109',
            ]),
            'weight' => '16.125',
            'length' => '8.001',
            'width' => '6.234',
            'height' => '4.567',
        ];
    }
}
