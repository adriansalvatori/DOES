@php
    $page = $this->page;
    $workOrder = $page->workOrder;
    $clientName = \App\Support\TitleCase::from($workOrder->displayName());
    $locationName = \App\Support\TitleCase::from($workOrder->clientLocation?->name);
    $contactName = \App\Support\TitleCase::from($workOrder->contact?->name);
    $isPhased = $workOrder->phases->isNotEmpty();
    $reviewer = $this->reviewerName;
    $attachDeliverables = collect($page->groups)
        ->flatMap(fn ($group) => $group->deliverables)
        ->when($this->hidesBlocked, fn ($items) => $items->reject(fn ($each) => $each->openBlock !== null))
        ->values();
    $defaultAttachDeliverableId = $attachDeliverables->first()?->id ?? '';
@endphp
<div class="h-full flex flex-col gap-4 min-h-0 overflow-y-auto custom-vertical-scrollbar pb-6"
     x-data="{
        dialog: null,
        approve: { source: 'client', measurements: true, estimate: true, note: '' },
        receive: { method: '{{ $workOrder->fulfillment_method?->value ?? 'delivery' }}', date: '{{ now()->toDateString() }}', note: '' },
        piece: { name: '', size: '', material: '', quantity: '', phaseId: '', assigneeId: '{{ $workOrder->assignee_id ?? '' }}' },
        phase: { name: '', date: '' },
        attach: { deliverableId: '{{ $defaultAttachDeliverableId }}', uploading: '', progress: 0, error: '' },
        comment: { deliverableId: '{{ $defaultAttachDeliverableId }}', body: '', attachments: [], uploading: '', progress: 0, error: '', submitting: false },
        open(kind) { this.dialog = kind; },
        close() { this.dialog = null; },
        uploadToDrive(file, sessionUrl, onProgress) {
            return new Promise((resolve, reject) => {
                const request = new XMLHttpRequest();
                request.open('PUT', sessionUrl);
                request.setRequestHeader('Content-Type', file.type || 'application/octet-stream');
                request.upload.onprogress = (event) => onProgress(event.lengthComputable ? Math.round(event.loaded / event.total * 100) : 0);
                request.onload = () => {
                    try {
                        const id = JSON.parse(request.responseText).id;
                        request.status < 300 && id ? resolve(id) : reject(new Error('upload'));
                    } catch (error) {
                        reject(error);
                    }
                };
                request.onerror = () => reject(new Error('upload'));
                request.send(file);
            });
        },
        async uploadCommentImages(fileList) {
            const targetDeliverableId = Number(this.comment.deliverableId || '{{ $defaultAttachDeliverableId }}');
            if (! targetDeliverableId) { return; }
            this.comment.error = '';
            const timestamp = new Date().toISOString().replace(/[:.]/g, '-').slice(0, 19);
            for (const [index, rawFile] of Array.from(fileList || []).entries()) {
                if (rawFile.type && ! rawFile.type.startsWith('image/')) { continue; }
                const ext = ((rawFile.type || '').split('/')[1] || 'png').replace('jpeg', 'jpg');
                const isGeneric = ! rawFile.name || /^image\.(png|jpe?g|webp|gif)$/i.test(rawFile.name);
                const file = isGeneric
                    ? new File([rawFile], `comment-image_${timestamp}_${index + 1}.${ext}`, { type: rawFile.type || 'image/png' })
                    : rawFile;
                this.comment.uploading = file.name;
                this.comment.progress = 0;
                const session = await $wire.prepareUpload(targetDeliverableId, file.name, file.type || 'image/png', file.size);
                if (! session || ! session.url) {
                    this.comment.error = @js(__('The file could not be sent to Google Drive. Try again in a moment.'));
                    break;
                }
                try {
                    const driveFileId = await this.uploadToDrive(file, session.url, (pct) => { this.comment.progress = pct; });
                    this.comment.attachments.push({
                        driveFileId,
                        name: file.name,
                        previewUrl: URL.createObjectURL(file),
                    });
                } catch (error) {
                    this.comment.error = @js(__('The file could not be sent to Google Drive. Try again in a moment.'));
                    break;
                }
            }
            this.comment.uploading = '';
            this.comment.progress = 0;
        },
        async pasteCommentImages(event) {
            const clipboard = event.clipboardData || window.clipboardData;
            if (! clipboard) { return; }
            const images = [];
            for (const item of Array.from(clipboard.items || [])) {
                if (item.kind !== 'file' || ! (item.type || '').startsWith('image/')) { continue; }
                const file = item.getAsFile();
                if (file) { images.push(file); }
            }
            if (images.length === 0) { return; }
            event.preventDefault();
            await this.uploadCommentImages(images);
        },
        removeCommentAttachment(index) {
            const removed = this.comment.attachments.splice(index, 1)[0];
            if (removed?.previewUrl) { URL.revokeObjectURL(removed.previewUrl); }
        },
        clearCommentAttachments() {
            for (const item of this.comment.attachments || []) {
                if (item.previewUrl) { URL.revokeObjectURL(item.previewUrl); }
            }
            this.comment.attachments = [];
            this.comment.uploading = '';
            this.comment.progress = 0;
            this.comment.error = '';
        },
        async uploadFiles(input) {
            if (! this.attach.deliverableId) { return; }
            this.attach.error = '';
            for (const file of Array.from(input.files || [])) {
                this.attach.uploading = file.name;
                this.attach.progress = 0;
                const session = await $wire.prepareUpload(Number(this.attach.deliverableId), file.name, file.type || 'application/octet-stream', file.size);
                if (! session || ! session.url) {
                    this.attach.error = @js(__('The file could not be sent to Google Drive. Try again in a moment.'));
                    break;
                }
                try {
                    const driveFileId = await this.uploadToDrive(file, session.url, (pct) => { this.attach.progress = pct; });
                    await $wire.finishUpload(Number(this.attach.deliverableId), driveFileId);
                } catch (error) {
                    this.attach.error = @js(__('The file could not be sent to Google Drive. Try again in a moment.'));
                    break;
                }
            }
            this.attach.uploading = '';
            this.attach.progress = 0;
            input.value = '';
            if (! this.attach.error) { this.close(); }
        },
        editing: false,
        saving: false,
        original: {{ \Illuminate\Support\Js::from([
            'number' => $workOrder->number,
            'description' => $workOrder->description,
            'estimate_invoice_number' => $workOrder->estimate_invoice_number,
            'promised_date' => $workOrder->promised_date?->toDateString(),
            'fulfillment_method' => $workOrder->fulfillment_method?->value,
            'client_id' => $workOrder->client_id,
            'client_location_id' => $workOrder->client_location_id,
            'contact_id' => $workOrder->contact_id,
            'client_name' => $clientName,
            'location_name' => $locationName,
            'contact_name' => $contactName,
        ]) }},
        form: {},
        options: { locations: [], contacts: [] },
        clientSearch: '',
        clientResults: [],
        methodLabels: {{ \Illuminate\Support\Js::from(collect(\App\Domain\Delivery\Enums\FulfillmentMethod::cases())->mapWithKeys(fn ($method) => [$method->value => $method->label()])->all()) }},
        async startEdit() {
            this.form = { ...this.original };
            this.clientSearch = this.original.client_name ?? '';
            this.clientResults = [];
            this.options = await $wire.clientOptions(this.original.client_id);
            this.editing = true;
        },
        async searchClients() {
            this.clientResults = this.clientSearch.trim().length < 2 ? [] : await $wire.searchClients(this.clientSearch);
        },
        async pickClient(client) {
            this.form.client_id = client.id;
            this.form.client_name = client.name;
            this.form.client_location_id = null;
            this.form.contact_id = null;
            this.clientSearch = client.name;
            this.clientResults = [];
            this.options = await $wire.clientOptions(client.id);
        },
        optionName(list, id) { return (list.find(item => String(item.id) === String(id)) ?? {}).name ?? ''; },
        async save() {
            const fields = [
                { key: 'number', label: @js(__('WO number')), old: this.original.number, now: this.form.number },
                { key: 'description', label: @js(__('Description')), old: this.original.description, now: this.form.description },
                { key: 'client_id', label: @js(__('Company')), old: this.original.client_name, now: this.form.client_name },
                { key: 'client_location_id', label: @js(__('Location')), old: this.original.location_name, now: this.optionName(this.options.locations, this.form.client_location_id) },
                { key: 'contact_id', label: @js(__('Contact')), old: this.original.contact_name, now: this.optionName(this.options.contacts, this.form.contact_id) },
                { key: 'estimate_invoice_number', label: @js(__('Estimate / invoice')), old: this.original.estimate_invoice_number, now: this.form.estimate_invoice_number },
                { key: 'promised_date', label: @js(__('Promised date')), old: this.original.promised_date, now: this.form.promised_date },
                { key: 'fulfillment_method', label: @js(__('Fulfillment method')), old: this.methodLabels[this.original.fulfillment_method] ?? '', now: this.methodLabels[this.form.fulfillment_method] ?? '' },
            ];
            const changes = {};
            const confirmations = [];
            for (const field of fields) {
                if (String(this.form[field.key] ?? '') !== String(this.original[field.key] ?? '')) {
                    changes[field.key] = this.form[field.key] ?? null;
                    confirmations.push({ field: field.label, from: field.old ?? '', to: field.now ?? '' });
                }
            }
            if (confirmations.length === 0) { this.editing = false; return; }
            for (const confirmation of confirmations) {
                if (! await KudosConfirmChange(confirmation)) { return; }
            }
            this.saving = true;
            await $wire.saveDetails(changes);
            this.saving = false;
            this.editing = false;
        },
     }">
    <header class="shrink-0 flex flex-wrap items-center justify-between gap-3">
        <p class="text-body text-ink-3">{{ __('Work order') }}</p>
        <div class="flex flex-wrap items-center gap-2 shrink-0">
            <a href="{{ route('work-orders.index') }}" wire:navigate class="ui-btn ui-btn-ghost">{{ __('All work orders') }}</a>
            @if($this->canEdit)
                <button type="button" class="ui-btn ui-btn-secondary" x-on:click="startEdit()" x-show="! editing">{{ __('Edit details') }}</button>
            @endif
            @if($this->canLogReceipt)
                <button type="button" class="ui-btn ui-btn-secondary" x-on:click="open('receive')" @disabled($this->waitingForReceiptCount === 0)>{{ __('Confirm all received') }}</button>
            @endif
            <button type="button" class="ui-btn ui-btn-primary" x-on:click="open('approve')" @disabled($this->waitingForClientCount === 0)>{{ __('Approve all') }}</button>
        </div>
    </header>

    {{-- Record data: read view and manager edit form. --}}
    <section class="ui-card p-5 sm:p-6">
        <div class="grid gap-6 lg:grid-cols-12 lg:items-start lg:gap-8" x-show="! editing">
            {{-- Left: primary identity (WO, company name, description, contact). --}}
            <div class="min-w-0 space-y-4 lg:col-span-7">
                <div class="flex flex-wrap items-center gap-2.5">
                    <x-wo-badge :number="$workOrder->number" />
                    <x-orders.location :location="$locationName" />
                </div>
                <div class="space-y-1.5">
                    <h1 class="text-title font-semibold tracking-tight text-ink text-balance">{{ $clientName ?: __('No client') }}</h1>
                    <p class="text-body leading-relaxed text-ink-2" data-wo-description>{{ $workOrder->description ?: '—' }}</p>
                </div>
                <div class="pt-1">
                    <span class="ui-label">{{ __('Contact') }}</span>
                    <p class="text-body font-medium text-ink">{{ $contactName ?: '—' }}</p>
                </div>
            </div>

            {{-- Right: secondary metadata (estimate/invoice, fulfillment, promised date, created, portal). --}}
            <dl class="grid grid-cols-2 gap-x-8 gap-y-4 border-t border-line pt-5 lg:col-span-5 lg:border-l lg:border-t-0 lg:pl-8 lg:pt-0">
                <div>
                    <dt class="ui-label">{{ __('Estimate / invoice') }}</dt>
                    <dd class="text-body text-ink">{{ $workOrder->estimate_invoice_number ?: '—' }}</dd>
                </div>
                <div>
                    <dt class="ui-label">{{ __('Fulfillment method') }}</dt>
                    <dd class="text-body text-ink">{{ $workOrder->fulfillment_method?->label() ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="ui-label">{{ __('Promised date') }}</dt>
                    <dd class="text-body text-ink">
                        @if($isPhased)
                            <ul class="space-y-0.5">
                                @foreach($workOrder->phases as $phase)
                                    <li class="tabular-nums">{{ $phase->name }} · {{ $phase->promised_date?->translatedFormat('j M') ?? '—' }}</li>
                                @endforeach
                            </ul>
                        @else
                            <x-work-orders.promise :date="$workOrder->promised_date" :health="$page->health" />
                        @endif
                    </dd>
                </div>
                <div>
                    <dt class="ui-label">{{ __('Created') }}</dt>
                    <dd class="text-body text-ink tabular-nums">{{ $workOrder->created_at?->translatedFormat('j M Y') ?? '—' }}</dd>
                </div>
                @if($this->portalUrl)
                    <div>
                        <dt class="ui-label">{{ __('Client portal') }}</dt>
                        <dd class="flex flex-wrap items-center gap-2">
                            <a href="{{ $this->portalUrl }}" target="_blank" rel="noopener" class="text-body text-ink underline truncate">{{ __('Open client portal') }}</a>
                            <button type="button" class="ui-btn ui-btn-ghost ui-btn-sm" x-data="{ copied: false }"
                                x-on:click="navigator.clipboard.writeText(@js($this->portalUrl)); copied = true; setTimeout(() => copied = false, 2000)">
                                <span x-show="! copied">{{ __('Copy link') }}</span><span x-show="copied" x-cloak>{{ __('Copied') }}</span>
                            </button>
                        </dd>
                    </div>
                @endif
            </dl>
        </div>

        <form x-show="editing" x-cloak x-on:submit.prevent="save()" class="space-y-4" style="display: none;">
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <label class="block"><span class="ui-label">{{ __('WO number') }}</span><input type="text" x-model="form.number" class="ui-input"></label>
                <label class="block sm:col-span-2"><span class="ui-label">{{ __('Description') }}</span><input type="text" x-model="form.description" class="ui-input"></label>
                <div class="relative">
                    <label class="block"><span class="ui-label">{{ __('Company') }}</span>
                        <input type="text" x-model="clientSearch" x-on:input.debounce.300ms="searchClients()" class="ui-input" autocomplete="off" placeholder="{{ __('Search companies...') }}"></label>
                    <ul x-show="clientResults.length" x-cloak class="absolute z-20 mt-1 w-full rounded-control border border-line bg-surface shadow-panel">
                        <template x-for="client in clientResults" :key="client.id">
                            <li><button type="button" class="block w-full px-3 py-1.5 text-left text-body hover:bg-sunken" x-text="client.name" x-on:click="pickClient(client)"></button></li>
                        </template>
                    </ul>
                </div>
                <label class="block"><span class="ui-label">{{ __('Location') }}</span>
                    <select x-model="form.client_location_id" class="ui-select">
                        <option value="">{{ __('No location') }}</option>
                        <template x-for="location in options.locations" :key="location.id"><option :value="location.id" x-text="location.name" :selected="String(location.id) === String(form.client_location_id)"></option></template>
                    </select></label>
                <label class="block"><span class="ui-label">{{ __('Contact') }}</span>
                    <select x-model="form.contact_id" class="ui-select">
                        <option value="">{{ __('No contact') }}</option>
                        <template x-for="contact in options.contacts" :key="contact.id"><option :value="contact.id" x-text="contact.name" :selected="String(contact.id) === String(form.contact_id)"></option></template>
                    </select></label>
                <label class="block"><span class="ui-label">{{ __('Estimate / invoice') }}</span><input type="text" x-model="form.estimate_invoice_number" class="ui-input"></label>
                <label class="block"><span class="ui-label">{{ __('Fulfillment method') }}</span>
                    <select x-model="form.fulfillment_method" class="ui-select">
                        <option value="">{{ __('Not set') }}</option>
                        @foreach(\App\Domain\Delivery\Enums\FulfillmentMethod::cases() as $method)
                            <option value="{{ $method->value }}">{{ $method->label() }}</option>
                        @endforeach
                    </select></label>
                <label class="block"><span class="ui-label">{{ __('Promised date') }}</span><input type="date" x-model="form.promised_date" class="ui-input"></label>
            </div>
            <div class="flex justify-end gap-2">
                <button type="button" class="ui-btn ui-btn-ghost" x-on:click="editing = false">{{ __('Cancel') }}</button>
                <button type="submit" class="ui-btn ui-btn-primary" x-bind:disabled="saving">{{ __('Save changes') }}</button>
            </div>
        </form>
    </section>

    {{-- Roll-up meters. --}}
    <section class="grid gap-3 sm:grid-cols-2">
        @foreach([['label' => __('Approved by client'), 'value' => $page->approvedCount, 'bar' => 'bg-ink'], ['label' => __('Received'), 'value' => $page->receivedCount, 'bar' => 'bg-ok']] as $meter)
            @php
                $percent = $page->deliverablesCount > 0 ? round($meter['value'] / $page->deliverablesCount * 100) : 0;
            @endphp
            <div class="ui-card p-4">
                <div class="flex items-center justify-between text-body">
                    <span class="ui-label !mb-0">{{ $meter['label'] }}</span>
                    <span class="tabular-nums text-ink">{{ $meter['value'] }} / {{ $page->deliverablesCount }}</span>
                </div>
                <div class="mt-2 h-1.5 rounded-full bg-sunken" role="progressbar" aria-valuenow="{{ $meter['value'] }}" aria-valuemin="0" aria-valuemax="{{ $page->deliverablesCount }}" aria-label="{{ $meter['label'] }}">
                    <div class="h-1.5 rounded-full {{ $meter['bar'] }}" style="width: {{ $percent }}%"></div>
                </div>
            </div>
        @endforeach
    </section>

    {{-- Alerts. --}}
    @if($page->alerts->isNotEmpty())
        <section class="ui-card divide-y divide-line" aria-label="{{ __('Alerts') }}">
            @foreach($page->alerts as $alert)
                @php
                    $overdue = $alert->due_on !== null && $alert->due_on->lt(now()->startOfDay());
                @endphp
                <div class="flex flex-wrap items-center gap-3 px-4 py-2.5" wire:key="alert-{{ $alert->id }}">
                    <x-ui.tag :tone="$overdue ? 'danger' : 'warn'" icon="bell">{{ $alert->kind->label() }}</x-ui.tag>
                    @if($alert->due_on)<span class="text-meta text-ink-3 tabular-nums">{{ $alert->due_on->translatedFormat('j M') }}</span>@endif
                    <span class="flex-1"></span>
                    <button type="button" class="ui-btn ui-btn-secondary ui-btn-sm" wire:click="logFollowUp({{ $alert->id }})" wire:loading.attr="disabled">{{ __('Log follow-up') }}</button>
                </div>
            @endforeach
        </section>
    @endif

    @php
        $activity = $this->activityFeed;
    @endphp
    <div class="grid gap-4 lg:grid-cols-2 lg:items-start">
        {{-- Left: Deliverables (one section per phase or one implicit batch). --}}
        <div class="min-w-0 space-y-4">
            @if($isPhased || empty($page->groups))
                <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                    <h2 class="text-row font-semibold text-ink">{{ __('Deliverables') }}</h2>
                    <div class="flex flex-wrap items-center gap-2">
                        <button type="button" class="ui-btn ui-btn-secondary ui-btn-sm" x-on:click="open('phase')">{{ __('Add phase') }}</button>
                        <button type="button" class="ui-btn ui-btn-secondary ui-btn-sm" x-on:click="open('piece')">{{ __('Add deliverable') }}</button>
                    </div>
                </div>
            @endif
            @foreach($page->groups as $group)
        @php
            $phase = $group->phase;
            $readiness = $group->readiness;
            $canSend = $phase !== null || ! $isPhased;
            $shown = $this->hidesBlocked ? $group->deliverables->reject(fn ($each) => $each->openBlock !== null) : $group->deliverables;
            $leftBehind = $this->hidesBlocked ? $readiness->leftBehind->reject(fn ($each) => $each->openBlock !== null) : $readiness->leftBehind;
        @endphp
        <section class="ui-card" wire:key="group-{{ $phase?->id ?? 'batch' }}">
            <div class="flex flex-wrap items-center gap-2 border-b border-line px-4 py-2.5">
                <h2 class="text-row font-semibold text-ink">
                    @if($phase !== null){{ $phase->name }}@elseif($isPhased){{ __('Outside any phase') }}@else{{ __('Deliverables') }}@endif
                </h2>
                @if($phase?->promised_date)
                    <x-ui.tag class="tabular-nums">{{ __('Due :date', ['date' => $phase->promised_date->translatedFormat('j M')]) }}</x-ui.tag>
                @endif
                <span class="flex-1"></span>
                @if($canSend)
                    @unless($readiness->ready)
                        <span class="text-meta text-ink-3">
                            @if($readiness->total === 0){{ __('Nothing in internal review') }}@else{{ $reviewer }} {{ $readiness->approved }}/{{ $readiness->total }}@endif
                        </span>
                    @endunless
                    <button type="button" class="ui-btn ui-btn-secondary ui-btn-sm" wire:click="sendToClient({{ $phase?->id ?? 'null' }})" wire:loading.attr="disabled" @disabled(! $readiness->ready)>{{ __('Send to client') }}</button>
                @endif
                @if(! $isPhased && $loop->first)
                    <button type="button" class="ui-btn ui-btn-secondary ui-btn-sm" x-on:click="open('phase')">{{ __('Add phase') }}</button>
                    <button type="button" class="ui-btn ui-btn-secondary ui-btn-sm" x-on:click="open('piece')">{{ __('Add deliverable') }}</button>
                @endif
            </div>
            @if($shown->isEmpty())
                <p class="px-4 py-4 text-body text-ink-3">{{ __('No deliverables yet.') }}</p>
            @else
                <ul class="divide-y divide-line">
                    @foreach($shown as $deliverable)
                        @php
                            $status = $deliverable->status;
                            $statusTone = match (true) {
                                $status === \App\Domain\Delivery\Enums\DeliverableStatus::DONE => 'ok',
                                $status === \App\Domain\Delivery\Enums\DeliverableStatus::CLIENT_REVIEW => 'info',
                                default => 'neutral',
                            };
                        @endphp
                        <li class="flex flex-wrap items-center gap-x-4 gap-y-1 px-4 py-2.5 cursor-pointer hover:bg-sunken" wire:key="deliverable-{{ $deliverable->id }}"
                            role="button" tabindex="0"
                            x-on:click="$dispatch('open-deliverable', { deliverableId: {{ $deliverable->id }} })"
                            x-on:keydown.enter="$dispatch('open-deliverable', { deliverableId: {{ $deliverable->id }} })">
                            <span class="min-w-0 flex-1 basis-56 truncate text-body font-medium text-ink">{{ $deliverable->task_name }}</span>
                            <x-work-orders.stepper :status="$status" />
                            <span class="flex flex-wrap items-center gap-1.5 min-w-40">
                                <x-ui.tag :tone="$statusTone">{{ $status?->label() }}</x-ui.tag>
                                @if($deliverable->openBlock)<x-ui.tag tone="warn" icon="octagon-alert">{{ $deliverable->openBlock->reason?->label() ?? __('Blocked') }}</x-ui.tag>@endif
                                @if($deliverable->openHold)<x-ui.tag tone="warn" icon="pause">{{ __('On hold') }}</x-ui.tag>@endif
                                @if(\App\Application\Delivery\Data\BatchReadiness::hasReviewerApproval($deliverable))<x-ui.tag tone="ok" icon="check">{{ $reviewer }}</x-ui.tag>@endif
                                @foreach($deliverable->flag_codes ?? [] as $flag)
                                    <x-ui.tag :tone="$flag === \App\Domain\Delivery\Enums\DeliverableFlag::URGENT ? 'danger' : 'neutral'">{{ $flag->label() }}</x-ui.tag>
                                @endforeach
                            </span>
                            @if($this->canAssign && ! $status?->isClosed())
                                <div class="w-36 shrink-0" x-on:click.stop>
                                    <select class="ui-select" aria-label="{{ __('Designer') }}" data-deliverable-assignee="{{ $deliverable->id }}"
                                        x-on:change="$wire.assignDeliverable({{ $deliverable->id }}, $event.target.value ? Number($event.target.value) : null)">
                                        <option value="" @selected($deliverable->assignee_id === null)>{{ __('Unassigned') }}</option>
                                        @foreach($this->assignableUsers as $option)
                                            <option value="{{ $option->id }}" @selected($deliverable->assignee_id === $option->id)>{{ $option->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            @else
                                <x-ui.person :person="$deliverable->assignee" size="sm" />
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    @endforeach
        </div>

        {{-- Right: Chronological Attachments & Comments across all deliverables. --}}
        @php
            $downloadableFilesCount = $activity['files']->filter(fn ($file) => ! $file->isLink() && $file->drive_file_id)->count();
        @endphp
        <section class="ui-card min-w-0" aria-label="{{ __('Attachments & Comments') }}">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line px-4 py-2.5">
                <div class="flex flex-wrap items-center gap-2.5">
                    <h2 class="text-row font-semibold text-ink">{{ __('Attachments & Comments') }}</h2>
                    <x-ui.activity-counts :comments="$activity['commentsCount']" :attachments="$activity['attachmentsCount']" />
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <button type="button" class="ui-btn ui-btn-secondary ui-btn-sm" x-on:click="open('attach')" @disabled($attachDeliverables->isEmpty())>
                        <x-lucide-paperclip class="h-3.5 w-3.5" aria-hidden="true" />
                        <span>{{ __('Attach file') }}</span>
                    </button>
                    <a href="{{ route('work-orders.attachments.download', $workOrder) }}"
                       @if($downloadableFilesCount === 0) aria-disabled="true" tabindex="-1" onclick="return false;" @endif
                       @class(['ui-btn ui-btn-secondary ui-btn-sm', 'pointer-events-none opacity-45' => $downloadableFilesCount === 0])>
                        <x-lucide-download class="h-3.5 w-3.5" aria-hidden="true" />
                        <span>{{ __('Download all') }}</span>
                    </a>
                </div>
            </div>
            @if($attachDeliverables->isNotEmpty())
                <form class="border-b border-line px-4 py-3 space-y-2"
                      data-work-order-comment-form
                      x-on:submit.prevent="
                          const targetDeliverableId = Number(comment.deliverableId || '{{ $defaultAttachDeliverableId }}');
                          if (comment.submitting || comment.uploading !== '' || (comment.body.trim() === '' && comment.attachments.length === 0) || ! targetDeliverableId) { return; }
                          comment.submitting = true;
                          $wire.addComment(targetDeliverableId, comment.body, comment.attachments.map((item) => item.driveFileId))
                              .then((posted) => { if (posted) { comment.body = ''; clearCommentAttachments(); } })
                              .finally(() => { comment.submitting = false; });
                      ">
                    <label class="sr-only" for="wo-comment-body">{{ __('Write a comment') }}</label>
                    <textarea id="wo-comment-body"
                              x-model="comment.body"
                              rows="2"
                              maxlength="{{ \App\Application\Delivery\Actions\AddComment::MAX_LENGTH }}"
                              class="ui-input"
                              placeholder="{{ __('Write a comment') }}"
                              @paste="pasteCommentImages($event)"></textarea>
                    <div x-show="comment.attachments.length > 0" x-cloak class="flex flex-wrap gap-2" data-work-order-comment-pending-images>
                        <template x-for="(item, index) in comment.attachments" :key="item.driveFileId">
                            <div class="relative h-16 w-16 overflow-hidden rounded-control border border-line bg-sunken">
                                <img :src="item.previewUrl" :alt="item.name" class="h-full w-full object-cover">
                                <button type="button" @click="removeCommentAttachment(index)" class="absolute right-0.5 top-0.5 flex h-5 w-5 items-center justify-center rounded-full bg-stone-950/75 text-white transition hover:bg-stone-950" aria-label="{{ __('Remove image') }}" title="{{ __('Remove image') }}">
                                    <x-lucide-x class="h-3 w-3" aria-hidden="true" />
                                </button>
                            </div>
                        </template>
                    </div>
                    <div x-show="comment.uploading !== ''" x-cloak class="rounded-card border border-line px-3 py-1.5 text-meta text-ink-2" role="status">
                        <span x-text="comment.uploading"></span> <span class="tabular-nums text-ink-3" x-text="comment.progress + '%'"></span>
                    </div>
                    <p x-show="comment.error !== ''" x-cloak x-text="comment.error" class="text-meta text-danger" role="alert"></p>
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex flex-wrap items-center gap-2">
                            <label class="ui-btn ui-btn-ghost ui-btn-sm cursor-pointer">
                                <x-lucide-image class="h-3.5 w-3.5" aria-hidden="true" />
                                <span>{{ __('Attach image') }}</span>
                                <input type="file" accept="image/*" multiple class="sr-only" data-work-order-comment-image-input @change="uploadCommentImages($event.target.files); $event.target.value = ''" :disabled="comment.uploading !== ''">
                            </label>
                            @if($attachDeliverables->count() > 1)
                                <label class="flex items-center gap-2 text-meta text-ink-3">
                                    <span>{{ __('Deliverable') }}</span>
                                    <select x-model="comment.deliverableId" class="ui-select !h-7 !w-auto max-w-[16rem] text-meta">
                                        @foreach($attachDeliverables as $option)
                                            <option value="{{ $option->id }}">{{ $option->task_name }}</option>
                                        @endforeach
                                    </select>
                                </label>
                            @endif
                        </div>
                        <button type="submit"
                                class="ui-btn ui-btn-primary ui-btn-sm"
                                x-bind:disabled="comment.submitting || comment.uploading !== '' || (comment.body.trim() === '' && comment.attachments.length === 0) || ! (comment.deliverableId || '{{ $defaultAttachDeliverableId }}')">
                            {{ __('Post comment') }}
                        </button>
                    </div>
                </form>
            @endif
            @if($activity['items']->isEmpty())
                <p class="px-4 py-4 text-body text-ink-3">{{ __('No attachments or comments yet.') }}</p>
            @else
                <ul class="divide-y divide-line">
                    @foreach($activity['items'] as $item)
                        <li class="px-4 py-3" wire:key="activity-{{ $item['kind'] }}-{{ $item['id'] }}">
                            @if($item['kind'] === 'comment')
                                @php($comment = $item['model'])
                                <div class="flex flex-wrap items-center justify-between gap-2 text-meta text-ink-3">
                                    <div class="flex min-w-0 flex-wrap items-center gap-2">
                                        <button type="button"
                                            class="max-w-[14rem] truncate rounded-control bg-sunken px-1.5 py-0.5 text-meta font-medium text-ink-2 transition hover:text-ink"
                                            x-on:click="$dispatch('open-deliverable', { deliverableId: {{ $item['deliverableId'] }} })">
                                            {{ $item['deliverableName'] }}
                                        </button>
                                        <span class="font-medium text-ink-2">{{ $comment->display_author_name }}</span>
                                    </div>
                                    <span class="tabular-nums">{{ $comment->created_at?->translatedFormat('j M Y, H:i') }}</span>
                                </div>
                                @if(trim((string) $comment->body) !== '')
                                    <div class="ui-markdown mt-1.5 text-body text-ink" data-comment-body>{{ \App\Support\CommentMarkdown::toHtml($comment->body) }}</div>
                                @endif
                                @if($comment->media->isNotEmpty())
                                    <div class="mt-2 flex flex-wrap gap-2" data-comment-media>
                                        @foreach($comment->media as $file)
                                            <div class="w-16">
                                                <x-media.tile :file="$file" wire:key="wo-comment-file-{{ $file->id }}" />
                                            </div>
                                        @endforeach
                                    </div>
                                @endif
                            @else
                                <div class="flex flex-wrap items-center justify-between gap-2 text-meta text-ink-3">
                                    <div class="flex min-w-0 flex-wrap items-center gap-2">
                                        <button type="button"
                                            class="max-w-[14rem] truncate rounded-control bg-sunken px-1.5 py-0.5 text-meta font-medium text-ink-2 transition hover:text-ink"
                                            x-on:click="$dispatch('open-deliverable', { deliverableId: {{ $item['deliverableId'] }} })">
                                            {{ $item['deliverableName'] }}
                                        </button>
                                        <span class="tabular-nums">{{ trans_choice(':count file|:count files', $item['files']->count(), ['count' => $item['files']->count()]) }}</span>
                                    </div>
                                    <span class="tabular-nums">{{ $item['lastAt']?->translatedFormat('j M Y, H:i') }}</span>
                                </div>
                                <div class="mt-2.5 grid grid-cols-4 gap-2.5 sm:grid-cols-5">
                                    @foreach($item['files'] as $file)
                                        <x-media.tile :file="$file" caption wire:key="activity-file-{{ $file->id }}" />
                                    @endforeach
                                </div>
                            @endif
                        </li>
                    @endforeach
                </ul>
                <x-media.viewer :files="$activity['files']" />
            @endif
        </section>
    </div>

    {{-- One shared dialog for every action. --}}
    <div x-show="dialog" x-cloak style="display: none;" x-on:keydown.escape.window="close()" class="fixed inset-0 z-[500] flex items-center justify-center bg-black/40 p-4">
        <div class="w-full max-w-md space-y-3 rounded-panel border border-line bg-surface p-5 shadow-panel" x-on:click.outside="close()">
            <template x-if="dialog === 'approve'">
                <div class="space-y-3">
                    <h3 class="text-row font-semibold text-ink">{{ __('Approve all') }}</h3>
                    <p class="text-meta text-ink-3">{{ trans_choice(':count deliverable is waiting for the client.|:count deliverables are waiting for the client.', $this->waitingForClientCount, ['count' => $this->waitingForClientCount]) }}</p>
                    <label class="block"><span class="ui-label">{{ __('Approved by') }}</span>
                        <select x-model="approve.source" class="ui-select">
                            <option value="client">{{ \App\Domain\Delivery\Enums\ApprovalSource::CLIENT->label() }}</option>
                            <option value="manager">{{ \App\Domain\Delivery\Enums\ApprovalSource::MANAGER->label() }}</option>
                        </select></label>
                    <label class="flex items-center gap-2 text-body"><input type="checkbox" x-model="approve.measurements"> {{ __('Measurements confirmed') }}</label>
                    <label class="flex items-center gap-2 text-body"><input type="checkbox" x-model="approve.estimate"> {{ __('Estimate approved') }}</label>
                    <textarea x-model="approve.note" rows="2" class="ui-input" placeholder="{{ __('Note (optional)') }}"></textarea>
                    <div class="flex justify-end gap-2">
                        <button type="button" class="ui-btn ui-btn-ghost" x-on:click="close()">{{ __('Cancel') }}</button>
                        <button type="button" class="ui-btn ui-btn-primary" x-on:click="$wire.approveAll(approve.source, approve.measurements, approve.estimate, approve.note).then(() => close())">{{ __('Approve all') }}</button>
                    </div>
                </div>
            </template>
            @if($this->canLogReceipt)
            <template x-if="dialog === 'receive'">
                <div class="space-y-3">
                    <h3 class="text-row font-semibold text-ink">{{ __('Confirm all received') }}</h3>
                    <p class="text-meta text-ink-3">{{ trans_choice(':count deliverable is waiting to be received.|:count deliverables are waiting to be received.', $this->waitingForReceiptCount, ['count' => $this->waitingForReceiptCount]) }}</p>
                    <label class="block"><span class="ui-label">{{ __('Fulfillment method') }}</span>
                        <select x-model="receive.method" class="ui-select">
                            @foreach(\App\Domain\Delivery\Enums\FulfillmentMethod::cases() as $method)
                                <option value="{{ $method->value }}">{{ $method->label() }}</option>
                            @endforeach
                        </select></label>
                    <label class="block"><span class="ui-label">{{ __('Received on') }}</span><input type="date" x-model="receive.date" class="ui-input"></label>
                    <textarea x-model="receive.note" rows="2" class="ui-input" placeholder="{{ __('Note (optional)') }}"></textarea>
                    <div class="flex justify-end gap-2">
                        <button type="button" class="ui-btn ui-btn-ghost" x-on:click="close()">{{ __('Cancel') }}</button>
                        <button type="button" class="ui-btn ui-btn-primary" x-on:click="$wire.confirmAllReceived(receive.method, receive.date, receive.note).then(() => close())">{{ __('Confirm all received') }}</button>
                    </div>
                </div>
            </template>
            @endif
            <template x-if="dialog === 'piece'">
                <div class="space-y-3">
                    <h3 class="text-row font-semibold text-ink">{{ __('Add deliverable') }}</h3>
                    <label class="block"><span class="ui-label">{{ __('Name') }}</span><input type="text" x-model="piece.name" class="ui-input"></label>
                    <div class="grid grid-cols-3 gap-2">
                        <label class="block"><span class="ui-label">{{ __('Size') }}</span><input type="text" x-model="piece.size" class="ui-input"></label>
                        <label class="block"><span class="ui-label">{{ __('Material') }}</span><input type="text" x-model="piece.material" class="ui-input"></label>
                        <label class="block"><span class="ui-label">{{ __('Quantity') }}</span><input type="number" min="1" x-model="piece.quantity" class="ui-input"></label>
                    </div>
                    @if($isPhased)
                        <label class="block"><span class="ui-label">{{ __('Phase') }}</span>
                            <select x-model="piece.phaseId" class="ui-select">
                                <option value="">{{ __('No phase') }}</option>
                                @foreach($workOrder->phases as $phase)<option value="{{ $phase->id }}">{{ $phase->name }}</option>@endforeach
                            </select></label>
                    @endif
                    <label class="block"><span class="ui-label">{{ __('Designer') }}</span>
                        <select x-model="piece.assigneeId" class="ui-select">
                            <option value="">{{ __('Unassigned') }}</option>
                            @foreach($this->assignableUsers as $option)<option value="{{ $option->id }}">{{ $option->name }}</option>@endforeach
                        </select></label>
                    <div class="flex justify-end gap-2">
                        <button type="button" class="ui-btn ui-btn-ghost" x-on:click="close()">{{ __('Cancel') }}</button>
                        <button type="button" class="ui-btn ui-btn-primary" x-bind:disabled="piece.name.trim() === ''"
                            x-on:click="$wire.addDeliverable(piece.name, piece.size, piece.material, piece.quantity ? Number(piece.quantity) : null, piece.phaseId ? Number(piece.phaseId) : null, piece.assigneeId ? Number(piece.assigneeId) : null).then(() => { piece = { name: '', size: '', material: '', quantity: '', phaseId: '', assigneeId: '{{ $workOrder->assignee_id ?? '' }}' }; close(); })">{{ __('Add deliverable') }}</button>
                    </div>
                </div>
            </template>
            <template x-if="dialog === 'phase'">
                <div class="space-y-3">
                    <h3 class="text-row font-semibold text-ink">{{ __('Add phase') }}</h3>
                    <label class="block"><span class="ui-label">{{ __('Name') }}</span><input type="text" x-model="phase.name" class="ui-input" placeholder="{{ __('e.g. Phase 2 · Catering') }}"></label>
                    <label class="block"><span class="ui-label">{{ __('Promised date') }}</span><input type="date" x-model="phase.date" class="ui-input"></label>
                    <div class="flex justify-end gap-2">
                        <button type="button" class="ui-btn ui-btn-ghost" x-on:click="close()">{{ __('Cancel') }}</button>
                        <button type="button" class="ui-btn ui-btn-primary" x-bind:disabled="phase.name.trim() === ''"
                            x-on:click="$wire.addPhase(phase.name, phase.date).then(() => { phase = { name: '', date: '' }; close(); })">{{ __('Add phase') }}</button>
                    </div>
                </div>
            </template>
            <template x-if="dialog === 'attach'">
                <div class="space-y-3">
                    <h3 class="text-row font-semibold text-ink">{{ __('Attach file') }}</h3>
                    <label class="block"><span class="ui-label">{{ __('Deliverable') }}</span>
                        <select x-model="attach.deliverableId" class="ui-select">
                            @foreach($attachDeliverables as $option)
                                <option value="{{ $option->id }}">{{ $option->task_name }}</option>
                            @endforeach
                        </select></label>
                    <div>
                        <label class="ui-btn ui-btn-secondary w-full justify-center cursor-pointer" :class="{ 'opacity-60 pointer-events-none': attach.uploading !== '' || ! attach.deliverableId }">
                            <x-lucide-paperclip class="h-4 w-4" aria-hidden="true" />
                            <span>{{ __('Attach file') }}</span>
                            <input type="file" multiple class="sr-only" @change="uploadFiles($event.target)" :disabled="attach.uploading !== '' || ! attach.deliverableId">
                        </label>
                    </div>
                    <div x-show="attach.uploading !== ''" x-cloak class="rounded-card border border-line px-3 py-2 text-body text-ink-2" role="status">
                        <span x-text="attach.uploading"></span> <span class="tabular-nums text-ink-3" x-text="attach.progress + '%'"></span>
                    </div>
                    <p x-show="attach.error !== ''" x-cloak x-text="attach.error" class="text-body text-danger" role="alert"></p>
                    <div class="flex justify-end gap-2">
                        <button type="button" class="ui-btn ui-btn-ghost" x-on:click="close()">{{ __('Close') }}</button>
                    </div>
                </div>
            </template>
        </div>
    </div>
</div>
