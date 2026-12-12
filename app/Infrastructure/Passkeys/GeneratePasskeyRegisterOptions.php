<?php

namespace App\Infrastructure\Passkeys;

use Cose\Algorithms;
use Spatie\LaravelPasskeys\Actions\GeneratePasskeyRegisterOptionsAction;
use Spatie\LaravelPasskeys\Models\Concerns\HasPasskeys;
use Spatie\LaravelPasskeys\Models\Passkey;
use Spatie\LaravelPasskeys\Support\Serializer;
use Webauthn\PublicKeyCredentialCreationOptions;
use Webauthn\PublicKeyCredentialDescriptor;
use Webauthn\PublicKeyCredentialParameters;

/**
 * Options for adding a passkey. On top of the package defaults (discoverable credential, no attestation, which
 * Apple passwords / iCloud Keychain, Google Password Manager and Windows Hello all accept), it names the key
 * algorithms explicitly (ES256 for Apple and Android, RS256 for Windows Hello) and excludes the person's existing
 * passkeys, so the same device is not added twice.
 */
class GeneratePasskeyRegisterOptions extends GeneratePasskeyRegisterOptionsAction
{
    public function execute(HasPasskeys $authenticatable, bool $asJson = true): string|PublicKeyCredentialCreationOptions
    {
        /** @var PublicKeyCredentialCreationOptions $defaults */
        $defaults = parent::execute($authenticatable, false);

        $options = new PublicKeyCredentialCreationOptions(
            rp: $defaults->rp,
            user: $defaults->user,
            challenge: $defaults->challenge,
            pubKeyCredParams: [
                PublicKeyCredentialParameters::createPk(Algorithms::COSE_ALGORITHM_ES256),
                PublicKeyCredentialParameters::createPk(Algorithms::COSE_ALGORITHM_RS256),
            ],
            authenticatorSelection: $defaults->authenticatorSelection,
            attestation: $defaults->attestation,
            excludeCredentials: $authenticatable->passkeys()->get()
                ->map(fn (Passkey $passkey): PublicKeyCredentialDescriptor => PublicKeyCredentialDescriptor::create(
                    PublicKeyCredentialDescriptor::CREDENTIAL_TYPE_PUBLIC_KEY,
                    $passkey->data->publicKeyCredentialId,
                    $passkey->data->transports,
                ))
                ->all(),
        );

        return $asJson ? Serializer::make()->toJson($options) : $options;
    }
}
