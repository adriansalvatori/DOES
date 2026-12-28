<?php

namespace App\Application\Leads\Actions;

use App\Domain\Leads\Models\LeadFile;
use App\Services\GoogleDriveService;

/**
 * Puts a lead's file in its own folder in Google Drive ("Website leads / 2026-12-28 Ana 14").
 */
class StoreLeadFile
{
    public function __construct(private GoogleDriveService $drive) {}

    public function __invoke(LeadFile $file, string $contents, string $mimeType): LeadFile
    {
        $lead = $file->lead;

        if (blank($lead->drive_folder_id)) {
            $parent = $this->drive->ensureFolder((string) config('website.drive_folder'), $this->drive->rootFolderId());
            $name = trim($lead->submitted_at->toDateString().' '.str_replace(['/', '\\'], '-', $lead->displayName()).' '.$lead->getKey());
            $lead->update(['drive_folder_id' => $this->drive->ensureFolder($name, $parent)]);
        }

        $stored = $this->drive->uploadFile($contents, $file->name, $mimeType, $lead->drive_folder_id);

        $file->update(['drive_file_id' => $stored['id'], 'mime_type' => $mimeType, 'size' => strlen($contents)]);

        return $file;
    }
}
