{{--
    One Overview line: plain markup, no Alpine component of its own. The page's overviewGrid controller handles every
    input and button through data attributes, and swaps the line for the fresh HTML each save returns.
    Variables: $row (OverviewRow), $installationTypes (list of name / kind / style).
--}}
@php
    $workOrder = $row->workOrder;
    $id = $workOrder->id;
    $client = \App\Support\TitleCase::from($workOrder->displayName() ?: $row->deliverables->first()?->company_name);
    $location = \App\Support\TitleCase::from($workOrder->clientLocation?->name);
    $name = $workOrder->description ?: ($row->deliverables->first()?->task_name ?? '');
    $installed = $workOrder->installation_types ?? [];
    $styles = collect($installationTypes)->keyBy(fn (array $type): string => mb_strtoupper($type['name']));
    $kindOrder = ['fulfillment' => 0, 'producer' => 1, 'heads_up' => 2];
    $pills = collect($installed)->sortBy(fn (string $tag): int => $kindOrder[$styles[mb_strtoupper($tag)]['kind'] ?? ''] ?? 3)->values();
    $hasOpenWork = $row->deliverables->contains(fn ($deliverable): bool => ! $deliverable->status?->isClosed());
    $byStatus = $row->deliverables->groupBy(fn ($deliverable): string => ($deliverable->status ?? \App\Domain\Delivery\Enums\DeliverableStatus::INTAKE)->value);
    $stage = match ($row->stage) {
        'production' => 'is-production',
        'done' => 'is-done',
        'not_done' => 'is-not-done',
        default => '',
    };
    $overdue = $row->health === \App\Application\Delivery\Data\PromiseHealth::OVERDUE;
    $input = fn (string $field, ?string $value, array $options = []): array => ['field' => $field, 'value' => $value, ...$options];
@endphp
<tr class="is-line {{ $stage }}" data-wo="{{ $id }}" wire:key="wo-{{ $id }}">
    <td class="ov-c-toggle" data-col="toggle">
        <button type="button" data-action="expand" class="flex h-6 w-6 items-center justify-center rounded text-current opacity-60 hover:bg-black/5 hover:opacity-100" aria-label="{{ __('Show deliverables') }}" tabindex="-1">
            <x-lucide-chevron-right class="ov-chevron h-3.5 w-3.5 transition-transform" />
        </button>
    </td>
    <td class="ov-c-processed relative" data-col="processed">@include('livewire.overview-page.partials.input', $input('production_processed_at', $row->processedAt, ['kind' => 'date', 'varies' => $row->varies('production_processed_at')]))</td>
    <td @class(['ov-c-due relative', 'has-due' => $workOrder->promised_date !== null]) data-col="due" @if($overdue) title="{{ __('Overdue') }}" @endif>@include('livewire.overview-page.partials.input', $input('promised_date', $workOrder->promised_date?->toDateString(), ['kind' => 'date']))</td>
    <td class="ov-c-number" data-col="number">@include('livewire.overview-page.partials.input', $input('number', $workOrder->number, ['confirm' => __('WO #'), 'class' => 'is-wo', 'placeholder' => '+ '.__('WO')]))</td>
    <td class="ov-c-client" data-col="client">
        <a href="{{ route('work-orders.show', $workOrder) }}" wire:navigate class="flex min-w-0 items-center gap-1.5 rounded px-1 hover:underline" title="{{ __('Open work order') }}: {{ $client }}">
            <span class="truncate font-semibold">{{ $client ?: '—' }}</span>
            @if(filled($location))
                <x-orders.location :location="$location" class="min-w-0 shrink truncate text-[11px]!" />
            @endif
        </a>
    </td>
    <td class="ov-c-name" data-col="name">@include('livewire.overview-page.partials.input', $input('description', $workOrder->description, ['placeholder' => $name, 'class' => 'placeholder:text-current']))</td>
    <td class="ov-c-designer" data-col="designer">
        @if($hasOpenWork)
            <button type="button" class="ui-cell-button" data-action="designer" title="{{ __('Change designer') }}">
                <span class="truncate">{{ $row->designers !== [] ? implode(', ', array_map(fn (string $person): string => \Illuminate\Support\Str::before($person, ' '), $row->designers)) : '' }}</span>
                @if($row->designers === [])<span class="opacity-50">{{ __('Unassigned') }}</span>@endif
            </button>
        @else
            <span class="block truncate px-1 opacity-70">{{ implode(', ', array_map(fn (string $person): string => \Illuminate\Support\Str::before($person, ' '), $row->designers)) ?: '—' }}</span>
        @endif
    </td>
    <td class="ov-c-production_note relative" data-col="production_note">@include('livewire.overview-page.partials.input', $input('production_note', $row->productionNote, ['varies' => $row->varies('production_note')]))</td>
    <td class="ov-c-estimate" data-col="estimate">
        <div class="flex min-w-0 items-center gap-0.5">
            <span class="shrink-0 text-[10px] font-bold opacity-50" title="{{ $row->reviewStatus ? __('Invoice') : __('Estimate') }}">{{ $row->reviewStatus ? 'INV' : 'EST' }}</span>
            <div class="min-w-0 flex-1">@include('livewire.overview-page.partials.input', $input('estimate_invoice_number', $workOrder->estimate_invoice_number, ['confirm' => __('Estimate / Invoice')]))</div>
            <button type="button" data-action="review" data-value="{{ $row->reviewStatus }}"
                    @class(['inline-flex h-5 shrink-0 items-center gap-0.5 rounded px-1 text-[10px] font-bold', 'bg-ok-soft text-ok-ink' => $row->reviewStatus, 'opacity-40 hover:bg-black/5 hover:opacity-100' => ! $row->reviewStatus])
                    title="{{ $row->reviewStatus ? __('Reviewed by :name', ['name' => $row->reviewStatus === 'CAMILA' ? 'Camila' : 'CS']) : __('Not reviewed') }}">
                <x-lucide-check class="h-3 w-3" aria-hidden="true" />@if($row->reviewStatus){{ $row->reviewStatus === 'CAMILA' ? 'Camila' : 'CS' }}@endif
            </button>
        </div>
    </td>
    <td class="ov-c-email relative" data-col="email">@include('livewire.overview-page.partials.input', $input('email_date', $row->emailDate, ['kind' => 'date', 'varies' => $row->varies('email_date')]))</td>
    <td class="ov-c-installation" data-col="installation">
        <button type="button" class="ui-cell-button" data-action="installation" data-value="{{ json_encode(array_values($installed)) }}" title="{{ implode(' · ', $installed) ?: __('Installation') }}">
            @forelse($pills->take(3) as $tag)
                <span class="ui-pill" style="{{ $styles[mb_strtoupper($tag)]['style'] ?? '' }}">{{ $tag }}</span>
            @empty
                <span class="opacity-40">{{ __('No info') }}</span>
            @endforelse
            @if($pills->count() > 3)<span class="text-[10px] opacity-60">+{{ $pills->count() - 3 }}</span>@endif
        </button>
    </td>
    <td class="ov-c-checked text-center" data-col="checked" @if($row->varies('overview_checked')) title="{{ __('Only some deliverables are checked.') }}" @endif>
        <input type="checkbox" class="rounded border-line-strong" data-field="overview_checked" aria-label="{{ __('Checked') }}" @checked($row->checked) @if($row->varies('overview_checked')) data-indeterminate="1" @endif>
    </td>
    <td class="ov-c-delivery_note relative" data-col="delivery_note">@include('livewire.overview-page.partials.input', $input('delivery_note', $row->deliveryNote, ['varies' => $row->varies('delivery_note')]))</td>
    <td class="ov-c-status" data-col="status">
        <div class="flex min-w-0 items-center gap-1 overflow-hidden">
            @foreach($row->flags as $flag)
                <x-ui.tag :tone="$flag === \App\Domain\Delivery\Enums\DeliverableFlag::URGENT ? 'danger' : 'neutral'">{{ $flag->label() }}</x-ui.tag>
            @endforeach
            @foreach($byStatus as $status => $deliverables)
                @php $single = $deliverables->count() === 1 ? $deliverables->first() : null; @endphp
                <button type="button" class="shrink-0 rounded hover:ring-1 hover:ring-black/20"
                        @if($single) data-action="open-deliverable" data-deliverable="{{ $single->id }}" title="{{ __('Open deliverable') }}" @else data-action="expand" title="{{ __('Show deliverables') }}" @endif>
                    <x-ui.tag>{{ \App\Domain\Delivery\Enums\DeliverableStatus::from($status)->label() }}@if(! $single) {{ $deliverables->count() }}@endif</x-ui.tag>
                </button>
            @endforeach
        </div>
    </td>
</tr>
