<?php

namespace App\Http\Controllers;

use App\Models\ShippingLabel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\FilesystemException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ShippingLabelController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $ownerId = $request->user()->id;
        $labels = ShippingLabel::query()
            ->whereHas('shipment', fn (Builder $shipments) => $shipments->where('user_id', $ownerId))
            ->latest('id')
            ->get(['id', 'tracking_code', 'created_at'])
            ->map(fn (ShippingLabel $label) => [
                'id' => $label->id,
                'tracking_code' => $label->tracking_code,
                'created_at' => $label->created_at->toIso8601String(),
                'view_url' => route('labels.show', ['label' => $label], absolute: false),
                'download_url' => route('labels.download', ['label' => $label], absolute: false),
            ]);

        return response()->json(['labels' => $labels], headers: ['Cache-Control' => 'private, no-store']);
    }

    public function show(Request $request, ShippingLabel $label): StreamedResponse|JsonResponse
    {
        return $this->streamLabel($request, $label, 'inline');
    }

    public function download(Request $request, ShippingLabel $label): StreamedResponse|JsonResponse
    {
        return $this->streamLabel($request, $label, 'attachment');
    }

    private function streamLabel(Request $request, ShippingLabel $label, string $disposition): StreamedResponse|JsonResponse
    {
        abort_unless($label->shipment()->where('user_id', $request->user()->id)->exists(), 403);

        try {
            $stream = Storage::disk('local')->readStream($label->file_path);
        } catch (FilesystemException) {
            $stream = null;
        }

        if (! is_resource($stream)) {
            return response()->json(
                ['code' => 'label_unavailable', 'message' => 'The stored label file is unavailable.'],
                404,
            );
        }

        return response()->stream(function () use ($stream) {
            try {
                fpassthru($stream);
            } finally {
                fclose($stream);
            }
        }, headers: [
            'Content-Type' => $label->mime_type,
            'Content-Disposition' => "{$disposition}; filename=\"shipping-label-{$label->id}.png\"",
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
