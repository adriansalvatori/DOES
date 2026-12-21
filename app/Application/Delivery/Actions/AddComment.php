<?php

namespace App\Application\Delivery\Actions;

use App\Application\Delivery\Actions\Concerns\AuthorizesActor;
use App\Domain\Delivery\Exceptions\WorkflowException;
use App\Domain\Delivery\Models\Deliverable;
use App\Domain\Delivery\Support\DeliveryLog;
use App\Models\OrderComment;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Posts a native comment on a deliverable. After the Trello cutover this is the only place comments live.
 */
class AddComment
{
    use AuthorizesActor;

    public const MAX_LENGTH = 5000;

    public function __construct(
        private DeliveryLog $log,
        private AttachUploadedFile $attachFile,
    ) {}

    /**
     * @param  array<int, string>  $driveFileIds
     */
    public function __invoke(Deliverable $deliverable, string $body, ?User $actor = null, array $driveFileIds = []): OrderComment
    {
        $this->authorizeActor($actor, 'addComment', $deliverable);

        $driveFileIds = array_values(array_unique(array_filter(
            array_map(static fn (mixed $id): string => trim((string) $id), $driveFileIds),
            static fn (string $id): bool => $id !== '',
        )));

        if ($driveFileIds !== []) {
            $this->authorizeActor($actor, 'attachFile', $deliverable);
        }

        $body = trim($body);
        if ($body === '' && $driveFileIds === []) {
            throw WorkflowException::refused('Write a comment first.');
        }
        if (mb_strlen($body) > self::MAX_LENGTH) {
            throw WorkflowException::refused('A comment can have at most :max characters.', ['max' => self::MAX_LENGTH]);
        }

        return DB::transaction(function () use ($deliverable, $body, $actor, $driveFileIds): OrderComment {
            $comment = OrderComment::query()->create([
                'order_id' => $deliverable->getKey(),
                'user_id' => $actor?->getKey(),
                'author_name' => $actor?->name,
                'body' => $body,
            ]);

            foreach ($driveFileIds as $driveFileId) {
                ($this->attachFile)($deliverable, $driveFileId, $actor, $comment, logEvent: false);
            }

            $this->log->record($deliverable, 'comment_added', $actor, null, null, array_filter([
                'comment_id' => $comment->getKey(),
                'attachments' => count($driveFileIds) ?: null,
            ]));

            return $comment->load('media');
        });
    }
}
