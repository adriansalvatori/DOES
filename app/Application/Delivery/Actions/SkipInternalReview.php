<?php

namespace App\Application\Delivery\Actions;

use App\Application\Delivery\Actions\Concerns\AuthorizesActor;
use App\Domain\Delivery\Enums\DeliverableStatus;
use App\Domain\Delivery\Exceptions\WorkflowException;
use App\Domain\Delivery\Models\Deliverable;
use App\Domain\Delivery\Workflow\DeliverableWorkflow;
use App\Domain\Delivery\Workflow\TransitionReason;
use App\Models\User;

/**
 * Skips internal review for a deliverable in design and moves it directly to client review without recording a reviewer approval.
 */
class SkipInternalReview
{
    use AuthorizesActor;

    public function __construct(private DeliverableWorkflow $workflow) {}

    public function __invoke(Deliverable $deliverable, ?User $actor = null): Deliverable
    {
        $this->authorizeActor($actor, 'skipInternalReview', $deliverable);

        $deliverable->refresh();

        if ($deliverable->status !== DeliverableStatus::IN_DESIGN) {
            throw WorkflowException::refused('Only work in design can skip internal review.');
        }

        return $this->workflow->transition(
            $deliverable,
            DeliverableStatus::CLIENT_REVIEW,
            TransitionReason::MANUAL,
            $actor,
            ['skip_internal_review' => true],
        );
    }
}
