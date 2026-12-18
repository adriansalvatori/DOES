<?php

namespace App\Application\Delivery\Actions;

use App\Application\Delivery\Actions\Concerns\AuthorizesActor;
use App\Domain\Delivery\Enums\DeliverableFlag;
use App\Domain\Delivery\Enums\DeliverableStatus;
use App\Domain\Delivery\Models\Deliverable;
use App\Domain\Delivery\Models\Phase;
use App\Domain\Delivery\Models\WorkOrder;
use App\Domain\Delivery\Support\DeliveryLog;
use App\Domain\Scheduling\SlaPolicy;
use App\Infrastructure\Legacy\LegacyProjection;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Creates a deliverable in intake with its creation rules: 3 business day due target, audit entry, legacy mirror.
 * A work order whose open work all waits in the backlog keeps the new deliverable there too. Its points are the sum of
 * its tasks' points.
 */
class AddDeliverable
{
    use AuthorizesActor;

    public function __construct(
        private SlaPolicy $sla,
        private DeliveryLog $log,
        private LegacyProjection $projection,
    ) {}

    /**
     * @param  list<DeliverableFlag>  $flags
     */
    public function __invoke(
        WorkOrder $workOrder,
        string $name,
        ?string $size = null,
        ?string $material = null,
        ?int $quantity = null,
        ?Phase $phase = null,
        array $flags = [],
        ?int $assigneeId = null,
        ?string $trelloLink = null,
        ?User $actor = null,
        DeliverableStatus $initialStatus = DeliverableStatus::INTAKE,
        bool $directToProduction = false,
    ): Deliverable {
        $this->authorizeActor($actor, 'addDeliverable', Deliverable::class);

        return DB::transaction(function () use ($workOrder, $name, $size, $material, $quantity, $phase, $flags, $assigneeId, $trelloLink, $actor, $initialStatus, $directToProduction): Deliverable {
            $workOrder->loadMissing('client');

            $staysInBacklog = $workOrder->deliverables()->inBacklog()->exists()
                && ! $workOrder->deliverables()->inWorkspace()->active()->exists();

            $deliverable = Deliverable::create([
                'work_order_id' => $workOrder->getKey(),
                'in_backlog' => $staysInBacklog,
                'phase_id' => $phase?->getKey(),
                'status' => $initialStatus,
                'company_name' => $workOrder->displayName(),
                'task_name' => trim($name),
                'size' => $size,
                'material' => $material,
                'quantity' => $quantity,
                'flag_codes' => $flags,
                'assignee_id' => $directToProduction ? null : ($assigneeId ?? $workOrder->assignee_id),
                'trello_card_url' => $trelloLink,
                'due_target' => $this->sla->newWorkDueTarget()->toDateString(),
                'carry_over_count' => 0,
            ]);

            $this->log->record($deliverable, 'deliverable_created', $actor, null, $deliverable->task_name, array_filter([
                'work_order_id' => $workOrder->getKey(),
                'status' => $initialStatus->value,
                'direct_to_production' => $directToProduction ? true : null,
            ], fn (mixed $value): bool => $value !== null));

            $this->projection->project($deliverable);

            return $deliverable;
        });
    }
}
