<?php

namespace App\Http\Controllers;

use App\Domain\Delivery\Models\Deliverable;
use App\Domain\Delivery\Models\WorkOrder;
use App\Models\Media;
use App\Services\GoogleDriveService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

/**
 * Streams media stored in Google Drive through the app, so files stay private to the shared drive
 * while authenticated users can preview and download them. Nothing is cached on the server's disk.
 */
class MediaController extends Controller
{
    public function __construct(protected GoogleDriveService $drive) {}

    public function file(Request $request, Media $media): StreamedResponse|RedirectResponse
    {
        if ($media->isLink()) {
            return redirect()->away((string) $media->external_url);
        }

        abort_unless($media->drive_file_id, 404);

        try {
            $download = $this->drive->downloadStream($media->drive_file_id);
        } catch (\Throwable $e) {
            report($e);
            abort(502, __('The file could not be retrieved from Google Drive.'));
        }

        $disposition = $request->boolean('download') ? 'attachment' : 'inline';
        $body = $download->toPsrResponse()->getBody();

        return response()->stream(function () use ($body): void {
            while (! $body->eof()) {
                echo $body->read(262144);
                flush();
            }
        }, 200, array_filter([
            'Content-Type' => $media->mime_type ?: ($download->header('Content-Type') ?: 'application/octet-stream'),
            'Content-Length' => $download->header('Content-Length') ?: null,
            'Content-Disposition' => $disposition.'; filename="'.addcslashes($media->name, '"\\').'"; filename*=UTF-8\'\''.rawurlencode($media->name),
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]));
    }

    public function thumbnail(Request $request, Media $media): Response
    {
        abort_if($media->isLink() || ! $media->drive_file_id, 404);

        $size = min(max((int) $request->query('size', 400), 64), 1600);

        try {
            $thumbnail = $this->drive->thumbnail($media->drive_file_id, $size);
        } catch (\Throwable $e) {
            report($e);
            $thumbnail = null;
        }

        abort_if($thumbnail === null, 404);

        return response($thumbnail['content'], 200, [
            'Content-Type' => $thumbnail['mime'],
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function downloadWorkOrder(WorkOrder $workOrder): BinaryFileResponse
    {
        $deliverableIds = Deliverable::query()
            ->where('work_order_id', $workOrder->getKey())
            ->select('id');

        $files = Media::query()
            ->whereIn('order_id', $deliverableIds)
            ->where('kind', Media::KIND_FILE)
            ->whereNotNull('drive_file_id')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        abort_if($files->isEmpty(), 404);

        $tmpBase = tempnam(sys_get_temp_dir(), 'wo-attachments-');
        abort_if($tmpBase === false, 500);
        $zipPath = $tmpBase.'.zip';
        @unlink($tmpBase);

        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            abort(500);
        }

        $usedNames = [];
        $added = 0;

        foreach ($files as $file) {
            try {
                $download = $this->drive->downloadStream((string) $file->drive_file_id);
                $content = (string) $download->toPsrResponse()->getBody();
            } catch (\Throwable $e) {
                report($e);

                continue;
            }

            $entryName = $this->uniqueZipEntryName($file->name ?: 'file', $usedNames);
            $usedNames[] = strtolower($entryName);
            $zip->addFromString($entryName, $content);
            $added++;
        }

        $zip->close();

        if ($added === 0) {
            @unlink($zipPath);
            abort(502, __('The file could not be retrieved from Google Drive.'));
        }

        $slug = Str::slug((string) ($workOrder->number ?: $workOrder->getKey()), '-');

        return response()
            ->download($zipPath, "work-order-{$slug}-attachments.zip", ['Content-Type' => 'application/zip'])
            ->deleteFileAfterSend(true);
    }

    /**
     * @param  list<string>  $usedNames
     */
    private function uniqueZipEntryName(string $name, array $usedNames): string
    {
        $clean = str_replace(['/', '\\', "\0"], '-', basename($name));
        $base = pathinfo($clean, PATHINFO_FILENAME) ?: 'file';
        $ext = pathinfo($clean, PATHINFO_EXTENSION);

        $candidate = $clean;
        $counter = 2;
        while (in_array(strtolower($candidate), $usedNames, true)) {
            $candidate = $ext !== '' ? "{$base} ({$counter}).{$ext}" : "{$base} ({$counter})";
            $counter++;
        }

        return $candidate;
    }
}
