{{--
    Full-screen viewer for the attachments of one record. Images, PDFs and videos show inline; other files show Drive's
    thumbnail with Download. Opened by <x-media.tile>; behaviour in resources/js/media-viewer.js.
    Usage: <x-media.viewer :files="$files" /> once per screen, next to the tiles.
--}}
@props(['files'])

@php
    $items = collect($files)
        ->reject(fn (\App\Models\Media $file): bool => $file->isLink())
        ->map(fn (\App\Models\Media $file): array => [
            'id' => $file->id,
            'name' => $file->name,
            'kind' => $file->previewKind(),
            'url' => $file->file_url,
            'download' => $file->file_url.'?download=1',
            'thumb' => $file->drive_file_id ? $file->thumbnail_url.'?size=1600' : null,
        ])
        ->values();
    $iconButton = 'inline-flex h-8 w-8 items-center justify-center rounded-control text-white/80 transition hover:bg-white/10 hover:text-white focus-visible:outline-2 focus-visible:outline-white';
@endphp

<div x-data="mediaViewer" data-items="{{ $items->toJson(JSON_UNESCAPED_SLASHES) }}" @media-preview.window="show($event.detail.id)" data-media-viewer>
    <template x-teleport="body">
        <div x-ref="overlay" x-show="current" x-cloak x-trap.noscroll="current !== null" @keydown.window="onKey($event)"
             class="fixed inset-0 flex flex-col bg-stone-950/90 text-white" style="z-index: 400;"
             role="dialog" aria-modal="true" :aria-label="current?.name">
            <div class="flex shrink-0 items-center gap-2 px-4 py-3">
                <p class="min-w-0 flex-1 truncate text-body font-medium" x-text="current?.name"></p>
                <span x-show="items.length > 1" class="text-meta text-white/60 tabular-nums" x-text="(index + 1) + ' / ' + items.length"></span>
                <a :href="current?.url" target="_blank" rel="noopener" class="{{ $iconButton }}" title="{{ __('Open in a new tab') }}" aria-label="{{ __('Open in a new tab') }}">
                    <x-lucide-external-link class="h-4 w-4" aria-hidden="true" />
                </a>
                <a :href="current?.download" class="{{ $iconButton }}" title="{{ __('Download') }}" aria-label="{{ __('Download') }}">
                    <x-lucide-download class="h-4 w-4" aria-hidden="true" />
                </a>
                <button type="button" @click="close()" class="{{ $iconButton }}" title="{{ __('Close') }}" aria-label="{{ __('Close') }}">
                    <x-lucide-x class="h-4 w-4" aria-hidden="true" />
                </button>
            </div>

            <div class="relative flex min-h-0 flex-1 items-center justify-center px-14 pb-6" @click.self="close()">
                <button type="button" x-show="items.length > 1" @click="previous()" class="{{ $iconButton }} absolute left-3 top-1/2 h-10 w-10 -translate-y-1/2" aria-label="{{ __('Previous') }}">
                    <x-lucide-chevron-left class="h-6 w-6" aria-hidden="true" />
                </button>

                <p x-show="state === 'loading'" class="pointer-events-none absolute text-body text-white/60" role="status">{{ __('Loading…') }}</p>

                <template x-if="current && current.kind === 'image'">
                    <img :src="current.url" :alt="current.name" x-show="state !== 'failed'" @load="state = 'ready'" x-on:error="state = 'failed'"
                         class="max-h-full max-w-full rounded-control object-contain">
                </template>
                <template x-if="current && current.kind === 'pdf'">
                    <iframe :src="current.url" :title="current.name" @load="state = 'ready'" class="h-full w-full max-w-5xl rounded-control bg-white"></iframe>
                </template>
                <template x-if="current && current.kind === 'video'">
                    <video :src="current.url" controls x-show="state !== 'failed'" @loadeddata="state = 'ready'" x-on:error="state = 'failed'" class="max-h-full max-w-full rounded-control"></video>
                </template>
                <template x-if="current && current.kind === 'other'">
                    <div class="flex max-h-full flex-col items-center gap-4">
                        <template x-if="current.thumb">
                            <img :src="current.thumb" alt="" x-show="state !== 'failed'" @load="state = 'ready'" x-on:error="state = 'failed'" class="max-h-[60vh] max-w-full rounded-control object-contain">
                        </template>
                        <div class="flex flex-col items-center gap-2 text-center">
                            <p class="text-body text-white/70">{{ __('This file type opens outside the app.') }}</p>
                            <a :href="current.download" class="ui-btn ui-btn-secondary ui-btn-sm">
                                <x-lucide-download class="h-3.5 w-3.5" aria-hidden="true" />
                                <span>{{ __('Download') }}</span>
                            </a>
                        </div>
                    </div>
                </template>

                <div x-show="state === 'failed' && current && current.kind !== 'other'" class="flex flex-col items-center gap-2 text-center" role="alert">
                    <p class="text-body text-white/70">{{ __('The preview could not be loaded.') }}</p>
                    <a :href="current?.url" target="_blank" rel="noopener" class="ui-btn ui-btn-secondary ui-btn-sm">{{ __('Open in a new tab') }}</a>
                </div>

                <button type="button" x-show="items.length > 1" @click="next()" class="{{ $iconButton }} absolute right-3 top-1/2 h-10 w-10 -translate-y-1/2" aria-label="{{ __('Next') }}">
                    <x-lucide-chevron-right class="h-6 w-6" aria-hidden="true" />
                </button>
            </div>
        </div>
    </template>
</div>
