<?php

namespace App\Livewire\Settings;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Spatie\LaravelPasskeys\Actions\GeneratePasskeyRegisterOptionsAction;
use Spatie\LaravelPasskeys\Actions\StorePasskeyAction;
use Spatie\LaravelPasskeys\Models\Passkey;
use Spatie\LaravelPasskeys\Support\Config;
use Throwable;

/**
 * The person's passkeys in Profile > Security: add one for this device (Face ID, Touch ID, Windows Hello, a phone
 * nearby...), see when each was last used, remove one. The server makes the challenge and checks the answer.
 */
class Passkeys extends Component
{
    public const OPTIONS_SESSION_KEY = 'passkey-registration-options';

    public string $name = '';

    public function mount(): void
    {
        $this->name = $this->guessDeviceName((string) request()->userAgent());
    }

    /**
     * @return Collection<int, Passkey>
     */
    #[Computed]
    public function passkeys(): Collection
    {
        return $this->user()->passkeys()->latest('id')->get();
    }

    /**
     * Step 1: the challenge for this browser. Returns the WebAuthn creation options.
     *
     * @return array{ok: bool, options?: array<string, mixed>}
     */
    public function prepareRegistration(): array
    {
        $this->validate(['name' => ['required', 'string', 'max:60']], [], ['name' => __('Passkey name')]);

        $options = Config::getAction('generate_passkey_register_options', GeneratePasskeyRegisterOptionsAction::class)
            ->execute($this->user());
        session()->put(self::OPTIONS_SESSION_KEY, $options);

        return ['ok' => true, 'options' => json_decode($options, true)];
    }

    /**
     * Step 2: the browser's signed answer. Stores the passkey when it matches the challenge.
     *
     * @return array{ok: bool}
     */
    public function storePasskey(string $credential): array
    {
        $options = session()->pull(self::OPTIONS_SESSION_KEY);

        if (blank($options)) {
            $this->addError('name', __('The passkey request expired. Try again.'));

            return ['ok' => false];
        }

        try {
            Config::getAction('store_passkey', StorePasskeyAction::class)
                ->execute($this->user(), $credential, $options, request()->getHost(), ['name' => trim($this->name)]);
        } catch (Throwable $exception) {
            report($exception);
            $this->addError('name', __('This device could not create a passkey. Try again or use another device.'));

            return ['ok' => false];
        }

        $this->name = '';
        unset($this->passkeys);
        $this->dispatch('toast', message: __('Passkey added. Next time, sign in with it.'));

        return ['ok' => true];
    }

    public function deletePasskey(int $passkeyId): void
    {
        $this->user()->passkeys()->whereKey($passkeyId)->delete();
        unset($this->passkeys);
        $this->dispatch('toast', message: __('Passkey removed.'));
    }

    public function render()
    {
        return view('livewire.settings.passkeys');
    }

    private function user(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }

    /**
     * A starting name from the browser, so most people only press the button.
     */
    private function guessDeviceName(string $userAgent): string
    {
        return match (true) {
            str_contains($userAgent, 'iPhone') => 'iPhone',
            str_contains($userAgent, 'iPad') => 'iPad',
            str_contains($userAgent, 'Android') => 'Android',
            str_contains($userAgent, 'Macintosh') => 'Mac',
            str_contains($userAgent, 'Windows') => 'Windows',
            default => '',
        };
    }
}
