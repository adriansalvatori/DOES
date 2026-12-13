{{--
    A day (or Next week) heading on three lines: the weekday (today marked), the date, and done of total cards across
    the people shown. Sticks to the top of the grid; in the stacked layout it sticks below the people while its day
    scrolls past.
--}}
@php
    $isNext = $column === \App\Application\Delivery\Data\PlanWeek::NEXT_WEEK;
    $date = $isNext ? $plan->nextWeek : \Carbon\CarbonImmutable::parse($column);
    $isToday = ! $isNext && $column === $today;
    $isPast = ! $isNext && $column < $today;
    $stacked ??= false;
    $monthDay = fn (\Carbon\CarbonInterface $day): string => app()->getLocale() === 'es' ? $day->translatedFormat('j \d\e F') : $day->translatedFormat('F j');
    $done = $totals['total'] - $totals['open'];
@endphp
<div @class([
    'bg-canvas px-1',
    'sticky top-0 z-10 h-14 pb-1' => ! $stacked,
    'sticky top-14 z-[6] pb-2 pt-2' => $stacked,
])>
    <p @class(['flex items-center gap-1 truncate text-meta font-semibold leading-5', 'text-ink' => $isToday || $isNext, 'text-ink-3' => $isPast, 'text-ink-2' => ! $isToday && ! $isPast && ! $isNext])>
        {{ $isNext ? __('Next week') : ucfirst($date->translatedFormat('l')) }}
        @if($isToday)
            <span class="rounded bg-ink px-1 py-px text-[10px] font-bold uppercase leading-3 tracking-wide text-white">{{ __('Today') }}</span>
        @endif
    </p>
    <p @class(['truncate text-[11px] leading-4', 'text-ink-2' => ! $isPast, 'text-ink-3' => $isPast])>
        {{ $isNext ? $monthDay($date).' – '.$monthDay($date->addDays(4)) : $monthDay($date) }}
    </p>
    <p @class(['text-[11px] leading-4 tabular-nums', 'truncate' => ! $stacked, 'text-ok-ink' => $totals['total'] > 0 && $done === $totals['total'], 'text-danger' => $isPast && $totals['open'] > 0, 'text-ink-3' => ! ($isPast && $totals['open'] > 0) && ! ($totals['total'] > 0 && $done === $totals['total'])])>
        {{ __(':done of :total completed', ['done' => $done, 'total' => $totals['total']]) }}
    </p>
</div>
