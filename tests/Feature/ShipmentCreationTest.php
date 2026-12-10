<?php

namespace Tests\Feature;

use App\Enums\ShipmentStatus;
use App\Exceptions\ShipmentCreationException;
use App\Models\Shipment;
use App\Models\User;
use App\Shipping\CreateShipmentQuote;
use App\Shipping\EasyPostClient;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ShipmentCreationTest extends TestCase
{
    use RefreshDatabase;

    private const CREATE_URL = 'https://api.easypost.com/v2/shipments';

    private const TEST_KEY = 'fake-easypost-test-key';

    private const SHIPMENT_ID = 'shp_example';

    private const RATE_ID = 'rate_example';

    private const NO_USABLE_RATE = 'No usable USPS rate in USD was returned for this shipment.';

    private const CREATION_FAILED = 'Unable to create a shipment with EasyPost.';

    private CreateShipmentQuote $createShipmentQuote;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('inertia.pages.paths', [resource_path('js/Pages')]);
        Http::preventStrayRequests();
        Config::set('services.easypost.test_key', self::TEST_KEY);
        $this->createShipmentQuote = new CreateShipmentQuote(new EasyPostClient);
    }

    public function test_inertia_create_validates_input_and_redirects_to_the_owners_review(): void
    {
        $this->withoutVite();
        $owner = User::factory()->create();
        $headers = ['X-Inertia' => 'true'];
        $this->get('/dashboard')->assertRedirect('/login');
        $this->post('/shipments', $this->shipmentInput())->assertRedirect('/login');

        $this->actingAs($owner)->get('/dashboard')->assertInertia(fn (Assert $page) => $page
            ->component('Shipments/Create'));

        $this->from('/dashboard')->post('/shipments', ['from_address' => ['zip' => 'bad']], $headers)
            ->assertRedirect('/dashboard')->assertSessionHasErrors('from_address.zip');
        Http::assertNothingSent();

        $this->fakeCreation(fn () => Http::response($this->shipmentResponse(), 201));
        $response = $this->post('/shipments', $this->shipmentInput(), $headers);
        $shipment = $owner->shipments()->sole();
        $review = "/shipments/{$shipment->id}/review";
        $response->assertRedirect($review);
        $this->get($review)->assertInertia(fn (Assert $page) => $page
            ->component('Shipments/Review')
            ->where('status', 'pending')
            ->where('rate_id', self::RATE_ID)
            ->where('shipment.quote_revision', 1)
            ->where('shipment.rate_amount', '9.99')
            ->where('shipment.from_address.zip', '02108')
            ->missing('shipment.easypost_shipment_id'));
        $this->actingAs(User::factory()->create())->get($review)->assertForbidden();
        Http::assertSentCount(1);
    }

    public function test_inertia_create_surfaces_unavailable_quotes_on_the_form(): void
    {
        $this->fakeCreation(fn () => Http::response($this->shipmentResponse(['rates' => []]), 201));

        $this->actingAs(User::factory()->create())
            ->post('/shipments', $this->shipmentInput(), ['X-Inertia' => 'true'])
            ->assertRedirect('/dashboard')->assertSessionHasErrors(['shipment' => self::NO_USABLE_RATE]);
        $this->assertDatabaseEmpty('shipments');
    }

    public function test_inertia_create_reports_a_quote_save_failure_without_disclosing_the_insert(): void
    {
        $existing = Shipment::factory()->create(['easypost_shipment_id' => self::SHIPMENT_ID]);
        $this->fakeCreation(fn () => Http::response($this->shipmentResponse(), 201));

        $this->actingAs(User::factory()->create())
            ->post('/shipments', $this->shipmentInput(), ['X-Inertia' => 'true'])
            ->assertRedirect('/dashboard')
            ->assertSessionHasErrors(['shipment' => 'Unable to save the shipment quote. Please try again.']);

        $this->assertDatabaseCount('shipments', 1);
        $this->assertTrue(Shipment::query()->sole()->is($existing));
        Http::assertSentCount(1);
    }

    /** Send one authenticated JSON request and preserve leading zeros in ZIP codes. */
    public function test_creates_an_easypost_shipment_with_test_key_and_validated_input(): void
    {
        $owner = User::factory()->create();
        $input = $this->shipmentInput();
        $this->fakeCreation(fn () => Http::response($this->shipmentResponse(), 201));

        $quote = $this->createShipmentQuote->create($owner, $input);

        $this->assertSame(self::SHIPMENT_ID, $quote->easypost_shipment_id);
        Http::assertSentCount(1);
        [$request] = Http::recorded()->first();
        $this->assertSame('POST', $request->method());
        $this->assertSame(self::CREATE_URL, $request->url());
        $this->assertTrue($request->hasHeader('Authorization', 'Basic '.base64_encode(self::TEST_KEY.':')));
        $this->assertTrue($request->hasHeader('Content-Type', 'application/json'));

        $payload = $request->data();
        $this->assertEquals([
            'shipment' => [
                'from_address' => $input['from_address'],
                'to_address' => $input['to_address'],
                'parcel' => [
                    'weight' => $input['weight'],
                    'length' => $input['length'],
                    'width' => $input['width'],
                    'height' => $input['height'],
                ],
            ],
        ], $payload);

        foreach (['from_address', 'to_address'] as $side) {
            $this->assertSame($input[$side]['zip'], $payload['shipment'][$side]['zip']);
            $this->assertSame($input[$side]['phone'], $payload['shipment'][$side]['phone']);
        }
    }

    /** Save the owner's pending quote after rating and start the 15-minute window at that point. */
    public function test_persists_the_owners_pending_quote_only_after_rating(): void
    {
        $owner = User::factory()->create();
        User::factory()->create();
        $input = $this->shipmentInput();
        $this->travelTo(Carbon::parse('2026-12-09T12:00:00Z'));
        $this->fakeCreation(function () {
            $this->assertDatabaseCount('shipments', 0);
            $this->travelTo(Carbon::parse('2026-12-09T12:00:20Z'));

            return Http::response($this->shipmentResponse(), 201);
        });

        $quote = $this->createShipmentQuote->create($owner, $input);

        Http::assertSentCount(1);
        $saved = Shipment::query()->sole();
        $this->assertTrue($saved->is($quote));
        $this->assertTrue($saved->user->is($owner));
        $this->assertSame(self::SHIPMENT_ID, $saved->easypost_shipment_id);
        $this->assertEquals($input['from_address'], $saved->from_address);
        $this->assertEquals($input['to_address'], $saved->to_address);
        $this->assertSame('02108', $saved->from_address['zip']);
        $this->assertSame('02109', $saved->to_address['zip']);
        $this->assertSame('16.125', $saved->weight);
        $this->assertSame('8.100', $saved->length);
        $this->assertSame('6.200', $saved->width);
        $this->assertSame('4.500', $saved->height);
        $this->assertSame(self::RATE_ID, $saved->easypost_rate_id);
        $this->assertSame('USPS', $saved->carrier);
        $this->assertSame('GroundAdvantage', $saved->service);
        $this->assertSame('9.99', $saved->rate_amount);
        $this->assertSame('USD', $saved->currency);
        $this->assertSame(ShipmentStatus::Pending, $saved->status);
        $this->assertSame(1, $saved->quote_revision);
        $this->assertSame('2026-12-09T12:15:20+00:00', $saved->expires_at->toIso8601String());
        $this->assertNull($saved->purchased_at);
        $this->assertDatabaseCount('shipping_labels', 0);
    }

    /** Compare purchase prices numerically, even when retail and list prices favor the other rate. */
    public function test_selects_the_lowest_usps_usd_purchase_rate_numerically(): void
    {
        $owner = User::factory()->create();
        $priorityRate = $this->rate([
            'id' => 'rate_priority',
            'service' => 'Priority',
            'rate' => '10.00',
            'retail_rate' => '11.00',
            'list_rate' => '10.50',
        ]);
        $groundAdvantageRate = $this->rate(['rate' => '9.99']);
        $body = $this->shipmentResponse(['rates' => [$priorityRate, $groundAdvantageRate]]);
        $this->fakeCreation(fn () => Http::response($body, 201));

        $quote = $this->createShipmentQuote->create($owner, $this->shipmentInput());

        Http::assertSentCount(1);
        $this->assertSavedRate($quote, $groundAdvantageRate);
    }

    /** Keep the eligible USPS USD option when a cheaper rate has the wrong carrier or currency. */
    #[TestWith(['carrier', 'UPS'])]
    #[TestWith(['currency', 'CAD'])]
    public function test_excludes_cheaper_rates_from_other_carriers_or_currencies(string $field, string $value): void
    {
        $owner = User::factory()->create();
        $eligibleRate = $this->rate();
        $this->fakeCreationWithCheaperRate($eligibleRate, [$field => $value]);

        $quote = $this->createShipmentQuote->create($owner, $this->shipmentInput());

        Http::assertSentCount(1);
        $this->assertSavedRate($quote, $eligibleRate);
    }

    /** Skip candidates with invalid identifiers, a missing service, or an unsupported amount. */
    #[TestWith(['id', null])]
    #[TestWith(['id', 'invalid'])]
    #[TestWith(['shipment_id', 'shp_other'])]
    #[TestWith(['service', null])]
    #[TestWith(['service', ' '])]
    #[TestWith(['rate', 'free'])]
    #[TestWith(['rate', '1.001'])]
    public function test_skips_unusable_rate_entries_when_a_usable_rate_exists(string $field, mixed $value): void
    {
        $owner = User::factory()->create();
        $eligibleRate = $this->rate();
        $this->fakeCreationWithCheaperRate($eligibleRate, [$field => $value]);

        $quote = $this->createShipmentQuote->create($owner, $this->shipmentInput());

        Http::assertSentCount(1);
        $this->assertSavedRate($quote, $eligibleRate);
    }

    public function test_skips_a_cheaper_rate_with_an_id_that_cannot_be_saved(): void
    {
        $owner = User::factory()->create();
        $eligibleRate = $this->rate();
        $this->fakeCreationWithCheaperRate($eligibleRate, ['id' => 'rate_'.str_repeat('a', 251)]);

        $quote = $this->createShipmentQuote->create($owner, $this->shipmentInput());

        $this->assertSavedRate($quote, $eligibleRate);
    }

    /** Return a quote-unavailable error and save no shipment when every rate is unusable. */
    #[TestWith(['absent'])]
    #[TestWith(['empty'])]
    #[TestWith(['malformed'])]
    #[TestWith(['ineligible'])]
    public function test_returns_no_usable_quote_when_rates_are_missing_or_ineligible(string $scenario): void
    {
        $owner = User::factory()->create();
        $body = match ($scenario) {
            'absent' => array_diff_key($this->shipmentResponse(), ['rates' => true]),
            'empty' => $this->shipmentResponse(['rates' => []]),
            'malformed' => $this->shipmentResponse(['rates' => 'invalid']),
            'ineligible' => $this->shipmentResponse(['rates' => [$this->rate(['carrier' => 'UPS'])]]),
        };
        $this->fakeCreation(fn () => Http::response($body, 201));

        $this->assertCreationFails(
            fn () => $this->createShipmentQuote->create($owner, $this->shipmentInput()),
            self::NO_USABLE_RATE,
        );

        Http::assertSentCount(1);
    }

    /** Fail locally before any HTTP request when the test-key setting is missing or empty. */
    #[TestWith([null])]
    #[TestWith([''])]
    public function test_refuses_to_create_a_shipment_without_a_configured_test_key(?string $key): void
    {
        $owner = User::factory()->create();
        Config::set('services.easypost.test_key', $key);
        Http::fake(fn () => $this->fail('Shipment creation attempted HTTP without a test key.'));

        $this->assertCreationFails(
            fn () => $this->createShipmentQuote->create($owner, $this->shipmentInput()),
            'An EasyPost test key must be configured.',
        );

        Http::assertNothingSent();
    }

    /** Reject the entire shipment when EasyPost reports production mode or omits the mode. */
    #[TestWith(['production'])]
    #[TestWith([null])]
    public function test_rejects_non_test_shipment_response(?string $mode): void
    {
        $owner = User::factory()->create();
        $body = $this->shipmentResponse(['mode' => $mode]);
        if ($mode === null) {
            unset($body['mode']);
        }
        $this->fakeCreation(fn () => Http::response($body, 201));

        $this->assertCreationFails(
            fn () => $this->createShipmentQuote->create($owner, $this->shipmentInput()),
            'EasyPost did not return a test-mode shipment.',
        );

        Http::assertSentCount(1);
    }

    /** Select the test rate even when the same shipment includes a cheaper production rate. */
    public function test_excludes_non_test_rate_when_a_test_rate_exists(): void
    {
        $owner = User::factory()->create();
        $testRate = $this->rate();
        $this->fakeCreationWithCheaperRate($testRate, ['mode' => 'production']);

        $quote = $this->createShipmentQuote->create($owner, $this->shipmentInput());

        Http::assertSentCount(1);
        $this->assertSavedRate($quote, $testRate);
    }

    /** Treat a shipment with only a production rate as having no usable quote. */
    public function test_returns_no_usable_quote_when_the_only_rate_is_not_in_test_mode(): void
    {
        $owner = User::factory()->create();
        $this->fakeCreation(fn () => Http::response($this->shipmentResponse([
            'rates' => [$this->rate(['mode' => 'production'])],
        ]), 201));

        $this->assertCreationFails(
            fn () => $this->createShipmentQuote->create($owner, $this->shipmentInput()),
            self::NO_USABLE_RATE,
        );

        Http::assertSentCount(1);
    }

    /** Return a sanitized error with no saved shipment after an HTTP error or missing shipment ID. */
    #[TestWith([422])]
    #[TestWith([503])]
    #[TestWith([201])]
    #[TestWith([201, true])]
    public function test_handles_easypost_shipment_creation_failures_without_persisting(int $status, bool $oversizedId = false): void
    {
        $owner = User::factory()->create();
        $body = match ($status) {
            422 => ['code' => 'ADDRESS.VERIFY.FAILURE', 'message' => 'Upstream address error', 'errors' => []],
            503 => ['code' => 'SERVICE_UNAVAILABLE', 'message' => 'Upstream service error', 'errors' => []],
            201 => $oversizedId
                ? $this->shipmentResponse(['id' => 'shp_'.str_repeat('a', 252)])
                : array_diff_key($this->shipmentResponse(), ['id' => true]),
        };
        $this->fakeCreation(fn () => Http::response($body, $status));

        $this->assertCreationFails(
            fn () => $this->createShipmentQuote->create($owner, $this->shipmentInput()),
            self::CREATION_FAILED,
        );

        Http::assertSentCount(1);
    }

    /** Make a single attempt and save no shipment when the provider connection fails. */
    public function test_handles_easypost_connection_failure_without_persisting(): void
    {
        $owner = User::factory()->create();
        $attempts = 0;
        $connectionFailure = Http::failedConnection('Simulated EasyPost connection failure');
        $this->fakeCreation(function (Request $request) use (&$attempts, $connectionFailure) {
            $attempts++;

            return $connectionFailure($request);
        });

        $this->assertCreationFails(
            fn () => $this->createShipmentQuote->create($owner, $this->shipmentInput()),
            self::CREATION_FAILED,
        );

        $this->assertSame(1, $attempts);
    }

    private function assertCreationFails(Closure $createQuote, string $expectedMessage): void
    {
        try {
            $createQuote();
        } catch (ShipmentCreationException $exception) {
            $this->assertSame($expectedMessage, $exception->getMessage());
            $this->assertDatabaseCount('shipments', 0);

            return;
        }

        $this->fail('Expected shipment creation to fail.');
    }

    private function fakeCreationWithCheaperRate(array $eligibleRate, array $overrides): void
    {
        $cheaperRate = $this->rate(array_replace([
            'id' => 'rate_cheaper',
            'rate' => '1.00',
        ], $overrides));
        // A null override in a test dataset means EasyPost omitted that field.
        $cheaperRate = array_filter($cheaperRate, fn (mixed $value) => $value !== null);
        $body = $this->shipmentResponse(['rates' => [$cheaperRate, $eligibleRate]]);
        $this->fakeCreation(fn () => Http::response($body, 201));
    }

    private function assertSavedRate(Shipment $quote, array $expectedRate): void
    {
        $saved = Shipment::query()->findOrFail($quote->getKey());
        $this->assertSame($expectedRate['id'], $saved->easypost_rate_id);
        $this->assertSame($expectedRate['carrier'], $saved->carrier);
        $this->assertSame($expectedRate['service'], $saved->service);
        $this->assertSame($expectedRate['rate'], $saved->rate_amount);
        $this->assertSame($expectedRate['currency'], $saved->currency);
    }

    private function fakeCreation(Closure $respond): void
    {
        Http::fake(function (Request $request) use ($respond) {
            if ($request->method() === 'POST' && $request->url() === self::CREATE_URL) {
                return $respond($request);
            }

            return null;
        });
    }

    private function shipmentInput(): array
    {
        $origin = [
            'name' => 'Example Sender',
            'street1' => '100 Example Way',
            'street2' => 'Unit 1',
            'city' => 'Boston',
            'state' => 'MA',
            'zip' => '02108',
            'country' => 'US',
            'phone' => '6175550100',
        ];

        return [
            'from_address' => $origin,
            'to_address' => array_replace($origin, [
                'name' => 'Example Recipient',
                'street1' => '200 Example Way',
                'street2' => 'Unit 2',
                'zip' => '02109',
                'phone' => '6175550101',
            ]),
            'weight' => '16.125',
            'length' => '8.1',
            'width' => '6.2',
            'height' => '4.5',
        ];
    }

    private function shipmentResponse(array $overrides = []): array
    {
        return array_replace([
            'id' => self::SHIPMENT_ID,
            'object' => 'Shipment',
            'mode' => 'test',
            'rates' => [$this->rate()],
            'selected_rate' => null,
            'postage_label' => null,
        ], $overrides);
    }

    private function rate(array $overrides = []): array
    {
        return array_replace([
            'id' => self::RATE_ID,
            'shipment_id' => self::SHIPMENT_ID,
            'object' => 'Rate',
            'mode' => 'test',
            'carrier' => 'USPS',
            'service' => 'GroundAdvantage',
            'rate' => '9.99',
            'currency' => 'USD',
            'list_rate' => '12.00',
            'list_currency' => 'USD',
            'retail_rate' => '14.00',
            'retail_currency' => 'USD',
        ], $overrides);
    }
}
