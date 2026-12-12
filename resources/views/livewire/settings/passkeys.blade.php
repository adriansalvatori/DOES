{{-- Passkeys card for Profile > Security and session. --}}
<div class="bg-surface border border-line rounded-card p-5 space-y-4"
     x-data="{
        supported: false,
        busy: false,
        error: '',
        init() { this.supported = !! window.KudosPasskeys?.supported(); },
        async add() {
            this.error = '';
            this.busy = true;
            try {
                const prepared = await $wire.prepareRegistration();
                if (! prepared?.ok) { return; }
                const credential = await window.KudosPasskeys.register(prepared.options);
                if (credential) { await $wire.storePasskey(JSON.stringify(credential)); }
            } catch (failure) {
                this.error = failure?.code === 'ERROR_AUTHENTICATOR_PREVIOUSLY_REGISTERED'
                    ? @js(__('This device already has a passkey for DOES.'))
                    : @js(__('This device could not create a passkey. Try again or use another device.'));
            } finally {
                this.busy = false;
            }
        },
     }">
    <div class="flex items-start gap-3">
        <span class="mt-0.5 inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-control bg-sunken text-ink-2">
            <x-lucide-key-round class="h-4 w-4" aria-hidden="true" />
        </span>
        <div>
            <h3 class="font-semibold text-sm text-ink">{{ __('Passkeys') }}</h3>
            <p class="text-xs text-ink-3 mt-0.5 max-w-xl">{{ __('Sign in with Face ID, Touch ID or your device PIN instead of a password. Passkeys sync with Apple passwords (iCloud Keychain), Google Password Manager and 1Password.') }}</p>
        </div>
    </div>

    @if($this->passkeys->isNotEmpty())
        <ul class="divide-y divide-line rounded-control border border-line">
            @foreach($this->passkeys as $passkey)
                <li wire:key="passkey-{{ $passkey->id }}" class="flex items-center gap-3 px-3 py-2.5">
                    <x-lucide-fingerprint class="h-4 w-4 shrink-0 text-ink-3" aria-hidden="true" />
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-body font-medium text-ink">{{ $passkey->name }}</p>
                        <p class="text-meta text-ink-3">
                            {{ __('Added :date', ['date' => $passkey->created_at->translatedFormat('j M Y')]) }}
                            ·
                            {{ $passkey->last_used_at ? __('Last used :when', ['when' => $passkey->last_used_at->diffForHumans()]) : __('Not used yet') }}
                        </p>
                    </div>
                    <button type="button" class="ui-btn ui-btn-ghost ui-btn-sm"
                            wire:click="deletePasskey({{ $passkey->id }})"
                            wire:confirm="{{ __('Remove the passkey ":name"? You will no longer be able to sign in with it.', ['name' => $passkey->name]) }}">
                        {{ __('Remove') }}
                    </button>
                </li>
            @endforeach
        </ul>
    @else
        <p class="text-meta text-ink-3">{{ __('No passkeys yet.') }}</p>
    @endif

    <div x-show="supported" class="space-y-1.5">
        <form class="flex max-w-xl flex-wrap items-center gap-2" x-on:submit.prevent="add()">
            <label for="passkey-name" class="sr-only">{{ __('Passkey name') }}</label>
            <input id="passkey-name" type="text" wire:model="name" maxlength="60" class="ui-input w-56" placeholder="{{ __('Name, e.g. MacBook or iPhone') }}">
            <button type="submit" class="ui-btn ui-btn-primary" x-bind:disabled="busy">
                <x-lucide-plus class="h-4 w-4" aria-hidden="true" x-show="! busy" />
                <x-lucide-loader-2 class="h-4 w-4 animate-spin" aria-hidden="true" x-show="busy" x-cloak />
                {{ __('Add a passkey') }}
            </button>
        </form>
        @error('name')
            <p class="text-meta text-danger">{{ $message }}</p>
        @enderror
        <p x-show="error" x-cloak class="text-meta text-danger" x-text="error"></p>
    </div>
    <p x-show="! supported" x-cloak class="text-meta text-ink-3">{{ __('This browser cannot create passkeys. Try Safari, Chrome, Edge or Firefox on an up-to-date device.') }}</p>
</div>
