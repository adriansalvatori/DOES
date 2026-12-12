{{--
    The accordion under an Overview line: its deliverables, rendered only when the line is opened.
    Variables: $row (OverviewRow).
--}}
@php($id = $row->workOrder->id)
<tr class="is-detail" data-detail-for="{{ $id }}" data-wo="{{ $id }}">
    <td colspan="{{ count(\App\Livewire\Overview\OverviewPage::COLUMNS) }}" class="h-auto! p-0!">
        <div class="sticky left-0 max-w-[calc(100vw-18rem)] px-2 py-2">
            @if($row->deliverables->isEmpty())
                <p class="px-1 text-meta text-ink-3">{{ __('No deliverables yet.') }}</p>
            @else
                <table class="w-full table-fixed text-meta">
                    <thead>
                        <tr class="text-left text-ink-3">
                            <th class="w-56 px-1 py-1 font-medium">{{ __('Deliverable') }}</th>
                            <th class="w-40 px-1 py-1 font-medium">{{ __('Status') }}</th>
                            <th class="w-32 px-1 py-1 font-medium">{{ __('Designer') }}</th>
                            <th class="w-52 px-1 py-1 font-medium">{{ __('Prod./inst. note') }}</th>
                            <th class="w-52 px-1 py-1 font-medium">{{ __('Delivery') }}</th>
                            <th class="w-20 px-1 py-1 font-medium">{{ __('Size') }}</th>
                            <th class="w-28 px-1 py-1 font-medium">{{ __('Material') }}</th>
                            <th class="w-16 px-1 py-1 text-right font-medium">{{ __('Quantity') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach($row->deliverables as $deliverable)
                            <tr>
                                <td class="truncate px-1 py-0.5">
                                    <button type="button" class="block max-w-full truncate text-left font-medium text-ink hover:underline" data-action="open-deliverable" data-deliverable="{{ $deliverable->id }}">{{ $deliverable->task_name ?: '—' }}</button>
                                </td>
                                <td class="px-1 py-0.5">
                                    <span class="inline-flex flex-nowrap gap-1">
                                        <x-ui.tag>{{ ($deliverable->status ?? \App\Domain\Delivery\Enums\DeliverableStatus::INTAKE)->label() }}</x-ui.tag>
                                        @if($deliverable->openBlock)<x-ui.tag tone="warn">{{ __('Blocked') }}</x-ui.tag>@endif
                                        @if($deliverable->openHold)<x-ui.tag tone="info">{{ __('On hold') }}</x-ui.tag>@endif
                                    </span>
                                </td>
                                <td class="px-1 py-0.5">
                                    @if($deliverable->status?->isClosed())
                                        <span class="block truncate px-1 text-ink-2">{{ $deliverable->assignee?->name ?? '—' }}</span>
                                    @else
                                        <button type="button" class="ui-cell-button text-ink" data-action="designer" data-deliverable="{{ $deliverable->id }}" title="{{ __('Change designer') }}">
                                            <span class="truncate">{{ $deliverable->assignee?->name ?? __('Unassigned') }}</span>
                                        </button>
                                    @endif
                                </td>
                                <td class="relative px-1 py-0.5">@include('livewire.overview-page.partials.input', ['field' => 'production_note', 'value' => $deliverable->production_note, 'deliverable' => $deliverable->id, 'class' => 'text-ink'])</td>
                                <td class="relative px-1 py-0.5">@include('livewire.overview-page.partials.input', ['field' => 'delivery_note', 'value' => $deliverable->delivery_note, 'deliverable' => $deliverable->id, 'class' => 'text-ink'])</td>
                                <td class="truncate px-1 py-0.5 text-ink-2">{{ $deliverable->size ?: '—' }}</td>
                                <td class="truncate px-1 py-0.5 text-ink-2">{{ $deliverable->material ?: '—' }}</td>
                                <td class="px-1 py-0.5 text-right tabular-nums text-ink-2">{{ $deliverable->quantity ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    </td>
</tr>
