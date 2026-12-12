<?php

use App\Infrastructure\Passkeys\ConfigureCeremonySteps;
use App\Infrastructure\Passkeys\GeneratePasskeyRegisterOptions;
use App\Models\User;
use Spatie\LaravelPasskeys\Actions\FindPasskeyToAuthenticateAction;
use Spatie\LaravelPasskeys\Actions\GeneratePasskeyAuthenticationOptionsAction;
use Spatie\LaravelPasskeys\Actions\StorePasskeyAction;
use Spatie\LaravelPasskeys\Models\Passkey;

return [
    /*
     * Where a passkey sign-in lands. DOES signs in through App\Http\Controllers\Auth\PasskeyLoginController,
     * which redirects to Today itself; this is the package's fallback.
     */
    'redirect_to_after_login' => '/',

    /*
     * These class are responsible for performing core tasks regarding passkeys.
     * You can customize them by creating a class that extends the default, and
     * by specifying your custom class name here.
     */
    'actions' => [
        'generate_passkey_register_options' => GeneratePasskeyRegisterOptions::class,
        'store_passkey' => StorePasskeyAction::class,
        'generate_passkey_authentication_options' => GeneratePasskeyAuthenticationOptionsAction::class,
        'find_passkey' => FindPasskeyToAuthenticateAction::class,
        'configure_ceremony_step_manager_factory' => ConfigureCeremonySteps::class,
    ],

    /*
     * A passkey belongs to one domain (the relying party id). It defaults to the host of APP_URL; set
     * PASSKEYS_RP_ID to pin it. When the app moves to another domain, passkeys made on the old one stop
     * working and each person adds a new one from their profile.
     */
    'relying_party' => [
        'name' => env('PASSKEYS_RP_NAME', env('APP_NAME', 'Kudos DOES')),
        'id' => env('PASSKEYS_RP_ID', parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST)),
        'icon' => null,
    ],

    /*
     * The models used by the package.
     *
     * You can override this by specifying your own models
     */
    'models' => [
        'passkey' => Passkey::class,
        'authenticatable' => env('AUTH_MODEL', User::class),
    ],
];
