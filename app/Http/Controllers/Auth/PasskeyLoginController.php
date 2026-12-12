<?php

namespace App\Http\Controllers\Auth;

use App\Models\User;
use App\Services\DemoEnvironmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Spatie\LaravelPasskeys\Actions\FindPasskeyToAuthenticateAction;
use Spatie\LaravelPasskeys\Events\PasskeyUsedToAuthenticateEvent;
use Spatie\LaravelPasskeys\Http\Requests\AuthenticateUsingPasskeysRequest;
use Spatie\LaravelPasskeys\Support\Config;
use Throwable;

/**
 * Signs a person in with a passkey (Apple passwords / iCloud Keychain, Google Password Manager, Windows Hello,
 * 1Password...). Same rules as the password form: deactivated accounts are refused, the last sign-in is recorded
 * and the demo database is switched off.
 */
class PasskeyLoginController
{
    public const MESSAGE_KEY = 'authenticatePasskey::message';

    public function __invoke(AuthenticateUsingPasskeysRequest $request, DemoEnvironmentService $demo): RedirectResponse
    {
        $options = Session::pull('passkey-authentication-options');

        if (blank($options)) {
            return $this->refuse(__('That passkey did not work. Try again or use your password.'));
        }

        try {
            $passkey = Config::getAction('find_passkey', FindPasskeyToAuthenticateAction::class)
                ->execute($request->input('start_authentication_response'), $options);
        } catch (Throwable) {
            $passkey = null;
        }

        $user = $passkey?->authenticatable;

        if (! $user instanceof User) {
            return $this->refuse(__('That passkey did not work. Try again or use your password.'));
        }

        if (! $user->active) {
            return $this->refuse(__('Your account has been deactivated. Contact your administrator.'));
        }

        $demo->disableDemo();
        Auth::login($user, $request->boolean('remember'));
        Session::regenerate();
        $user->update(['last_login_at' => now()]);

        event(new PasskeyUsedToAuthenticateEvent($passkey, $request));

        return redirect()->intended(route('today'));
    }

    private function refuse(string $message): RedirectResponse
    {
        return redirect()->route('login')->with(self::MESSAGE_KEY, $message);
    }
}
