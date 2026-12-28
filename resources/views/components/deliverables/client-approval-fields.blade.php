{{--
    The client's answer to a proof: who answered, what is confirmed, a note and the evidence. Files pasted into the note
    go to the deliverable's Drive folder and their names land in Evidence.
    Usage: inside <x-board.transition-modal>, which owns `approval`, `uploading`, `progress` and `pasteEvidence`.
--}}
@props(['idPrefix' => 'approval'])

<div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
    <div>
        <label class="ui-label" for="{{ $idPrefix }}-source">{{ __('Source') }}</label>
        <select id="{{ $idPrefix }}-source" x-model="approval.source" class="ui-select">
            <option value="{{ \App\Domain\Delivery\Enums\ApprovalSource::CLIENT->value }}">{{ __('The client answered') }}</option>
            <option value="{{ \App\Domain\Delivery\Enums\ApprovalSource::MANAGER->value }}">{{ __('A manager approved for the client') }}</option>
        </select>
    </div>
    <div class="space-y-1.5 sm:pt-6">
        <label class="flex items-center gap-2 text-body text-ink-2 cursor-pointer">
            <input type="checkbox" x-model="approval.measurementsConfirmed" class="rounded border-line">
            <span>{{ __('Measurements confirmed') }}</span>
        </label>
        <label class="flex items-center gap-2 text-body text-ink-2 cursor-pointer">
            <input type="checkbox" x-model="approval.estimateApproved" class="rounded border-line">
            <span>{{ __('Estimate approved') }}</span>
        </label>
    </div>
</div>
<div>
    <label class="ui-label" for="{{ $idPrefix }}-note">{{ __('Note') }}</label>
    <textarea id="{{ $idPrefix }}-note" rows="2" maxlength="1000" x-model="approval.note" @keydown.enter.stop @paste="pasteEvidence($event)"
              placeholder="{{ __('Write a note or paste a supporting file...') }}" class="ui-input"></textarea>
    <div x-show="uploading !== ''" x-cloak class="mt-2 rounded-card border border-line px-3 py-2 text-body text-ink-2" role="status">
        <span class="break-all" x-text="uploading"></span> <span class="tabular-nums text-ink-3" x-text="progress + '%'"></span>
    </div>
</div>
<div>
    <label class="ui-label" for="{{ $idPrefix }}-evidence">{{ __('Evidence (link or file name)') }}</label>
    <input id="{{ $idPrefix }}-evidence" type="text" maxlength="500" x-model="approval.evidence" class="ui-input">
</div>
