<?php

namespace App\Shipping;

use App\Exceptions\LabelUnavailableException;
use App\Models\Shipment;
use App\Models\ShippingLabel;
use finfo;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\FilesystemException;
use RuntimeException;

//Service for storing the label into the storage
final class StoreShippingLabel
{
    private const DOWNLOAD_TIMEOUT_SECONDS = 15;

    public function store(Shipment $shipment, PurchasedLabelMetadata $metadata): ShippingLabel
    {
        $labelId = $metadata->labelId;
        if ($labelId === null || strlen($labelId) > 255 || preg_match('/\Apl_[a-zA-Z0-9]+\z/', $labelId) !== 1) {
            throw new LabelUnavailableException;
        }

        $contents = $this->downloadPng($metadata->labelUrl);
        $path = "shipping-labels/{$shipment->id}/label.png";
        //I used the local disk to simplify the system
        $disk = Storage::disk('local');
        $writeAttempted = false;

        try {
            if ($disk->exists($path)) {
                throw new LabelUnavailableException;
            }

            $writeAttempted = true;
            if (! $disk->put($path, $contents, 'private')) {
                throw new LabelUnavailableException;
            }

            $label = $shipment->shippingLabel()->create([
                'easypost_label_id' => $labelId,
                'file_path' => $path,
                'mime_type' => 'image/png',
                'tracking_code' => $metadata->trackingCode,
            ]);

            if (! $label->exists) {
                throw new LabelUnavailableException;
            }
        } catch (FilesystemException|QueryException|LabelUnavailableException) {
            if ($writeAttempted) {
                try {
                    $disk->delete($path);
                } catch (FilesystemException) {
                    // Cleanup is best effort. The purchase was already committed.
                }
            }

            throw new LabelUnavailableException;
        }

        return $label;
    }

    private function downloadPng(?string $url): string
    {
        if ($url === null || filter_var($url, FILTER_VALIDATE_URL) === false) {
            throw new LabelUnavailableException;
        }

        $parts = parse_url($url);
        if (($parts['scheme'] ?? null) !== 'https'
            || ! in_array($parts['host'] ?? null, config('services.easypost.label_download_hosts'), true)
            || ($parts['port'] ?? 443) !== 443
            || isset($parts['user']) || isset($parts['pass'])) {
            throw new LabelUnavailableException;
        }

        $maxBytes = config('services.easypost.label_max_bytes');
        $deadline = hrtime(true) + self::DOWNLOAD_TIMEOUT_SECONDS * 1_000_000_000; //15 minutes
        try {
            // The label host receives no EasyPost API credentials.
            $response = Http::withoutRedirecting()
                ->connectTimeout(5)
                ->timeout(self::DOWNLOAD_TIMEOUT_SECONDS)
                ->withOptions(['stream' => true, 'read_timeout' => 5])
                ->get($url);
        } catch (ConnectionException) {
            throw new LabelUnavailableException;
        }

        $body = $response->toPsrResponse()->getBody();
        try {
            if (! $response->successful() || (int) $response->header('Content-Length') > $maxBytes) {
                throw new LabelUnavailableException;
            }

            $contents = '';
            while (! $body->eof() && strlen($contents) <= $maxBytes) {
                if (hrtime(true) >= $deadline) {
                    throw new LabelUnavailableException;
                }

                $remaining = $maxBytes + 1 - strlen($contents);
                $chunk = $body->read(min(8192, $remaining));
                if ($chunk === '' && ! $body->eof()) {
                    throw new LabelUnavailableException;
                }

                $contents .= $chunk;
            }
        } catch (RuntimeException) {
            throw new LabelUnavailableException;
        } finally {
            $body->close();
        }

        if ($contents === '' || strlen($contents) > $maxBytes
            || (new finfo(FILEINFO_MIME_TYPE))->buffer($contents) !== 'image/png') {
            throw new LabelUnavailableException;
        }

        return $contents;
    }
}
