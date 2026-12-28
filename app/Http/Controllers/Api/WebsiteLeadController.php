<?php

namespace App\Http\Controllers\Api;

use App\Application\Leads\Actions\ReceiveLead;
use App\Application\Leads\Actions\StoreLeadFile;
use App\Domain\Leads\Models\Lead;
use App\Http\Controllers\Controller;
use App\Services\GoogleDriveService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Leads sent by the website. Sending the same one again is safe: it is known by the website's id.
 */
class WebsiteLeadController extends Controller
{
    public function store(Request $request, ReceiveLead $receive): JsonResponse
    {
        $data = $request->validate([
            'id' => ['required', 'uuid'],
            'name' => ['nullable', 'string', 'max:255'],
            'company' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:64', 'required_without:email'],
            'email' => ['nullable', 'string', 'max:255'],
            'language' => ['nullable', 'string', 'in:en,es'],
            'message' => ['nullable', 'string', 'max:10000'],
            'form' => ['nullable', 'string', 'max:64'],
            'consent' => ['nullable', 'boolean'],
            'attribution' => ['nullable', 'array'],
            'submitted_at' => ['nullable', 'date'],
            'items' => ['nullable', 'array', 'max:50'],
            'items.*.slug' => ['nullable', 'string', 'max:255'],
            'items.*.name' => ['required', 'string', 'max:255'],
            'items.*.said' => ['nullable', 'string', 'max:1000'],
            'items.*.answers' => ['nullable', 'array', 'max:50'],
            'items.*.answers.*.key' => ['required', 'string', 'max:64'],
            'items.*.answers.*.label' => ['required', 'string', 'max:255'],
            'items.*.answers.*.value' => ['required', 'string', 'max:5000'],
            'files' => ['nullable', 'array', 'max:100'],
            'files.*.key' => ['required', 'string', 'regex:/^\d{2}\.(jpg|png|webp|pdf)$/'],
            'files.*.name' => ['required', 'string', 'max:255'],
            'files.*.label' => ['nullable', 'string', 'max:255'],
        ]);

        $lead = $receive($data);

        return response()->json(
            ['id' => $lead->getKey(), 'url' => route('leads', ['lead' => $lead->getKey()])],
            $lead->wasRecentlyCreated ? 201 : 200,
        );
    }

    /**
     * One file's bytes, straight to Google Drive. While Drive isn't connected the answer is 503, and
     * the website tries again later.
     */
    public function file(Request $request, string $uuid, string $key, StoreLeadFile $store, GoogleDriveService $drive): JsonResponse
    {
        $lead = Lead::withTrashed()->where('uuid', $uuid)->firstOrFail();
        $file = $lead->files()->where('key', str_replace('-', '.', $key))->firstOrFail();

        if ($file->hasArrived() || $lead->trashed()) {
            return response()->json(['stored' => true]);
        }

        abort_unless($drive->isConfigured(), 503, 'Google Drive is not connected.');

        $contents = (string) $request->getContent();
        $type = (string) (new \finfo(FILEINFO_MIME_TYPE))->buffer($contents);

        if (! isset(config('website.files.types')[$type]) || strlen($contents) > (int) config('website.files.max_bytes')) {
            throw ValidationException::withMessages(['file' => 'Send a JPG, PNG, WebP or PDF under the size limit.']);
        }

        $store($file, $contents, $type);

        return response()->json(['stored' => true], 201);
    }
}
