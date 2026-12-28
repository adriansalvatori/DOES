<?php

namespace App\Application\Leads\Actions;

use App\Domain\Leads\Enums\LeadEventType;
use App\Domain\Leads\Enums\LeadStatus;
use App\Domain\Leads\Enums\LostReason;
use App\Domain\Leads\Models\Lead;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ChangeLeadStatus
{
    public function __invoke(Lead $lead, LeadStatus $status, ?User $actor = null, ?LostReason $reason = null): Lead
    {
        $reason = $status === LeadStatus::LOST ? ($reason ?? LostReason::OTHER) : null;

        if ($lead->status === $status && $lead->lost_reason === $reason) {
            return $lead;
        }

        return DB::transaction(function () use ($lead, $status, $actor, $reason): Lead {
            $from = $lead->status;
            $lead->update([
                'status' => $status,
                'lost_reason' => $reason,
                'contacted_at' => $lead->contacted_at ?? ($status === LeadStatus::NEW || $status === LeadStatus::LOST ? null : now()),
                'closed_at' => $status->isOpen() ? null : now(),
            ]);
            $lead->record(LeadEventType::STATUS, $actor, array_filter(['from' => $from->value, 'to' => $status->value, 'reason' => $reason?->value]));

            return $lead;
        });
    }
}
