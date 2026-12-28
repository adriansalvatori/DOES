<?php

namespace App\Http\Controllers;

use App\Domain\Leads\Models\LeadFile;
use App\Domain\Leads\Support\LeadAccess;
use App\Models\Media;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Streams a lead's files from Google Drive, the same way as a work order's (MediaController).
 */
class LeadFileController extends Controller
{
    public function __construct(private MediaController $media) {}

    public function file(Request $request, LeadFile $file): StreamedResponse|RedirectResponse
    {
        return $this->media->file($request, $this->asMedia($file));
    }

    public function thumbnail(Request $request, LeadFile $file): Response
    {
        return $this->media->thumbnail($request, $this->asMedia($file));
    }

    private function asMedia(LeadFile $file): Media
    {
        abort_unless(LeadAccess::allows(auth()->user()), 403);
        abort_unless($file->hasArrived(), 404);

        return new Media([
            'kind' => Media::KIND_FILE,
            'drive_file_id' => $file->drive_file_id,
            'name' => $file->name,
            'mime_type' => $file->mime_type,
        ]);
    }
}
