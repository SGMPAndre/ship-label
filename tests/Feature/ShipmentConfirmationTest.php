<?php

namespace Tests\Feature;

use App\Enums\ShipmentStatus;
use App\Exceptions\ShipmentConfirmationException;
use App\Models\Shipment;
use App\Models\User;
use App\Shipping\ConfirmShipment;
use App\Shipping\EasyPostClient;
use Closure;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;
use Throwable;

class ShipmentConfirmationTest extends TestCase
{
    // Fixtures must be committed so the observer and both confirmation workers can read them.
    use DatabaseTruncation;

    private const SHIPMENTS_URL = 'https://api.easypost.com/v2/shipments';

    private const LABEL_URL = 'https://easypost-files.s3.us-west-2.amazonaws.com/files/postage_label/example/label.png';

    private const TEST_KEY = 'fake-easypost-test-key';

    protected function setUp(): void
    {
        parent::setUp();

        // Later suites use rollback-based isolation and must start without our committed rows.
        $this->beforeApplicationDestroyed(fn () => $this->truncateTablesForAllConnections());

        Http::preventStrayRequests();
        Config::set('services.easypost.test_key', self::TEST_KEY);
        $this->travelTo(Carbon::parse('2026-12-09T12:00:00Z'));
    }

    /** Buy the saved rate for the owner and record the purchase time after EasyPost responds. */
    public function test_owner_confirms_current_quote_using_persisted_easypost_ids(): void
    {
        $owner = User::factory()->create();
        $shipment = $this->pendingShipment($owner, ['expires_at' => now()->addSecond()]);
        $this->fakePurchase(
            $shipment,
            beforeBuyResponse: fn () => $this->travel(5)->seconds(),
        );

        $confirmation = new ConfirmShipment(new EasyPostClient);
        $confirmation->confirm($owner, $shipment->id, $shipment->easypost_rate_id, $shipment->quote_revision);

        Http::assertSentCount(2);
        [[$verification], [$buy]] = Http::recorded()->all();
        $shipmentUrl = self::SHIPMENTS_URL.'/'.$shipment->easypost_shipment_id;
        $this->assertSame('GET', $verification->method());
        $this->assertSame($shipmentUrl, $verification->url());
        $this->assertSame('POST', $buy->method());
        $this->assertSame($shipmentUrl.'/buy', $buy->url());
        $this->assertSame(['rate' => ['id' => $shipment->easypost_rate_id]], $buy->data());
        $authorization = 'Basic '.base64_encode(self::TEST_KEY.':');
        $this->assertTrue($verification->hasHeader('Authorization', $authorization));
        $this->assertTrue($buy->hasHeader('Authorization', $authorization));

        $saved = $shipment->fresh();
        $this->assertSame(ShipmentStatus::Purchased, $saved->status);
        $this->assertSame('2026-12-09T12:00:05+00:00', $saved->purchased_at->toIso8601String());
        foreach (['user_id', 'easypost_shipment_id', 'easypost_rate_id', 'carrier', 'service', 'rate_amount', 'currency', 'quote_revision', 'expires_at'] as $field) {
            $this->assertSame($shipment->getRawOriginal($field), $saved->getRawOriginal($field), $field);
        }
        $this->assertDatabaseCount('shipping_labels', 0);
    }

    /** Reject another user before HTTP even when they submit the correct rate and revision. */
    public function test_non_owner_cannot_confirm_a_saved_quote(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $shipment = $this->pendingShipment($owner);
        $this->forbidHttp();

        $confirmation = new ConfirmShipment(new EasyPostClient);
        $this->assertConfirmationRejected(fn () => $confirmation->confirm(
            $otherUser, $shipment->id, $shipment->easypost_rate_id, $shipment->quote_revision,
        ));

        Http::assertNothingSent();
        $this->assertShipmentUnchanged($shipment);
    }

    /** At or past the deadline, reject without contacting EasyPost or changing the pending row. */
    #[TestWith([0])]
    #[TestWith([-1])]
    public function test_rejects_confirmation_at_or_after_expiry(int $secondsUntilExpiry): void
    {
        $owner = User::factory()->create();
        $shipment = $this->pendingShipment($owner, ['expires_at' => now()->addSeconds($secondsUntilExpiry)]);
        $this->forbidHttp();

        $confirmation = new ConfirmShipment(new EasyPostClient);
        $this->assertConfirmationRejected(fn () => $confirmation->confirm(
            $owner, $shipment->id, $shipment->easypost_rate_id, $shipment->quote_revision,
        ));

        Http::assertNothingSent();
        $this->assertShipmentUnchanged($shipment);
    }

    /** Require the latest revision even when both revisions use the same EasyPost rate ID. */
    public function test_rejects_old_revision_even_when_the_rate_id_still_matches(): void
    {
        $owner = User::factory()->create();
        $shipment = $this->pendingShipment($owner, ['quote_revision' => 2]);
        $this->forbidHttp();

        $confirmation = new ConfirmShipment(new EasyPostClient);
        $this->assertConfirmationRejected(fn () => $confirmation->confirm(
            $owner, $shipment->id, $shipment->easypost_rate_id, 1,
        ));

        Http::assertNothingSent();
        $this->assertShipmentUnchanged($shipment);
    }

    /** Reject a substituted rate ID before contacting EasyPost, even with the current revision. */
    public function test_rejects_a_reviewed_rate_id_different_from_the_saved_rate(): void
    {
        $owner = User::factory()->create();
        $shipment = $this->pendingShipment($owner);
        $this->forbidHttp();

        $confirmation = new ConfirmShipment(new EasyPostClient);
        $this->assertConfirmationRejected(fn () => $confirmation->confirm(
            $owner, $shipment->id, 'rate_different', $shipment->quote_revision,
        ));

        Http::assertNothingSent();
        $this->assertShipmentUnchanged($shipment);
    }

    /** Reject claimed, finalized, and uncertain shipments, including pending rows with a purchase timestamp. */
    #[TestWith([ShipmentStatus::Purchasing])]
    #[TestWith([ShipmentStatus::Purchased, true])]
    #[TestWith([ShipmentStatus::Failed])]
    #[TestWith([ShipmentStatus::Unknown])]
    #[TestWith([ShipmentStatus::Pending, true])]
    public function test_rejects_non_confirmable_shipment_states(ShipmentStatus $status, bool $hasPurchaseTime = false): void
    {
        $owner = User::factory()->create();
        $shipment = $this->pendingShipment($owner, [
            'status' => $status,
            'purchased_at' => $hasPurchaseTime ? now()->subSecond() : null,
        ]);
        $this->forbidHttp();

        $confirmation = new ConfirmShipment(new EasyPostClient);
        $this->assertConfirmationRejected(fn () => $confirmation->confirm(
            $owner, $shipment->id, $shipment->easypost_rate_id, $shipment->quote_revision,
        ));

        Http::assertNothingSent();
        $this->assertShipmentUnchanged($shipment);
    }

    /** Reject invalid saved provider IDs, carrier, currency, or price before making any request. */
    #[TestWith(['easypost_shipment_id', 'invalid'])]
    #[TestWith(['easypost_rate_id', 'invalid'])]
    #[TestWith(['carrier', 'UPS'])]
    #[TestWith(['currency', 'CAD'])]
    #[TestWith(['rate_amount', '-0.01'])]
    public function test_rejects_unusable_persisted_quote_before_buying(string $field, string $value): void
    {
        $owner = User::factory()->create();
        $shipment = $this->pendingShipment($owner, [$field => $value]);
        $this->forbidHttp();

        $confirmation = new ConfirmShipment(new EasyPostClient);
        $this->assertConfirmationRejected(fn () => $confirmation->confirm(
            $owner, $shipment->id, $shipment->easypost_rate_id, $shipment->quote_revision,
        ));

        Http::assertNothingSent();
        $this->assertShipmentUnchanged($shipment);
    }

    /** Leave the shipment pending and make zero requests when the test credential is missing or blank. */
    #[TestWith([null])]
    #[TestWith([' '])]
    public function test_rejects_confirmation_without_a_configured_test_credential(?string $key): void
    {
        $owner = User::factory()->create();
        $shipment = $this->pendingShipment($owner);
        Config::set('services.easypost.test_key', $key);
        $this->forbidHttp();

        $confirmation = new ConfirmShipment(new EasyPostClient);
        $this->assertConfirmationRejected(fn () => $confirmation->confirm(
            $owner, $shipment->id, $shipment->easypost_rate_id, $shipment->quote_revision,
        ));

        Http::assertNothingSent();
        $this->assertShipmentUnchanged($shipment);
    }

    /** Stop after verification when EasyPost cannot confirm the saved shipment is in test mode. */
    #[TestWith([['mode' => 'production']])]
    #[TestWith([[]])]
    #[TestWith([['id' => 'shp_different', 'mode' => 'test']])]
    public function test_never_buys_when_easypost_cannot_verify_test_mode(array $verificationFields): void
    {
        $owner = User::factory()->create();
        $shipment = $this->pendingShipment($owner);
        $shipmentUrl = self::SHIPMENTS_URL.'/'.$shipment->easypost_shipment_id;
        Http::fake(function (Request $request) use ($shipmentUrl, $shipment, $verificationFields) {
            $this->assertSame('GET', $request->method());
            $this->assertSame($shipmentUrl, $request->url());

            return Http::response(['id' => $shipment->easypost_shipment_id, ...$verificationFields]);
        });

        $confirmation = new ConfirmShipment(new EasyPostClient);
        $this->assertConfirmationRejected(fn () => $confirmation->confirm(
            $owner, $shipment->id, $shipment->easypost_rate_id, $shipment->quote_revision,
        ));

        Http::assertSentCount(1);
        $saved = $shipment->fresh();
        $this->assertSame(ShipmentStatus::Pending, $saved->status);
        $this->assertNull($saved->purchased_at);
        $this->assertSame($shipment->quote_revision, $saved->quote_revision);
    }

    /** Replay a completed confirmation and check that its purchase timestamp and buy count stay unchanged. */
    public function test_second_sequential_confirmation_does_not_buy_again(): void
    {
        $owner = User::factory()->create();
        $shipment = $this->pendingShipment($owner);
        $this->fakePurchase($shipment);
        $confirmation = new ConfirmShipment(new EasyPostClient);

        $confirmation->confirm($owner, $shipment->id, $shipment->easypost_rate_id, $shipment->quote_revision);
        $purchased = $shipment->fresh();
        $this->assertSame(ShipmentStatus::Purchased, $purchased->status);
        $this->travel(1)->second();
        $this->assertConfirmationRejected(fn () => $confirmation->confirm(
            $owner, $shipment->id, $shipment->easypost_rate_id, $shipment->quote_revision,
        ));

        Http::assertSentCount(2);
        $this->assertCount(1, Http::recorded(fn (Request $request) => $request->method() === 'POST'));
        $this->assertShipmentUnchanged($purchased);
    }

    /** Read the purchasing state on a separate MySQL connection before EasyPost verification returns. */
    public function test_purchasing_claim_is_committed_before_easypost_is_called(): void
    {
        $owner = User::factory()->create();
        $shipment = $this->pendingShipment($owner);
        $observer = DB::build(Config::get('database.connections.mysql'));
        $this->fakePurchase($shipment, beforeVerificationResponse: function () use ($observer, $shipment) {
            $row = $observer->table('shipments')->where('id', $shipment->id)->first();
            $this->assertNotNull($row);
            $this->assertSame(ShipmentStatus::Purchasing->value, $row->status);
            $this->assertNull($row->purchased_at);
        });

        try {
            $confirmation = new ConfirmShipment(new EasyPostClient);
            $confirmation->confirm($owner, $shipment->id, $shipment->easypost_rate_id, $shipment->quote_revision);
        } finally {
            $observer->disconnect();
        }

        Http::assertSentCount(2);
        $this->assertSame(ShipmentStatus::Purchased, $shipment->fresh()->status);
    }

    /** Make two MySQL sessions contend for the same quote and verify that only one reaches the buy request. */
    #[RequiresPhpExtension('pcntl')]
    public function test_only_one_of_two_concurrent_confirmations_can_buy(): void
    {
        $owner = User::factory()->create();
        $shipment = $this->pendingShipment($owner);
        $confirmation = new ConfirmShipment(new EasyPostClient);
        $workers = [];

        // PDO connections must be opened independently after forking.
        DB::disconnect();
        try {
            $workers[] = $this->startWorker($confirmation, $owner, $shipment, []);
            $workers[] = $this->startWorker($confirmation, $owner, $shipment, [$workers[0]['socket']]);
            $sockets = array_column($workers, 'socket');
            $sessions = [];
            foreach ($sockets as $socket) {
                $sessions[] = $this->readWorkerMessage($socket)['connection_id'];
            }
            $this->assertNotSame($sessions[0], $sessions[1]);

            // Hold the row until both MySQL sessions are executing their claim statements.
            DB::transaction(function () use ($shipment, $sessions, $sockets) {
                DB::table('shipments')->where('id', $shipment->id)->lockForUpdate()->first();
                foreach ($sockets as $socket) {
                    fwrite($socket, "start\n");
                }
                $this->waitForBothClaimStatements($sessions);
            });

            $messages = array_map($this->readWorkerMessage(...), $sockets);
            $winnerIndex = array_search(['event' => 'buy'], $messages, true);
            $this->assertNotFalse($winnerIndex, 'Expected one worker to reach the buy request.');
            $this->assertSame(
                ['event' => 'result', 'outcome' => 'rejected', 'http_calls' => 0],
                $messages[1 - $winnerIndex],
            );

            // Let the winner finish only after the other worker has reported its rejection.
            $winner = $sockets[$winnerIndex];
            fwrite($winner, "finish\n");
            $this->assertSame(
                ['event' => 'result', 'outcome' => 'purchased', 'http_calls' => 2],
                $this->readWorkerMessage($winner),
            );
            $this->assertSame(ShipmentStatus::Purchased, $shipment->fresh()->status);
        } finally {
            foreach ($workers as $worker) {
                fclose($worker['socket']);
            }
            foreach ($workers as $worker) {
                pcntl_waitpid($worker['pid'], $status);
            }
        }
    }

    /** Let the owner confirm the saved quote through the production route. */
    public function test_owner_can_confirm_a_current_quote_through_the_route(): void
    {
        $owner = User::factory()->create();
        $shipment = $this->pendingShipment($owner);
        Storage::fake('local');
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVR4nGP4//8/AAX+Av4N70a4AAAAAElFTkSuQmCC');
        $this->fakePurchase($shipment, labelPng: $png);

        $this->actingAs($owner)->postJson("/shipments/{$shipment->id}/confirm", [
            'rate_id' => $shipment->easypost_rate_id,
            'quote_revision' => $shipment->quote_revision,
        ])->assertNoContent();

        Http::assertSentCount(3);
        $this->assertSame(ShipmentStatus::Purchased, $shipment->fresh()->status);
    }

    /** Report a conflict for a stale revision and leave the shipment unchanged. */
    public function test_confirmation_route_reports_a_conflict_for_a_stale_quote(): void
    {
        $owner = User::factory()->create();
        $shipment = $this->pendingShipment($owner, ['quote_revision' => 2]);
        $this->forbidHttp();

        $this->actingAs($owner)->postJson("/shipments/{$shipment->id}/confirm", [
            'rate_id' => $shipment->easypost_rate_id,
            'quote_revision' => 1,
        ])->assertConflict();

        Http::assertNothingSent();
        $this->assertShipmentUnchanged($shipment);
    }

    /** Record a definitive rejection and block a replay of the same quote. */
    #[TestWith([422, 'SHIPMENT.MISSING_RATE', 'rate_rejected'])]
    #[TestWith([400, 'SHIPMENT.RATE.CARRIER_ACCOUNT_INVALID', 'rate_rejected'])]
    #[TestWith([422, 'SHIPMENT.MISSING_INFORMATION', 'purchase_rejected'])]
    public function test_definitive_buy_rejection_marks_the_shipment_failed(
        int $status,
        string $providerCode,
        string $expectedCode,
    ): void {
        $owner = User::factory()->create();
        $shipment = $this->pendingShipment($owner);
        $this->fakePurchase($shipment, buyResponse: fn () => Http::response([
            'code' => $providerCode,
            'message' => 'Internal provider detail',
        ], $status));
        $url = "/shipments/{$shipment->id}/confirm";
        $quote = ['rate_id' => $shipment->easypost_rate_id, 'quote_revision' => $shipment->quote_revision];

        $response = $this->actingAs($owner)->postJson($url, $quote);

        $response->assertConflict()->assertJsonPath('code', $expectedCode)->assertDontSee('Internal provider detail');
        if ($expectedCode === 'rate_rejected') {
            $this->assertStringContainsString('new shipment quotation', $response->json('message'));
        }
        $failed = $shipment->fresh();
        $this->assertSame(ShipmentStatus::Failed, $failed->status);
        $this->assertNull($failed->purchased_at);
        $this->assertSame($shipment->quote_revision, $failed->quote_revision);
        $this->assertSame($shipment->getRawOriginal('expires_at'), $failed->getRawOriginal('expires_at'));
        $this->assertDatabaseCount('shipping_labels', 0);

        $this->postJson($url, $quote)->assertConflict();

        Http::assertSentCount(2);
        $this->assertShipmentUnchanged($failed);
    }

    /** Treat a timeout or inconclusive provider response as unknown and never buy again. */
    #[TestWith([null, null])]
    #[TestWith([408, 'SHIPMENT.MISSING_RATE'])]
    #[TestWith([503, 'SHIPMENT.MISSING_RATE'])]
    #[TestWith([422, 'SHIPMENT.POSTAGE.TIMED_OUT'])]
    #[TestWith([409, 'SHIPMENT.PURCHASE.IN_PROGRESS'])]
    #[TestWith([409, 'SHIPMENT.POSTAGE.EXISTS'])]
    #[TestWith([422, 'UNRECOGNIZED_ERROR'])]
    #[TestWith([200, null])]
    public function test_ambiguous_buy_marks_the_shipment_unknown_without_retrying(?int $status, ?string $providerCode): void
    {
        $owner = User::factory()->create();
        $shipment = $this->pendingShipment($owner);
        $attempts = 0;
        $this->fakePurchase($shipment, buyResponse: function (Request $request) use ($status, $providerCode, &$attempts) {
            $attempts++;

            return $status === null
                ? Http::failedConnection('Internal provider detail')($request)
                : Http::response(['code' => $providerCode, 'message' => 'Internal provider detail'], $status);
        });
        $url = "/shipments/{$shipment->id}/confirm";
        $quote = ['rate_id' => $shipment->easypost_rate_id, 'quote_revision' => $shipment->quote_revision];

        $this->actingAs($owner)->postJson($url, $quote)
            ->assertConflict()->assertJsonPath('code', 'purchase_unknown')->assertDontSee('Internal provider detail');
        $unknown = $shipment->fresh();
        $this->assertSame(ShipmentStatus::Unknown, $unknown->status);
        $this->assertNull($unknown->purchased_at);
        $this->assertDatabaseCount('shipping_labels', 0);

        $this->postJson($url, $quote)->assertConflict();

        $this->assertSame(1, $attempts);
        $this->assertCount(1, Http::recorded(fn (Request $request) => $request->method() === 'GET'));
        $this->assertShipmentUnchanged($unknown);
    }

    /** Exercise the production route and verify guest and non-owner denials make zero HTTP requests. */
    #[TestWith([false])]
    #[TestWith([true])]
    public function test_confirmation_route_denies_guests_and_non_owners(bool $authenticated): void
    {
        $owner = User::factory()->create();
        $shipment = $this->pendingShipment($owner);
        $this->forbidHttp();

        if ($authenticated) {
            $this->actingAs(User::factory()->create());
        }
        $response = $this->postJson("/shipments/{$shipment->id}/confirm", [
            'rate_id' => $shipment->easypost_rate_id,
            'quote_revision' => $shipment->quote_revision,
        ]);

        $response->assertStatus($authenticated ? 403 : 401);
        Http::assertNothingSent();
        $this->assertShipmentUnchanged($shipment);
    }

    /** Reject client-supplied ownership, price, and provider IDs before either saved shipment can change. */
    #[TestWith(['user_id'])]
    #[TestWith(['rate_amount'])]
    #[TestWith(['easypost_rate_id'])]
    #[TestWith(['easypost_shipment_id'])]
    public function test_confirmation_route_rejects_forged_purchase_fields(string $field): void
    {
        $owner = User::factory()->create();
        $otherOwner = User::factory()->create();
        $shipment = $this->pendingShipment($owner);
        $otherShipment = $this->pendingShipment($otherOwner);
        $forgedValues = [
            'user_id' => $otherOwner->id,
            'rate_amount' => '0.01',
            'easypost_rate_id' => $otherShipment->easypost_rate_id,
            'easypost_shipment_id' => $otherShipment->easypost_shipment_id,
        ];
        $this->forbidHttp();

        $this->actingAs($owner)->postJson("/shipments/{$shipment->id}/confirm", [
            'rate_id' => $shipment->easypost_rate_id,
            'quote_revision' => $shipment->quote_revision,
            $field => $forgedValues[$field],
        ])->assertUnprocessable()->assertJsonValidationErrors($field);

        Http::assertNothingSent();
        $this->assertShipmentUnchanged($shipment);
        $this->assertShipmentUnchanged($otherShipment);
    }

    public function test_json_boolean_revision_is_rejected_before_any_provider_request(): void
    {
        $owner = User::factory()->create();
        $shipment = $this->pendingShipment($owner);
        $this->forbidHttp();

        $this->actingAs($owner)->postJson("/shipments/{$shipment->id}/confirm", [
            'rate_id' => $shipment->easypost_rate_id,
            'quote_revision' => true,
        ])->assertUnprocessable()->assertJsonValidationErrors('quote_revision');

        Http::assertNothingSent();
        $this->assertShipmentUnchanged($shipment);
    }

    private function pendingShipment(User $owner, array $attributes = []): Shipment
    {
        return Shipment::factory()->for($owner)->create($attributes)->refresh();
    }

    private function forbidHttp(): void
    {
        Http::fake(fn () => $this->fail('Rejected confirmation attempted an HTTP request.'));
    }

    private function assertConfirmationRejected(Closure $confirm): void
    {
        try {
            $confirm();
        } catch (ShipmentConfirmationException) {
            return;
        }

        $this->fail('Expected shipment confirmation to be rejected.');
    }

    private function assertShipmentUnchanged(Shipment $original): void
    {
        $this->assertSame($original->getRawOriginal(), $original->fresh()->getRawOriginal());
    }

    private function fakePurchase(
        Shipment $shipment,
        ?Closure $beforeVerificationResponse = null,
        ?Closure $beforeBuyResponse = null,
        ?string $labelPng = null,
        ?Closure $buyResponse = null,
    ): void {
        $shipmentUrl = self::SHIPMENTS_URL.'/'.$shipment->easypost_shipment_id;
        Http::fake(function (Request $request) use ($shipment, $shipmentUrl, $beforeVerificationResponse, $beforeBuyResponse, $labelPng, $buyResponse) {
            if ($request->method() === 'GET' && $request->url() === $shipmentUrl) {
                $beforeVerificationResponse?->__invoke();

                return Http::response(['id' => $shipment->easypost_shipment_id, 'mode' => 'test']);
            }

            if ($request->method() === 'POST' && $request->url() === $shipmentUrl.'/buy') {
                $beforeBuyResponse?->__invoke();
                if ($buyResponse !== null) {
                    return $buyResponse($request);
                }

                return Http::response([
                    'id' => $shipment->easypost_shipment_id,
                    'mode' => 'test',
                    'selected_rate' => [
                        'id' => $shipment->easypost_rate_id,
                        'shipment_id' => $shipment->easypost_shipment_id,
                        'mode' => 'test',
                        'carrier' => $shipment->carrier,
                        'service' => $shipment->service,
                        'rate' => $shipment->rate_amount,
                        'currency' => $shipment->currency,
                    ],
                    'tracking_code' => 'EZ1000000001',
                    'postage_label' => ['id' => 'pl_example', 'label_url' => self::LABEL_URL],
                ]);
            }

            if ($labelPng !== null && $request->method() === 'GET' && $request->url() === self::LABEL_URL) {
                return Http::response($labelPng, 200, ['Content-Type' => 'image/png']);
            }

            return null;
        });
    }

    private function startWorker(ConfirmShipment $confirmation, User $owner, Shipment $shipment, array $inheritedSockets): array
    {
        $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        $this->assertNotFalse($pair);
        [$parentSocket, $workerSocket] = $pair;
        stream_set_timeout($parentSocket, 8);
        stream_set_timeout($workerSocket, 8);

        $pid = pcntl_fork();
        if ($pid === -1) {
            fclose($parentSocket);
            fclose($workerSocket);
            $this->fail('Could not start a confirmation worker.');
        }
        if ($pid === 0) {
            fclose($parentSocket);
            foreach ($inheritedSockets as $socket) {
                fclose($socket);
            }
            $this->runWorker($workerSocket, $confirmation, $owner, $shipment);
        }

        fclose($workerSocket);

        return ['pid' => $pid, 'socket' => $parentSocket];
    }

    /** @param resource $socket */
    private function runWorker($socket, ConfirmShipment $confirmation, User $owner, Shipment $shipment): never
    {
        try {
            DB::statement('SET SESSION innodb_lock_wait_timeout = 6');
            $connectionId = (int) DB::selectOne('SELECT CONNECTION_ID() AS id')->id;
            fwrite($socket, json_encode(['connection_id' => $connectionId], JSON_THROW_ON_ERROR)."\n");
            $this->assertSame("start\n", fgets($socket));

            Http::preventStrayRequests();
            $this->fakePurchase($shipment, beforeBuyResponse: function () use ($socket) {
                fwrite($socket, "{\"event\":\"buy\"}\n");
                $this->assertSame("finish\n", fgets($socket));
            });
            try {
                $confirmation->confirm($owner, $shipment->id, $shipment->easypost_rate_id, $shipment->quote_revision);
                $outcome = 'purchased';
            } catch (ShipmentConfirmationException) {
                $outcome = 'rejected';
            }

            fwrite($socket, json_encode([
                'event' => 'result',
                'outcome' => $outcome,
                'http_calls' => Http::recorded()->count(),
            ], JSON_THROW_ON_ERROR)."\n");
        } catch (Throwable $exception) {
            // Report the error type without copying database or provider data into the test output.
            if (! feof($socket)) {
                fwrite($socket, json_encode(['event' => 'error', 'type' => $exception::class], JSON_THROW_ON_ERROR)."\n");
            }
            exit(1);
        } finally {
            fclose($socket);
        }

        exit(0);
    }

    private function waitForBothClaimStatements(array $connectionIds): void
    {
        $deadline = hrtime(true) + 4_000_000_000;
        do {
            $claimStatements = 0;
            foreach (DB::select('SHOW FULL PROCESSLIST') as $process) {
                $sql = strtolower($process->Info ?? '');
                if (in_array((int) $process->Id, $connectionIds, true)
                    && str_contains($sql, 'shipments')
                    && preg_match('/^update\b|\bfor update\b/', $sql) === 1) {
                    $claimStatements++;
                }
            }
            if ($claimStatements === count($connectionIds)) {
                return;
            }

            usleep(10_000);
        } while (hrtime(true) < $deadline);

        $this->fail('Both workers must reach their claim statements while the shipment row is locked.');
    }

    /** @param resource $socket */
    private function readWorkerMessage($socket): array
    {
        $message = fgets($socket);
        $this->assertNotFalse($message, 'A confirmation worker closed its connection or timed out.');

        return json_decode($message, true, flags: JSON_THROW_ON_ERROR);
    }
}
