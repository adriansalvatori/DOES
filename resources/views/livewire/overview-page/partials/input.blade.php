{{--
    An always-on Overview cell input. Saved by the page's overviewGrid controller on Enter or blur; data-confirm asks
    old → new first (record data). Variables: $field, $value, $kind (text|date), $confirm, $deliverable, $varies,
    $placeholder, $class.
--}}
@php
    $value = (string) ($value ?? '');
    $kind ??= 'text';
@endphp
<input type="{{ $kind === 'date' ? 'date' : 'text' }}" class="ui-cell-input {{ $class ?? '' }}" value="{{ $value }}" data-field="{{ $field }}" data-original="{{ $value }}"
    @isset($confirm) data-confirm="{{ $confirm }}" @endisset
    @isset($deliverable) data-deliverable="{{ $deliverable }}" @endisset
    placeholder="{{ $placeholder ?? '' }}" aria-label="{{ $confirm ?? $field }}" title="{{ $value }}">
@if($varies ?? false)
    <span class="ui-varies" title="{{ __('The deliverables have different values. Saving here applies to all of them; open the row to edit one.') }}"></span>
@endif
