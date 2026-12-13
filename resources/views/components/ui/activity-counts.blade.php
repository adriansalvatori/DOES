{{--
    Comment and attachment counts, each shown only when above zero. Plain ink: they say "there is something to read", not health.
    Usage: <x-ui.activity-counts :comments="$card->comments_count" :attachments="$card->attachments_count" />
--}}
@props(['comments' => 0, 'attachments' => 0])

@php
    $comments = (int) $comments;
    $attachments = (int) $attachments;
@endphp

@if($comments > 0 || $attachments > 0)
    <span {{ $attributes->class('inline-flex shrink-0 items-center gap-2 text-meta text-ink-3 tabular-nums') }} data-activity-counts>
        @if($comments > 0)
            @php($commentsLabel = trans_choice('{1} 1 comment|[2,*] :count comments', $comments))
            <span class="inline-flex items-center gap-0.5" title="{{ $commentsLabel }}" data-comments-count="{{ $comments }}">
                <x-lucide-message-square class="h-3.5 w-3.5" aria-hidden="true" />
                <span aria-hidden="true">{{ $comments }}</span>
                <span class="sr-only">{{ $commentsLabel }}</span>
            </span>
        @endif
        @if($attachments > 0)
            @php($attachmentsLabel = trans_choice('{1} 1 attachment|[2,*] :count attachments', $attachments))
            <span class="inline-flex items-center gap-0.5" title="{{ $attachmentsLabel }}" data-attachments-count="{{ $attachments }}">
                <x-lucide-paperclip class="h-3.5 w-3.5" aria-hidden="true" />
                <span aria-hidden="true">{{ $attachments }}</span>
                <span class="sr-only">{{ $attachmentsLabel }}</span>
            </span>
        @endif
    </span>
@endif
