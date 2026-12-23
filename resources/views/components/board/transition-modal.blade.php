{{--
    Single global modal for resolving missing transition prerequisites (client approval, resolving a block,
    or resuming from hold) from any Livewire surface (BoardPage, DeliverablePanel, etc.).
--}}
<div
    x-data="{
        open: false,
        wireId: null,
        kind: null,
        deliverableId: null,
        targetStatus: null,
        sourceStatus: null,
        title: '',
        subtitle: '',
        note: '',
        noteError: '',
        needsReviewerApproval: false,
        approval: {
            source: @js(\App\Domain\Delivery\Enums\ApprovalSource::CLIENT->value),
            measurementsConfirmed: true,
            estimateApproved: true,
            note: '',
            evidence: '',
            plannedDate: '',
        },
        todayDate: @js(now()->toDateString()),
        tomorrowDate: @js(now()->addDay()->toDateString()),
        show(detail) {
            this.wireId = detail.wireId ?? null;
            this.kind = detail.kind;
            this.deliverableId = detail.deliverableId;
            this.targetStatus = detail.targetStatus ?? null;
            this.sourceStatus = detail.sourceStatus ?? null;
            this.title = detail.title ?? '';
            this.subtitle = detail.subtitle ?? '';
            this.note = '';
            this.noteError = '';
            this.needsReviewerApproval = Boolean(detail.needsReviewerApproval);
            this.approval = {
                source: @js(\App\Domain\Delivery\Enums\ApprovalSource::CLIENT->value),
                measurementsConfirmed: true,
                estimateApproved: true,
                note: '',
                evidence: '',
                plannedDate: '',
            };
            this.open = true;
            window.KudosModalStack?.register('board-transition-modal', this.$el, () => this.close());
            window.KudosModalStack?.bringToFront('board-transition-modal');
        },
        close() {
            this.open = false;
            this.kind = null;
            this.wireId = null;
            window.KudosModalStack?.unregister('board-transition-modal');
        },
        submit() {
            const target = this.wireId ? window.Livewire?.find(this.wireId) : null;
            if (! target) {
                this.close();
                return;
            }
            if (this.kind === 'client_approval') {
                target.call(
                    'recordClientApprovalAndMove',
                    this.deliverableId,
                    this.approval.source,
                    Boolean(this.approval.measurementsConfirmed),
                    Boolean(this.approval.estimateApproved),
                    this.approval.note,
                    this.approval.evidence,
                    this.approval.plannedDate
                );
            } else if (this.kind === 'resolve_and_move') {
                target.call('resolveAndMove', this.deliverableId, this.targetStatus, this.note);
            } else if (this.kind === 'resume_and_move') {
                target.call('resumeAndMove', this.deliverableId, this.targetStatus);
            } else if (this.kind === 'send_to_client') {
                target.call('sendToClientAndMove', this.deliverableId, this.note);
            } else if (this.kind === 'send_back_to_design') {
                if (this.note.trim() === '') {
                    this.noteError = @js(__('Please enter a reason before moving back to design.'));
                    return;
                }
                target.call('sendBackToDesign', this.deliverableId, this.note.trim());
            }
            this.close();
        },
    }"
    @board-transition-prompt.window="show($event.detail)"
    @keydown.window.escape="if (open && (window.KudosModalStack ? window.KudosModalStack.isTop('board-transition-modal') : true)) { $event.preventDefault(); close(); }"
    x-show="open"
    x-cloak
    style="display: none; z-index: 400;"
    class="fixed inset-0 flex items-center justify-center p-4"
    data-board-transition-modal>
    <div class="fixed inset-0 bg-black/40" @click="close()"></div>
    <form @submit.prevent="submit()" role="dialog" aria-modal="true" :aria-label="title"
          class="relative w-full max-w-md bg-surface border border-line rounded-card shadow-menu p-5 space-y-4">
        <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
                <h2 class="text-section font-semibold text-ink" x-text="title"></h2>
                <p x-show="subtitle !== ''" class="text-meta text-ink-3 truncate mt-0.5" x-text="subtitle"></p>
            </div>
            <button type="button" @click="close()" class="p-1 rounded-control text-ink-3 hover:text-ink hover:bg-sunken transition shrink-0" aria-label="{{ __('Close') }}">
                <x-lucide-x class="w-4 h-4" />
            </button>
        </div>

        <template x-if="kind === 'client_approval'">
            <div class="space-y-3">
                <p class="text-body text-ink-2">{{ __('Record the client approval to move this deliverable to the next step.') }}</p>
                <x-deliverables.client-approval-fields id-prefix="board-approval" mode="alpine" />
                <div class="space-y-1.5 pt-2 border-t border-line">
                    <label class="ui-label" for="board-approval-planned">{{ __('Planned date (optional)') }}</label>
                    <p class="text-meta text-ink-3">{{ __('Assign a planned date to the next task so it appears in the Weekly Planner.') }}</p>
                    <div class="flex flex-wrap items-center gap-1.5">
                        <button
                            type="button"
                            @click="approval.plannedDate = ''"
                            :aria-pressed="(approval.plannedDate === '').toString()"
                            :class="{ 'ui-btn-primary': approval.plannedDate === '', 'ui-btn-secondary': approval.plannedDate !== '' }"
                            class="ui-btn ui-btn-sm shrink-0">{{ __('No date') }}</button>
                        <button
                            type="button"
                            @click="approval.plannedDate = todayDate"
                            :aria-pressed="(approval.plannedDate === todayDate).toString()"
                            :class="{ 'ui-btn-primary': approval.plannedDate === todayDate, 'ui-btn-secondary': approval.plannedDate !== todayDate }"
                            class="ui-btn ui-btn-sm shrink-0">{{ __('Today') }}</button>
                        <button
                            type="button"
                            @click="approval.plannedDate = tomorrowDate"
                            :aria-pressed="(approval.plannedDate === tomorrowDate).toString()"
                            :class="{ 'ui-btn-primary': approval.plannedDate === tomorrowDate, 'ui-btn-secondary': approval.plannedDate !== tomorrowDate }"
                            class="ui-btn ui-btn-sm shrink-0">{{ __('Tomorrow') }}</button>
                        <input id="board-approval-planned" type="date" x-model="approval.plannedDate" class="ui-input min-w-0 flex-1">
                    </div>
                </div>
            </div>
        </template>

        <template x-if="kind === 'resolve_and_move'">
            <div class="space-y-3">
                <p class="text-body text-ink-2">{{ __('This deliverable is blocked. Resolve the block to move it forward.') }}</p>
                <div class="space-y-1">
                    <label class="ui-label" for="board-transition-note">{{ __('Resolution note (optional)') }}</label>
                    <textarea id="board-transition-note" x-model="note" rows="2" @keydown.enter.stop class="ui-input" placeholder="{{ __('How was the block resolved?') }}"></textarea>
                </div>
            </div>
        </template>

        <template x-if="kind === 'resume_and_move'">
            <p class="text-body text-ink-2">{{ __('This deliverable is on hold. Resume it to move it forward.') }}</p>
        </template>

        <template x-if="kind === 'send_to_client'">
            <div class="space-y-3">
                <p x-show="needsReviewerApproval" class="text-body text-ink-2">{{ __('Approve this deliverable as reviewer and send it to the client.') }}</p>
                <p x-show="!needsReviewerApproval" class="text-body text-ink-2">{{ __('Send this deliverable from internal review to the client.') }}</p>
                <div x-show="needsReviewerApproval" class="space-y-1">
                    <label class="ui-label" for="board-review-note">{{ __('Reviewer note (optional)') }}</label>
                    <textarea id="board-review-note" x-model="note" rows="2" @keydown.enter.stop class="ui-input" placeholder="{{ __('Optional note...') }}"></textarea>
                </div>
            </div>
        </template>

        <template x-if="kind === 'send_back_to_design'">
            <div class="space-y-3">
                <p x-show="sourceStatus === 'client_review'" class="text-body text-ink-2">{{ __('Log the changes requested by the client before moving back to design.') }}</p>
                <p x-show="sourceStatus !== 'client_review'" class="text-body text-ink-2">{{ __('Log why internal review is sending this deliverable back to design.') }}</p>
                <div class="space-y-1">
                    <label class="ui-label" for="board-send-back-note">{{ __('Requested changes / reason') }} *</label>
                    <textarea id="board-send-back-note" x-model="note" @input="noteError = ''" rows="3" @keydown.enter.stop required class="ui-input" placeholder="{{ __('Describe the requested changes...') }}"></textarea>
                    <p x-show="noteError !== ''" x-text="noteError" class="text-meta text-danger"></p>
                </div>
            </div>
        </template>

        <div class="flex justify-end gap-2 pt-1">
            <button type="button" class="ui-btn ui-btn-secondary" @click="close()">{{ __('Cancel') }}</button>
            <button type="submit" class="ui-btn ui-btn-primary">
                <span x-show="kind === 'client_approval'">{{ __('Record & move') }}</span>
                <span x-show="kind === 'resolve_and_move'">{{ __('Resolve & move') }}</span>
                <span x-show="kind === 'resume_and_move'">{{ __('Resume & move') }}</span>
                <span x-show="kind === 'send_to_client' && needsReviewerApproval">{{ __('Approve & send') }}</span>
                <span x-show="kind === 'send_to_client' && !needsReviewerApproval">{{ __('Send to client') }}</span>
                <span x-show="kind === 'send_back_to_design'">{{ __('Send back to design') }}</span>
            </button>
        </div>
    </form>
</div>
