@props([
    'idPrefix' => 'approval',
    'mode' => 'wire',
    'showPasteHint' => false,
])

@php
    $isAlpine = $mode === 'alpine';
@endphp

<div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
    <div>
        <label class="ui-label" for="{{ $idPrefix }}-source">{{ __('Source') }}</label>
        <select
            id="{{ $idPrefix }}-source"
            @if($isAlpine) x-model="approval.source" @else wire:model="approvalSource" @endif
            class="ui-select">
            <option value="{{ \App\Domain\Delivery\Enums\ApprovalSource::CLIENT->value }}">{{ __('The client answered') }}</option>
            <option value="{{ \App\Domain\Delivery\Enums\ApprovalSource::MANAGER->value }}">{{ __('A manager approved for the client') }}</option>
        </select>
        @unless($isAlpine)
            @error('approvalSource') <span class="mt-1 block text-meta text-danger">{{ $message }}</span> @enderror
        @endunless
    </div>
    <div class="space-y-1.5 sm:pt-6">
        <label class="flex items-center gap-2 text-body text-ink-2 cursor-pointer">
            <input
                type="checkbox"
                @if($isAlpine) x-model="approval.measurementsConfirmed" @else wire:model="measurementsConfirmed" @endif
                class="rounded border-line">
            <span>{{ __('Measurements confirmed') }}</span>
        </label>
        <label class="flex items-center gap-2 text-body text-ink-2 cursor-pointer">
            <input
                type="checkbox"
                @if($isAlpine) x-model="approval.estimateApproved" @else wire:model="estimateApproved" @endif
                class="rounded border-line">
            <span>{{ __('Estimate approved') }}</span>
        </label>
    </div>
</div>
<div>
    <label class="ui-label" for="{{ $idPrefix }}-note">{{ __('Note') }}</label>
    <textarea
        id="{{ $idPrefix }}-note"
        rows="2"
        @if($isAlpine)
            x-model="approval.note"
            @keydown.enter.stop
            placeholder="{{ __('Optional note...') }}"
        @else
            wire:model="approvalNote"
            @if($showPasteHint) @paste="pasteApprovalFiles($event)" @endif
            placeholder="{{ __('Write a note or paste a supporting file...') }}"
        @endif
        class="ui-input"></textarea>
    @if($showPasteHint && ! $isAlpine)
        <div x-show="uploading !== ''" x-cloak class="mt-2 rounded-card border border-line px-3 py-2 text-body text-ink-2" role="status">
            <span x-text="uploading"></span> <span class="tabular-nums text-ink-3" x-text="progress + '%'"></span>
        </div>
        <p x-show="uploadError !== ''" x-cloak x-text="uploadError" class="mt-2 text-body text-danger" role="alert"></p>
    @endif
</div>
<div>
    <label class="ui-label" for="{{ $idPrefix }}-evidence">{{ __('Evidence (link or file name)') }}</label>
    <input
        id="{{ $idPrefix }}-evidence"
        type="text"
        @if($isAlpine) x-model="approval.evidence" @else wire:model="approvalEvidence" @endif
        class="ui-input">
</div>
