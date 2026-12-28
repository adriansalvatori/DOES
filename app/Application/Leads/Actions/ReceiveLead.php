<?php

namespace App\Application\Leads\Actions;

use App\Domain\Leads\Enums\LeadEventType;
use App\Domain\Leads\Models\Lead;
use App\Domain\Leads\Support\LeadAccess;
use App\Models\Product;
use App\Notifications\SystemNotification;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Stores a lead sent by the website, once, and tells sales and customer service.
 */
class ReceiveLead
{
    /**
     * @param  array<string, mixed>  $data  Validated by WebsiteLeadController.
     */
    public function __invoke(array $data): Lead
    {
        $existing = Lead::withTrashed()->where('uuid', $data['id'])->first();

        if ($existing !== null) {
            return $existing;
        }

        try {
            $lead = DB::transaction(fn (): Lead => $this->store($data));
        } catch (UniqueConstraintViolationException) {
            // The website sent it twice at the same moment.
            return Lead::withTrashed()->where('uuid', $data['id'])->firstOrFail();
        }

        // The lead is safe by now: an alert that fails must not make the website send it again.
        rescue(fn () => $this->alert($lead));

        return $lead;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function store(array $data): Lead
    {
        $lead = Lead::create([
            'uuid' => $data['id'],
            'name' => $data['name'] ?? null,
            'company' => $data['company'] ?? null,
            'phone' => $data['phone'] ?? null,
            'email' => $data['email'] ?? null,
            'language' => $data['language'] ?? null,
            'message' => $data['message'] ?? null,
            'form' => $data['form'] ?? null,
            'consent' => (bool) ($data['consent'] ?? false),
            'attribution' => $data['attribution'] ?? null,
            'submitted_at' => isset($data['submitted_at']) ? now()->parse($data['submitted_at'])->setTimezone(config('app.timezone')) : now(),
        ]);

        $products = Product::query()->whereIn('slug', array_filter(array_column($data['items'] ?? [], 'slug')))->pluck('id', 'slug');

        foreach (array_values($data['items'] ?? []) as $position => $item) {
            $answers = array_values($item['answers'] ?? []);

            $lead->items()->create([
                'product_id' => $products[$item['slug'] ?? ''] ?? null,
                'name' => $item['name'],
                'quantity' => $this->quantity($answers),
                'answers' => $answers,
                'said' => $item['said'] ?? null,
                'position' => $position,
            ]);
        }

        foreach ($data['files'] ?? [] as $file) {
            $lead->files()->firstOrCreate(['key' => $file['key']], ['name' => $file['name'], 'label' => $file['label'] ?? null]);
        }

        $lead->record(LeadEventType::RECEIVED);

        return $lead;
    }

    /**
     * @param  list<array{key: string, label: string, value: string}>  $answers
     */
    private function quantity(array $answers): ?int
    {
        foreach ($answers as $answer) {
            if ($answer['key'] === 'quantity' && ctype_digit($answer['value']) && (int) $answer['value'] > 0) {
                return min((int) $answer['value'], 1000000);
            }
        }

        return null;
    }

    private function alert(Lead $lead): void
    {
        Notification::sendNow(LeadAccess::alerted(), new SystemNotification(
            eventType: 'new_lead',
            label: 'New lead',
            companyName: $lead->displayName(),
            taskName: $lead->summary() ?: null,
            detailText: $lead->phone ?: $lead->email,
            leadId: $lead->getKey(),
        ));
    }
}
