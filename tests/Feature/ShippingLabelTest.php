<?php

namespace Tests\Feature;

use App\Enums\ShipmentStatus;
use App\Models\Shipment;
use App\Models\ShippingLabel;
use App\Models\User;
use Closure;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ShippingLabelTest extends TestCase
{
    // Confirmation commits its claim before making HTTP requests.
    use DatabaseTruncation;

    private const SHIPMENTS_URL = 'https://api.easypost.com/v2/shipments';

    private const LABEL_URL = 'https://easypost-files.s3.us-west-2.amazonaws.com/files/postage_label/example/provider-file.png';

    private const LABEL_ID = 'pl_example';

    private const TRACKING_CODE = 'EZ1000000001';

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('inertia.pages.paths', [resource_path('js/Pages')]);
        $this->beforeApplicationDestroyed(fn () => $this->truncateTablesForAllConnections());
        $this->travelTo(Carbon::parse('2026-12-09T12:00:00Z'));
        Config::set('services.easypost.test_key', 'fake-easypost-test-key');
        Http::preventStrayRequests();
        Storage::fake('local');
        Storage::fake('public');
    }

    public function test_inertia_purchase_opens_the_label_details_and_history(): void
    {
        $this->withoutVite();
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $this->storeLabelFixture($other);
        $shipment = Shipment::factory()->for($owner)->create();
        $this->fakePurchase($shipment);

        $this->get('/labels')->assertRedirect('/login');
        $this->actingAs($owner)->get('/labels')->assertInertia(fn (Assert $page) => $page
            ->component('Labels/Index')->has('labels', 0));

        $purchase = $this->post("/shipments/{$shipment->id}/confirm", $this->reviewedQuote($shipment), [
            'X-Inertia' => 'true',
        ]);
        $label = $shipment->shippingLabel()->sole();
        $details = "/labels/{$label->id}/details";

        $purchase->assertRedirect($details);
        $this->get($details)->assertInertia(fn (Assert $page) => $page
            ->component('Labels/Details')
            ->where('label.tracking_code', self::TRACKING_CODE)
            ->where('label.file_url', "/labels/{$label->id}")
            ->where('label.download_url', "/labels/{$label->id}/download")
            ->missing('label.file_path')
            ->missing('label.label_url'));
        $this->get('/labels')->assertInertia(fn (Assert $page) => $page
            ->component('Labels/Index')->has('labels', 1)->where('labels.0.details_url', $details));
        $this->actingAs($other)->get($details)->assertForbidden();
        Http::assertSentCount(3);
    }

    #[TestWith(['expired', 'expired', 'cannot be confirmed'])]
    #[TestWith(['rejected', 'failed', 'rejected the saved rate'])]
    #[TestWith(['unknown', 'unknown', 'outcome is unknown'])]
    #[TestWith(['label_unavailable', 'purchased', 'label is unavailable'])]
    public function test_inertia_confirmation_returns_to_review_with_a_safe_failure(
        string $scenario,
        string $status,
        string $message,
    ): void {
        $this->withoutVite();
        $owner = User::factory()->create();
        $shipment = Shipment::factory()->for($owner)->create();
        $purchase = $this->purchaseResponse($shipment);
        if ($scenario === 'expired') {
            $shipment->update(['expires_at' => now()]);
        } elseif ($scenario === 'label_unavailable') {
            unset($purchase['postage_label']);
        }

        if (in_array($scenario, ['rejected', 'unknown'], true)) {
            $url = self::SHIPMENTS_URL.'/'.$shipment->easypost_shipment_id;
            Http::fake([
                $url => Http::response(['id' => $shipment->easypost_shipment_id, 'mode' => 'test']),
                $url.'/buy' => $scenario === 'rejected'
                    ? Http::response(['code' => 'SHIPMENT.MISSING_RATE'], 422)
                    : Http::response([], 500),
            ]);
        } else {
            $this->fakePurchase($shipment, $purchase);
        }

        $review = "/shipments/{$shipment->id}/review";
        $result = $this->actingAs($owner)->post("/shipments/{$shipment->id}/confirm", $this->reviewedQuote($shipment), [
            'X-Inertia' => 'true',
        ]);
        $result->assertRedirect($review)->assertSessionHasErrors('confirmation');
        $this->withCookie(config('session.cookie'), session()->getId())
            ->get($review)->assertInertia(fn (Assert $page) => $page
            ->component('Shipments/Review')->where('status', $status)
            ->where('errors.confirmation', fn (string $error) => str_contains($error, $message)));
        $this->assertDatabaseEmpty('shipping_labels');
        Http::assertSentCount($scenario === 'expired' ? 0 : 2);
    }

    /** Download a confirmed label on the backend before saving its private file and MySQL row. */
    public function test_confirmation_downloads_and_saves_the_purchased_label(): void
    {
        $owner = User::factory()->create();
        $shipment = Shipment::factory()->for($owner)->create();
        $this->fakePurchase($shipment, download: function (Request $request) use ($shipment) {
            $this->assertFalse($request->hasHeader('Authorization'));
            $this->assertSame(ShipmentStatus::Purchased, $shipment->fresh()->status);
            $this->assertDatabaseCount('shipping_labels', 0);

            return Http::response($this->png(), 200, ['Content-Type' => 'image/png']);
        });

        $response = $this->actingAs($owner)->postJson(
            "/shipments/{$shipment->id}/confirm", $this->reviewedQuote($shipment),
        );

        $response->assertNoContent()->assertHeaderMissing('Location');
        Http::assertSentCount(3);
        $this->assertOneBuy();
        $this->assertDatabaseCount('shipping_labels', 1);
        $label = ShippingLabel::query()->sole();
        $this->assertTrue($label->shipment->is($shipment));
        $this->assertTrue($label->shipment->user->is($owner));
        $this->assertDatabaseHas('shipping_labels', [
            'id' => $label->id,
            'shipment_id' => $shipment->id,
            'easypost_label_id' => self::LABEL_ID,
            'tracking_code' => self::TRACKING_CODE,
            'mime_type' => 'image/png',
            'file_path' => "shipping-labels/{$shipment->id}/label.png",
        ]);
        Storage::disk('local')->assertExists($label->file_path);
        $this->assertSame($this->png(), Storage::disk('local')->get($label->file_path));
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    /** Store a usable label even if EasyPost omits its tracking code. */
    public function test_saves_a_label_when_tracking_code_is_absent(): void
    {
        $owner = User::factory()->create();
        $shipment = Shipment::factory()->for($owner)->create();
        $purchase = $this->purchaseResponse($shipment);
        unset($purchase['tracking_code']);
        $this->fakePurchase($shipment, $purchase);

        $this->actingAs($owner)->postJson(
            "/shipments/{$shipment->id}/confirm", $this->reviewedQuote($shipment),
        )->assertNoContent();

        $this->assertDatabaseHas('shipping_labels', ['shipment_id' => $shipment->id]);
        $label = ShippingLabel::query()->where('shipment_id', $shipment->id)->sole();
        $this->assertNull($label->tracking_code);
        Storage::disk('local')->assertExists($label->file_path);
        Http::assertSentCount(3);
    }

    /** Keep the purchase even if the successful buy response lacks the information needed to save a label. */
    #[TestWith(['postage_label'])]
    #[TestWith(['id'])]
    #[TestWith(['label_url'])]
    public function test_preserves_purchase_when_required_label_metadata_is_missing(string $missingField): void
    {
        $owner = User::factory()->create();
        $shipment = Shipment::factory()->for($owner)->create();
        $purchase = $this->purchaseResponse($shipment);
        if ($missingField === 'postage_label') {
            unset($purchase['postage_label']);
        } else {
            unset($purchase['postage_label'][$missingField]);
        }
        $this->fakePurchase($shipment, $purchase);

        $response = $this->actingAs($owner)->postJson(
            "/shipments/{$shipment->id}/confirm", $this->reviewedQuote($shipment),
        );

        $this->assertLabelUnavailable($response, $shipment);
        $this->assertNoSavedLabel();
        Http::assertSentCount(2);
        $this->assertOneBuy();
    }

    #[TestWith(['http://easypost-files.s3.us-west-2.amazonaws.com/fixture.png'])]
    #[TestWith(['https://easypost-files.s3.us-west-2.amazonaws.com.example.test/fixture.png'])]
    #[TestWith(['https://user@easypost-files.s3.us-west-2.amazonaws.com/fixture.png'])]
    #[TestWith(['https://easypost-files.s3.us-west-2.amazonaws.com:8443/fixture.png'])]
    public function test_disallowed_provider_label_urls_are_never_fetched(string $url): void
    {
        $owner = User::factory()->create();
        $shipment = Shipment::factory()->for($owner)->create();
        $purchase = $this->purchaseResponse($shipment);
        $purchase['postage_label']['label_url'] = $url;
        $this->fakePurchase($shipment, $purchase);

        $response = $this->actingAs($owner)->postJson(
            "/shipments/{$shipment->id}/confirm", $this->reviewedQuote($shipment),
        );

        $this->assertLabelUnavailable($response, $shipment);
        $response->assertDontSee($url, false);
        $this->assertNoSavedLabel();
        Http::assertSentCount(2);
        $this->assertOneBuy();
    }

    /** Reject bad downloads even when the provider claims the body is a PNG or omits its length. */
    #[TestWith(['http_error'])]
    #[TestWith(['redirect'])]
    #[TestWith(['connection_failure'])]
    #[TestWith(['empty'])]
    #[TestWith(['non_png'])]
    #[TestWith(['truncated_png'])]
    #[TestWith(['partial_response'])]
    #[TestWith(['oversized'])]
    public function test_rejects_invalid_or_oversized_label_downloads(string $scenario): void
    {
        $owner = User::factory()->create();
        $shipment = Shipment::factory()->for($owner)->create();
        Config::set('services.easypost.label_max_bytes', 1024);
        $attempts = 0;
        $this->fakePurchase($shipment, download: function (Request $request) use ($scenario, &$attempts) {
            $attempts++;
            $pngHeaders = ['Content-Type' => 'image/png'];

            return match ($scenario) {
                'http_error' => Http::response('Label download failed', 503),
                'redirect' => Http::response('', 302, ['Location' => 'https://example.test/fixture.png']),
                'connection_failure' => Http::failedConnection('Simulated label connection failure')($request),
                'empty' => Http::response('', 200, $pngHeaders),
                'non_png' => Http::response('<html>Not a label</html>', 200, $pngHeaders),
                'truncated_png' => Http::response(substr($this->png(), 0, -12), 200, $pngHeaders),
                'partial_response' => Http::response($this->png(), 206, $pngHeaders),
                'oversized' => Http::response($this->oversizedPng(), 200, $pngHeaders),
            };
        });

        $response = $this->actingAs($owner)->postJson(
            "/shipments/{$shipment->id}/confirm", $this->reviewedQuote($shipment),
        );

        $this->assertLabelUnavailable($response, $shipment);
        $this->assertNoSavedLabel();
        $this->assertSame(1, $attempts);
        $this->assertOneBuy();
    }

    /** Keep a committed purchase after a disk failure and reject another confirmation locally. */
    public function test_label_write_failure_preserves_purchase_and_reconfirmation_does_not_buy(): void
    {
        $owner = User::factory()->create();
        $shipment = Shipment::factory()->for($owner)->create();
        $privateDisk = Storage::disk('local');
        $failingDisk = Mockery::mock($privateDisk);
        $failingDisk->allows('put')->andReturn(false);
        Storage::set('local', $failingDisk);
        $this->fakePurchase($shipment);
        $url = "/shipments/{$shipment->id}/confirm";
        $quote = $this->reviewedQuote($shipment);

        $response = $this->actingAs($owner)->postJson($url, $quote);

        $this->assertLabelUnavailable($response, $shipment);
        $failingDisk->shouldHaveReceived('put')->once();
        $this->assertNoSavedLabel();
        $purchaseTime = $shipment->fresh()->purchased_at;
        Http::assertSentCount(3);

        $this->travel(1)->second();
        $this->postJson($url, $quote)->assertConflict();

        Http::assertSentCount(3);
        $this->assertOneBuy();
        $this->assertSame(ShipmentStatus::Purchased, $shipment->fresh()->status);
        $this->assertEquals($purchaseTime, $shipment->fresh()->purchased_at);
        $this->assertNoSavedLabel();
    }

    /** Remove the new file if MySQL rejects its metadata and preserve the other shipment's file. */
    public function test_label_metadata_insert_failure_cleans_up_the_written_file(): void
    {
        $owner = User::factory()->create();
        $shipment = Shipment::factory()->for($owner)->create();
        $existingLabel = $this->storeLabelFixture(User::factory()->create());
        $writtenPath = null;
        ShippingLabel::creating(function (ShippingLabel $label) use ($existingLabel, &$writtenPath) {
            $writtenPath = $label->file_path;
            Storage::disk('local')->assertExists($writtenPath);

            // Force a MySQL uniqueness failure after the file has been written.
            $label->easypost_label_id = $existingLabel->easypost_label_id;
        });
        $this->fakePurchase($shipment);

        $response = $this->actingAs($owner)->postJson(
            "/shipments/{$shipment->id}/confirm", $this->reviewedQuote($shipment),
        );

        $this->assertLabelUnavailable($response, $shipment);
        $this->assertNotNull($writtenPath);
        Storage::disk('local')->assertMissing($writtenPath);
        $this->assertSame($this->png(), Storage::disk('local')->get($existingLabel->file_path));
        $this->assertDatabaseCount('shipping_labels', 1);
        $this->assertDatabaseMissing('shipping_labels', ['shipment_id' => $shipment->id]);
        Http::assertSentCount(3);
        $this->assertOneBuy();
    }

    /** A replay after successful storage leaves the original file and the only label row intact. */
    public function test_repeated_confirmation_keeps_the_original_label_and_file(): void
    {
        $owner = User::factory()->create();
        $shipment = Shipment::factory()->for($owner)->create();
        $this->fakePurchase($shipment);
        $url = "/shipments/{$shipment->id}/confirm";
        $quote = $this->reviewedQuote($shipment);

        $this->actingAs($owner)->postJson($url, $quote)->assertNoContent();
        $this->assertDatabaseHas('shipping_labels', ['shipment_id' => $shipment->id]);
        $original = ShippingLabel::query()->where('shipment_id', $shipment->id)->sole();
        $this->postJson($url, $quote)->assertConflict();

        Http::assertSentCount(3);
        $this->assertOneBuy();
        $saved = ShippingLabel::query()->where('shipment_id', $shipment->id)->sole();
        $this->assertSame($original->getRawOriginal(), $saved->getRawOriginal());
        $this->assertSame([$saved->file_path], Storage::disk('local')->allFiles());
        $this->assertSame($this->png(), Storage::disk('local')->get($saved->file_path));
    }

    /** Serve the original private PNG inline or as a download for its owner. */
    #[TestWith(['', 'inline'])]
    #[TestWith(['/download', 'attachment'])]
    public function test_owner_can_view_and_download_a_stored_label_without_easypost(
        string $suffix,
        string $disposition,
    ): void {
        $owner = User::factory()->create();
        $label = $this->storeLabelFixture($owner);
        $this->forbidHttp();

        $response = $this->actingAs($owner)->get("/labels/{$label->id}{$suffix}");

        $response->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeaderMissing('Location');
        $this->assertStringStartsWith($disposition, $response->headers->get('Content-Disposition'));
        $this->assertStringNotContainsString($label->file_path, $response->headers->get('Content-Disposition'));
        $this->assertSame($this->png(), $response->streamedContent());
        Http::assertNothingSent();
    }

    /** Reject requests by label ID or a guessed filesystem URL without fetching anything externally. */
    #[TestWith([false, ''])]
    #[TestWith([false, '/download'])]
    #[TestWith([true, ''])]
    #[TestWith([true, '/download'])]
    public function test_guests_and_non_owners_cannot_read_private_label_files(bool $authenticated, string $suffix): void
    {
        $label = $this->storeLabelFixture(User::factory()->create());
        if ($authenticated) {
            $this->actingAs(User::factory()->create());
        }
        $this->forbidHttp();

        $response = $this->getJson("/labels/{$label->id}{$suffix}");

        if ($authenticated) {
            $response->assertForbidden();
        } else {
            $response->assertUnauthorized();
        }
        $response->assertHeaderMissing('Content-Disposition')->assertDontSee($label->file_path, false);
        $direct = $this->get("/storage/{$label->file_path}");
        $this->assertContains($direct->status(), [403, 404]);
        $direct->assertHeaderMissing('Content-Disposition');
        Http::assertNothingSent();
    }

    /** List only the owner's stored labels and provide app links instead of storage locations. */
    public function test_label_history_contains_only_the_owners_saved_labels(): void
    {
        $owner = User::factory()->create();
        $first = $this->storeLabelFixture($owner);
        $second = $this->storeLabelFixture($owner);
        $this->storeLabelFixture(User::factory()->create());
        Shipment::factory()->for($owner)->create();
        Shipment::factory()->for($owner)->purchased()->create();
        $this->forbidHttp();

        $this->getJson('/labels')->assertUnauthorized();
        $response = $this->actingAs($owner)->getJson('/labels');

        $response->assertOk()->assertJsonCount(2, 'labels');
        $entries = array_column($response->json('labels'), null, 'id');
        $this->assertEqualsCanonicalizing([$first->id, $second->id], array_keys($entries));
        foreach ([$first, $second] as $label) {
            $entry = $entries[$label->id];
            $view = "/labels/{$label->id}";
            $download = $view.'/download';
            $this->assertContains($entry['view_url'], [$view, url($view)]);
            $this->assertContains($entry['download_url'], [$download, url($download)]);
            $this->assertArrayNotHasKey('file_path', $entry);
            $this->assertArrayNotHasKey('label_url', $entry);
            $response->assertDontSee($label->file_path, false);
        }
        $response->assertDontSee(self::LABEL_URL, false);
        Http::assertNothingSent();
    }

    /** Report a missing private file without attempting to download or repurchase it. */
    #[TestWith([''])]
    #[TestWith(['/download'])]
    public function test_missing_private_label_file_returns_a_controlled_error_without_recovery_calls(string $suffix): void
    {
        $owner = User::factory()->create();
        $shipment = Shipment::factory()->for($owner)->purchased()->create();
        $label = ShippingLabel::factory()->for($shipment)->create();
        Storage::disk('local')->assertMissing($label->file_path);
        $this->forbidHttp();

        $response = $this->actingAs($owner)->getJson("/labels/{$label->id}{$suffix}");

        $response->assertNotFound()->assertJsonPath('code', 'label_unavailable');
        $response->assertDontSee($label->file_path, false);
        $this->assertModelExists($label);
        $this->assertSame(ShipmentStatus::Purchased, $shipment->fresh()->status);
        Http::assertNothingSent();
    }

    private function reviewedQuote(Shipment $shipment): array
    {
        return ['rate_id' => $shipment->easypost_rate_id, 'quote_revision' => $shipment->quote_revision];
    }

    private function storeLabelFixture(User $owner): ShippingLabel
    {
        $shipment = Shipment::factory()->for($owner)->purchased()->create();
        $label = ShippingLabel::factory()->for($shipment)->create();
        Storage::disk('local')->put($label->file_path, $this->png(), 'private');

        return $label;
    }

    private function fakePurchase(Shipment $shipment, ?array $purchase = null, ?Closure $download = null): void
    {
        $shipmentUrl = self::SHIPMENTS_URL.'/'.$shipment->easypost_shipment_id;
        $purchase ??= $this->purchaseResponse($shipment);
        $download ??= fn () => Http::response($this->png(), 200, ['Content-Type' => 'image/png']);

        Http::fake(fn (Request $request) => match ([$request->method(), $request->url()]) {
            ['GET', $shipmentUrl] => Http::response(['id' => $shipment->easypost_shipment_id, 'mode' => 'test']),
            ['POST', $shipmentUrl.'/buy'] => Http::response($purchase),
            ['GET', self::LABEL_URL] => $download($request),
            default => null,
        });
    }

    private function purchaseResponse(Shipment $shipment): array
    {
        return [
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
            'tracking_code' => self::TRACKING_CODE,
            'postage_label' => [
                'id' => self::LABEL_ID,
                'label_url' => self::LABEL_URL,
                'label_file_type' => 'image/png',
            ],
        ];
    }

    private function assertLabelUnavailable(TestResponse $response, Shipment $shipment): void
    {
        $response->assertConflict()->assertJsonPath('code', 'label_unavailable');
        $response->assertDontSee(self::LABEL_URL, false)->assertDontSee('shipping-labels/', false);
        $saved = $shipment->fresh();
        $this->assertSame(ShipmentStatus::Purchased, $saved->status);
        $this->assertNotNull($saved->purchased_at);
    }

    private function assertNoSavedLabel(): void
    {
        $this->assertDatabaseCount('shipping_labels', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    private function assertOneBuy(): void
    {
        $this->assertCount(1, Http::recorded(
            fn (Request $request) => $request->method() === 'POST' && str_ends_with($request->url(), '/buy'),
        ));
    }

    private function forbidHttp(): void
    {
        Http::fake(fn () => $this->fail('Reading a saved label attempted an HTTP request.'));
    }

    private function png(): string
    {
        return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVR4nGP4//8/AAX+Av4N70a4AAAAAElFTkSuQmCC');
    }

    private function oversizedPng(): string
    {
        // Add a valid text chunk before IEND so the file exceeds the limit while remaining a PNG.
        $png = $this->png();
        $text = "Comment\0".str_repeat('x', 1024);
        $chunk = 'tEXt'.$text;

        return substr($png, 0, -12).pack('N', strlen($text)).$chunk.pack('N', crc32($chunk)).substr($png, -12);
    }
}
