<?php

namespace App\Application\Leads\Actions;

use App\Domain\Delivery\Models\WorkOrder;
use App\Domain\Leads\Enums\LeadEventType;
use App\Domain\Leads\Enums\LeadStatus;
use App\Domain\Leads\Models\Lead;
use App\Models\Media;
use App\Models\User;

/**
 * Closes a lead as won by the work order it became: its files go on the work order, and the contact gets the
 * phone and email the customer left when it had none.
 */
class ConvertLead
{
    public function __construct(private ChangeLeadStatus $changeStatus) {}

    public function __invoke(Lead $lead, WorkOrder $workOrder, ?User $actor = null): Lead
    {
        $lead->update([
            'work_order_id' => $workOrder->getKey(),
            'client_id' => $workOrder->client_id ?? $lead->client_id,
            'contact_id' => $workOrder->contact_id ?? $lead->contact_id,
        ]);
        ($this->changeStatus)($lead, LeadStatus::WON, $actor);
        $lead->record(LeadEventType::CONVERTED, $actor, ['text' => $workOrder->number ?? '#'.$workOrder->getKey()]);

        $contact = $workOrder->contact;
        if ($contact !== null) {
            $contact->fill(array_filter([
                'phone' => blank($contact->phone) ? $lead->phone : null,
                'email' => blank($contact->email) ? $lead->email : null,
            ]));
            $contact->isDirty() && $contact->save();
        }

        $deliverable = $workOrder->deliverables()->orderBy('id')->first();
        if ($deliverable !== null) {
            foreach ($lead->files()->whereNotNull('drive_file_id')->get() as $file) {
                Media::query()->firstOrCreate(
                    ['order_id' => $deliverable->getKey(), 'drive_file_id' => $file->drive_file_id],
                    [
                        'client_id' => $workOrder->client_id,
                        'kind' => Media::KIND_FILE,
                        'drive_folder_id' => $lead->drive_folder_id,
                        'name' => $file->name,
                        'mime_type' => $file->mime_type,
                        'size' => $file->size,
                        'source' => Media::SOURCE_LEAD,
                        'uploaded_by' => $actor?->getKey(),
                        'uploader_name' => $lead->displayName(),
                    ],
                );
            }
        }

        return $lead;
    }
}
