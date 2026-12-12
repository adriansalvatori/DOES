<?php

namespace App\Infrastructure\Passkeys;

use Spatie\LaravelPasskeys\Actions\ConfigureCeremonyStepManagerFactoryAction;
use Webauthn\CeremonyStep\CeremonyStepManagerFactory;

/**
 * Checks for every passkey ceremony. The WebAuthn library only accepts HTTPS origins; browsers also treat
 * http://localhost as secure, so local development on localhost is allowed too. Every other host still needs HTTPS.
 */
class ConfigureCeremonySteps extends ConfigureCeremonyStepManagerFactoryAction
{
    public function execute(): CeremonyStepManagerFactory
    {
        $factory = parent::execute();
        $factory->setSecuredRelyingPartyId(['localhost']);

        return $factory;
    }
}
