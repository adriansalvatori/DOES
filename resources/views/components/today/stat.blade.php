{{--
    A number at the top of a Today dashboard. Tone only when it needs attention (health colors).
    Usage: <x-today.stat :label="__('Promises at risk')" :value="11" tone="danger" :hint="__('due within 2 days')" :href="..." />
--}}
@props([
    'label',
    'value',
    'hint' => null,
    'tone' => 'neutral',
    'href' => null,
])

@php
    $valueClass = match ($tone) {
        'danger' => 'text-danger',
        'warn' => 'text-warn',
        'ok' => 'text-ok-ink',
        default => 'text-ink',
    };
@endphp
@if($href)
    <a href="{{ $href }}" wire:navigate {{ $attributes->class('ui-card flex min-w-0 flex-col gap-0.5 px-3 py-2.5 hover:border-line-strong') }}>
        <span class="truncate text-meta text-ink-3">{{ $label }}</span>
        <span class="text-title font-semibold tabular-nums leading-7 {{ $valueClass }}">{{ $value }}</span>
        @if($hint)<span class="truncate text-meta text-ink-3">{{ $hint }}</span>@endif
    </a>
@else
    <div {{ $attributes->class('ui-card flex min-w-0 flex-col gap-0.5 px-3 py-2.5') }}>
        <span class="truncate text-meta text-ink-3">{{ $label }}</span>
        <span class="text-title font-semibold tabular-nums leading-7 {{ $valueClass }}">{{ $value }}</span>
        @if($hint)<span class="truncate text-meta text-ink-3">{{ $hint }}</span>@endif
    </div>
@endif
