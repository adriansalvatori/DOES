/**
 * Passkeys (WebAuthn): Apple passwords / iCloud Keychain with Face ID or Touch ID, Google Password Manager,
 * Windows Hello, 1Password. The server makes every challenge and checks every answer; this file only talks to the
 * browser. Cancelling the system prompt resolves to null instead of throwing.
 */
import {
    browserSupportsWebAuthn,
    browserSupportsWebAuthnAutofill,
    startAuthentication,
    startRegistration,
} from '@simplewebauthn/browser';

const cancelled = (error) => ['NotAllowedError', 'AbortError'].includes(error?.name) || error?.code === 'ERROR_CEREMONY_ABORTED';

window.KudosPasskeys = {
    supported() {
        return browserSupportsWebAuthn();
    },

    supportsAutofill() {
        return browserSupportsWebAuthnAutofill();
    },

    /**
     * Asks the browser for a passkey and posts the signed answer with the given form.
     * With autofill, the request waits quietly until the person picks a passkey from the email field's suggestions.
     */
    async signIn({ optionsUrl, form, remember = false, autofill = false }) {
        const response = await fetch(optionsUrl, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        const optionsJSON = await response.json();

        let answer;
        try {
            answer = await startAuthentication({ optionsJSON, useBrowserAutofill: autofill });
        } catch (error) {
            if (cancelled(error)) {
                return null;
            }
            throw error;
        }

        form.querySelector('[name="start_authentication_response"]').value = JSON.stringify(answer);
        form.querySelector('[name="remember"]').value = remember ? '1' : '0';
        form.submit();

        return answer;
    },

    /**
     * Creates a passkey from the server's options. Resolves to the credential, or null when the person cancels.
     * A device that already holds a DOES passkey throws an error with code ERROR_AUTHENTICATOR_PREVIOUSLY_REGISTERED.
     */
    async register(optionsJSON) {
        try {
            return await startRegistration({ optionsJSON });
        } catch (error) {
            if (cancelled(error)) {
                return null;
            }
            throw error;
        }
    },
};
