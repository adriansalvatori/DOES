{{--
    One attachment as a square preview. Files use Drive's thumbnail and open the file viewer (<x-media.viewer>); when Drive has
    no thumbnail the tile falls back to the file type's icon. Links open in a new tab.
    Usage: <x-media.tile :file="$media" /> or <x-media.tile :file="$media" caption /> to print the name under it.
--}}
@props(['file', 'caption' => false])

@php
    $kind = $file->previewKind();
    $extension = strtoupper(pathinfo($file->name, PATHINFO_EXTENSION));
    $thumbnail = $kind !== 'link' && $file->drive_file_id ? $file->thumbnail_url.'?size=320' : null;
    $icon = match ($kind) {
        'link' => 'lucide-link',
        'image' => 'lucide-image',
        'pdf' => 'lucide-file-text',
        'video' => 'lucide-film',
        default => 'lucide-file',
    };
    $tileClass = 'group/tile block w-full min-w-0 text-left rounded-control focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-gold';
@endphp

@if($kind === 'link')
    <a href="{{ $file->file_url }}" target="_blank" rel="noopener noreferrer" {{ $attributes->class($tileClass) }} title="{{ $file->name }}" data-media-tile="link">
@else
    <button type="button" {{ $attributes->class($tileClass) }} @click="$dispatch('media-preview', { id: {{ $file->id }} })"
            aria-label="{{ __('Preview :name', ['name' => $file->name]) }}" title="{{ $file->name }}" data-media-tile="{{ $kind }}">
@endif
    <span class="relative block aspect-square overflow-hidden rounded-control border border-line bg-sunken transition group-hover/tile:border-line-strong" x-data="{ broken: false }">
        @if($thumbnail)
            <img src="{{ $thumbnail }}" alt="" loading="lazy" decoding="async" class="h-full w-full object-cover"
                 x-show="! broken" x-init="if ($el.complete && $el.naturalWidth === 0) broken = true" x-on:error="broken = true">
        @endif
        <span class="absolute inset-0 flex flex-col items-center justify-center gap-1 px-1 text-ink-3" @if($thumbnail) x-show="broken" x-cloak @endif>
            <x-dynamic-component :component="$icon" class="h-5 w-5" aria-hidden="true" />
            @if($kind === 'link')
                <span class="max-w-full truncate text-[10px] font-medium">{{ parse_url((string) $file->external_url, PHP_URL_HOST) ?: __('Web link') }}</span>
            @elseif($extension !== '')
                <span class="text-[10px] font-medium">{{ \Illuminate\Support\Str::limit($extension, 5, '') }}</span>
            @endif
        </span>
        @if($kind === 'video')
            <span class="absolute inset-0 flex items-center justify-center" aria-hidden="true" x-show="! broken">
                <span class="flex h-7 w-7 items-center justify-center rounded-full bg-stone-900/60 text-white"><x-lucide-play class="h-3.5 w-3.5" /></span>
            </span>
        @endif
    </span>
    @if($caption)
        <span class="mt-1 block truncate text-meta text-ink-2">{{ $file->name }}</span>
    @endif
@if($kind === 'link')
    </a>
@else
    </button>
@endif
