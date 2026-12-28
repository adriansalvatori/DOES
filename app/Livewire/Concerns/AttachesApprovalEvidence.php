<?php

namespace App\Livewire\Concerns;

use App\Application\Delivery\Actions\AttachUploadedFile;
use App\Application\Delivery\Actions\StartFileUpload;
use App\Domain\Delivery\Exceptions\WorkflowException;
use App\Domain\Delivery\Models\Deliverable;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Renderless;

/**
 * What the shared approval dialog (<x-board.transition-modal>) needs from the screen that opened it: proof files sent
 * to Google Drive, and a check of what was typed. The dialog stays open when any of these return a failure.
 */
trait AttachesApprovalEvidence
{
    /**
     * @return array{url: string}|null
     */
    #[Renderless]
    public function prepareEvidenceUpload(int $deliverableId, string $name, string $mimeType, int $size): ?array
    {
        $origin = request()->headers->get('Origin') ?? request()->getSchemeAndHttpHost();
        $url = null;

        $this->attemptEvidence(function () use ($deliverableId, $name, $mimeType, $size, $origin, &$url): void {
            $url = app(StartFileUpload::class)(Deliverable::query()->findOrFail($deliverableId), $name, $mimeType, $size, auth()->user(), $origin);
        });

        return $url === null ? null : ['url' => $url];
    }

    #[Renderless]
    public function attachEvidence(int $deliverableId, string $driveFileId): bool
    {
        return $this->attemptEvidence(fn () => app(AttachUploadedFile::class)(Deliverable::query()->findOrFail($deliverableId), $driveFileId, auth()->user()));
    }

    /**
     * The first problem with the approval as typed, or null when it can be recorded.
     */
    private function approvalProblem(string $note, string $evidence, string $plannedDate): ?string
    {
        $validator = Validator::make(
            ['note' => $note, 'evidence' => $evidence, 'plannedDate' => $plannedDate],
            [
                'note' => ['nullable', 'string', 'max:1000'],
                'evidence' => ['nullable', 'string', 'max:500'],
                'plannedDate' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            ],
            ['plannedDate.*' => __('Choose today or a later day.')],
            ['note' => __('Note'), 'evidence' => __('Evidence')],
        );

        return $validator->fails() ? $validator->errors()->first() : null;
    }

    private function plannedDateFrom(string $plannedDate): ?CarbonImmutable
    {
        return $plannedDate === '' ? null : CarbonImmutable::parse($plannedDate);
    }

    private function attemptEvidence(callable $work): bool
    {
        try {
            $work();
        } catch (WorkflowException $exception) {
            $this->dispatch('toast', message: $exception->getMessage(), type: 'error');

            return false;
        } catch (AuthorizationException) {
            $this->dispatch('toast', message: __('You are not allowed to do this.'), type: 'error');

            return false;
        }

        return true;
    }
}
