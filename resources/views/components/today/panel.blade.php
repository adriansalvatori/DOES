{{--
    A Today dashboard card: title, optional count and "open" link, then a dense list or content.
    Usage: <x-today.panel :title="__('Promises at risk')" :count="11" icon="alarm-clock" :href="route('overview')">…</x-today.panel>
--}}
@props([
    'title',
    'count' => null,
    'href' => null,
    'linkLabel' => null,
    'icon' => null,
    'countTone' => 'neutral',
])

<section {{ $attributes->class('ui-card flex min-w-0 flex-col overflow-hidden') }}>
    <header class="flex items-center gap-2 border-b border-line px-3 py-2">
        @if($icon)
            <x-dynamic-component :component="'lucide-'.$icon" class="h-4 w-4 shrink-0 text-ink-3" aria-hidden="true" />
        @endif
        <h2 class="truncate text-body font-semibold text-ink">{{ $title }}</h2>
        @if($count !== null)
            <span @class([
                'rounded-full px-1.5 text-meta font-medium tabular-nums',
                'bg-sunken text-ink-2' => $countTone === 'neutral',
                'bg-danger-soft text-danger' => $countTone === 'danger',
                'bg-warn-soft text-warn' => $countTone === 'warn',
                'bg-ok-soft text-ok-ink' => $countTone === 'ok',
            ])>{{ $count }}</span>
        @endif
        <span class="flex-1"></span>
        @if($href)
            <a href="{{ $href }}" wire:navigate class="shrink-0 text-meta text-ink-3 hover:text-ink">{{ $linkLabel ?? __('Open') }} →</a>
        @endif
    </header>
    <div class="min-h-0 flex-1">{{ $slot }}</div>
</section>
