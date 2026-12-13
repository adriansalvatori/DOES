@php
    $comments = $this->comments;
    $files = $this->files;
@endphp

<div class="space-y-5">
    <section aria-label="{{ __('Comments') }}">
        <h3 class="ui-section-title">{{ __('Comments') }}</h3>
        @if($can['addComment'])
            <form wire:submit="addComment" class="mt-2 space-y-2" data-comment-form>
                <label class="sr-only" for="dp-comment">{{ __('Write a comment') }}</label>
                <textarea id="dp-comment" wire:model="newComment" rows="3" maxlength="{{ \App\Application\Delivery\Actions\AddComment::MAX_LENGTH }}" class="ui-input" placeholder="{{ __('Write a comment') }}"></textarea>
                <div class="flex items-center justify-end">
                    <button type="submit" class="ui-btn ui-btn-primary ui-btn-sm" wire:loading.attr="disabled" wire:target="addComment">{{ __('Post comment') }}</button>
                </div>
            </form>
        @endif
        @forelse($comments as $comment)
            <article wire:key="comment-{{ $comment->id }}" class="mt-2 rounded-card border border-line px-3 py-2">
                <div class="flex items-center justify-between gap-2 text-meta text-ink-3">
                    <span class="font-medium text-ink-2">{{ $comment->display_author_name }}</span>
                    <span>{{ $comment->created_at?->translatedFormat('j M Y, H:i') }}</span>
                </div>
                <div class="ui-markdown mt-1" data-comment-body>{{ \App\Support\CommentMarkdown::toHtml($comment->body) }}</div>
            </article>
        @empty
            <p class="mt-1 text-body text-ink-3">{{ __('No comments yet.') }}</p>
        @endforelse
        @if($this->activityCounts['comments'] > $comments->count())
            <p class="mt-2 text-meta text-ink-3">{{ __('Showing the newest :shown of :total.', ['shown' => $comments->count(), 'total' => $this->activityCounts['comments']]) }}</p>
        @endif
    </section>

    <section aria-label="{{ __('Files') }}">
        <div class="flex items-center justify-between gap-3">
            <h3 class="ui-section-title">{{ __('Files') }}</h3>
            @if($can['attachFile'])
                <label class="ui-btn ui-btn-secondary ui-btn-sm cursor-pointer">
                    <x-lucide-paperclip class="h-3.5 w-3.5" />
                    <span>{{ __('Attach file') }}</span>
                    <input type="file" multiple class="sr-only" data-file-input @change="uploadFiles($event.target)" :disabled="uploading !== ''">
                </label>
            @endif
        </div>
        <div x-show="uploading !== ''" x-cloak class="mt-2 rounded-card border border-line px-3 py-2 text-body text-ink-2" role="status">
            <span x-text="uploading"></span> <span class="tabular-nums text-ink-3" x-text="progress + '%'"></span>
        </div>
        <p x-show="uploadError !== ''" x-cloak x-text="uploadError" class="mt-2 text-body text-danger" role="alert"></p>
        @if($files->isEmpty())
            <p class="mt-1 text-body text-ink-3">{{ __('No files yet.') }}</p>
        @else
            <div class="mt-2 grid grid-cols-3 gap-3 sm:grid-cols-4" data-file-grid>
                @foreach($files as $file)
                    <x-media.tile :file="$file" caption wire:key="file-{{ $file->id }}" />
                @endforeach
            </div>
            @if($this->activityCounts['attachments'] > $files->count())
                <p class="mt-2 text-meta text-ink-3">{{ __('Showing the newest :shown of :total.', ['shown' => $files->count(), 'total' => $this->activityCounts['attachments']]) }}</p>
            @endif
        @endif
        @if($deliverable->files_url)
            <a href="{{ $deliverable->files_url }}" target="_blank" rel="noopener" class="mt-2 inline-flex items-center gap-0.5 text-body text-ink-2 underline underline-offset-2">{{ __('Open files') }} <x-lucide-arrow-up-right class="h-3.5 w-3.5" /></a>
        @endif
    </section>

    @if($comments->isEmpty() && $deliverable->trello_card_url)
        <p class="text-body text-ink-3">
            {{ __('Older comments and attachments live on the Trello card.') }}
            <a href="{{ $deliverable->trello_card_url }}" target="_blank" rel="noopener" class="inline-flex items-center gap-0.5 text-ink-2 underline underline-offset-2">{{ __('Open Trello card') }} <x-lucide-arrow-up-right class="h-3.5 w-3.5" /></a>
        </p>
    @endif
</div>
