@php
    $comments = $this->comments;
    $files = $this->files;
@endphp

<div class="space-y-5">
    <section aria-label="{{ __('Comments') }}">
        <h3 class="ui-section-title">{{ __('Comments') }}</h3>
        @if($can['addComment'])
            <form x-on:submit.prevent="submitComment()" class="mt-2 space-y-2" data-comment-form>
                <label class="sr-only" for="dp-comment">{{ __('Write a comment') }}</label>
                <textarea id="dp-comment" wire:model="newComment" rows="3" maxlength="{{ \App\Application\Delivery\Actions\AddComment::MAX_LENGTH }}" class="ui-input" placeholder="{{ __('Write a comment') }}" @paste="pasteCommentImages($event)"></textarea>
                <div x-show="commentAttachments.length > 0" x-cloak class="flex flex-wrap gap-2" data-comment-pending-images>
                    <template x-for="(item, index) in commentAttachments" :key="item.driveFileId">
                        <div class="relative h-16 w-16 overflow-hidden rounded-control border border-line bg-sunken">
                            <img :src="item.previewUrl" :alt="item.name" class="h-full w-full object-cover">
                            <button type="button" @click="removeCommentAttachment(index)" class="absolute right-0.5 top-0.5 flex h-5 w-5 items-center justify-center rounded-full bg-stone-950/75 text-white transition hover:bg-stone-950" aria-label="{{ __('Remove image') }}" title="{{ __('Remove image') }}">
                                <x-lucide-x class="h-3 w-3" aria-hidden="true" />
                            </button>
                        </div>
                    </template>
                </div>
                <div x-show="commentUploading !== ''" x-cloak class="rounded-card border border-line px-3 py-1.5 text-meta text-ink-2" role="status">
                    <span x-text="commentUploading"></span> <span class="tabular-nums text-ink-3" x-text="commentProgress + '%'"></span>
                </div>
                <p x-show="commentUploadError !== ''" x-cloak x-text="commentUploadError" class="text-meta text-danger" role="alert"></p>
                <div class="flex items-center justify-between gap-2">
                    @if($can['attachFile'])
                        <label class="ui-btn ui-btn-ghost ui-btn-sm cursor-pointer">
                            <x-lucide-image class="h-3.5 w-3.5" aria-hidden="true" />
                            <span>{{ __('Attach image') }}</span>
                            <input type="file" accept="image/*" multiple class="sr-only" data-comment-image-input @change="uploadCommentImages($event.target.files); $event.target.value = ''" :disabled="commentUploading !== ''">
                        </label>
                    @else
                        <span></span>
                    @endif
                    <button type="submit" class="ui-btn ui-btn-primary ui-btn-sm" wire:loading.attr="disabled" wire:target="addComment" :disabled="commentUploading !== ''">{{ __('Post comment') }}</button>
                </div>
            </form>
        @endif
        @forelse($comments as $comment)
            <article wire:key="comment-{{ $comment->id }}" class="mt-2 rounded-card border border-line px-3 py-2">
                <div class="flex items-center justify-between gap-2 text-meta text-ink-3">
                    <span class="font-medium text-ink-2">{{ $comment->display_author_name }}</span>
                    <span>{{ $comment->created_at?->translatedFormat('j M Y, H:i') }}</span>
                </div>
                @if(trim((string) $comment->body) !== '')
                    <div class="ui-markdown mt-1" data-comment-body>{{ \App\Support\CommentMarkdown::toHtml($comment->body) }}</div>
                @endif
                @if($comment->media->isNotEmpty())
                    <div class="mt-2 flex flex-wrap gap-2" data-comment-media>
                        @foreach($comment->media as $file)
                            <div class="w-16">
                                <x-media.tile :file="$file" wire:key="comment-file-{{ $file->id }}" />
                            </div>
                        @endforeach
                    </div>
                @endif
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
