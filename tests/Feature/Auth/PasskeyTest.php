<?php

namespace Tests\Feature\Auth;

use App\Http\Controllers\Auth\PasskeyLoginController;
use App\Livewire\Settings\Passkeys;
use App\Livewire\Settings\ProfileSettings;
use App\Models\User;
use App\Services\DemoEnvironmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Spatie\LaravelPasskeys\Actions\FindPasskeyToAuthenticateAction;
use Spatie\LaravelPasskeys\Actions\StorePasskeyAction;
use Spatie\LaravelPasskeys\Models\Concerns\HasPasskeys;
use Spatie\LaravelPasskeys\Models\Passkey;
use Tests\TestCase;

class PasskeyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['passkeys.relying_party.id' => 'does.example.com', 'passkeys.relying_party.name' => 'Kudos DOES']);
    }

    /**
     * Pretends the browser answered with this passkey (the real check needs a hardware authenticator).
     */
    private function browserAnswersWith(?Passkey $passkey): void
    {
        FakeFindPasskey::$passkey = $passkey;
        config(['passkeys.actions.find_passkey' => FakeFindPasskey::class]);
    }

    private function signInWithPasskey(): TestResponse
    {
        return $this->withSession(['passkey-authentication-options' => '{"challenge":"abc"}', DemoEnvironmentService::DEMO_SESSION_KEY => true])
            ->post(route('passkeys.login'), ['start_authentication_response' => '{"id":"x"}', 'remember' => '1']);
    }

    public function test_the_login_page_offers_passkeys_and_autofill_on_the_email_field(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee(__('Sign in with a passkey'))
            ->assertSee('autocomplete="username webauthn"', false)
            ->assertSee(route('passkeys.login'), false);
    }

    public function test_the_sign_in_challenge_is_bound_to_the_configured_domain(): void
    {
        $response = $this->get(route('passkeys.authentication_options'))->assertOk();

        $options = json_decode($response->getContent(), true);
        $this->assertSame('does.example.com', $options['rpId']);
        $this->assertNotEmpty($options['challenge']);
        $this->assertNotNull(session('passkey-authentication-options'));
    }

    public function test_a_valid_passkey_signs_in_records_the_sign_in_and_leaves_demo_mode(): void
    {
        $user = User::factory()->create(['last_login_at' => null]);
        $this->browserAnswersWith(Passkey::factory()->create(['authenticatable_id' => $user->id]));

        $this->signInWithPasskey()->assertRedirect(route('today'));

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->last_login_at);
        $this->assertFalse(session()->has(DemoEnvironmentService::DEMO_SESSION_KEY));
        $this->assertNull(session('passkey-authentication-options'), 'A challenge is used once.');
    }

    public function test_deactivated_people_unknown_passkeys_and_missing_challenges_are_refused(): void
    {
        $inactive = User::factory()->create(['active' => false]);
        $this->browserAnswersWith(Passkey::factory()->create(['authenticatable_id' => $inactive->id]));
        $this->signInWithPasskey()->assertRedirect(route('login'))
            ->assertSessionHas(PasskeyLoginController::MESSAGE_KEY, __('Your account has been deactivated. Contact your administrator.'));
        $this->assertGuest();

        $this->browserAnswersWith(null);
        $this->signInWithPasskey()->assertSessionHas(PasskeyLoginController::MESSAGE_KEY);
        $this->assertGuest();

        config(['passkeys.actions.find_passkey' => FindPasskeyToAuthenticateAction::class]);
        $this->signInWithPasskey()->assertRedirect(route('login'))->assertSessionHas(PasskeyLoginController::MESSAGE_KEY);

        $this->post(route('passkeys.login'), ['start_authentication_response' => '{}'])
            ->assertRedirect(route('login'))->assertSessionHas(PasskeyLoginController::MESSAGE_KEY);
        $this->assertGuest();
    }

    public function test_adding_a_passkey_asks_for_a_discoverable_credential_for_this_domain_and_skips_known_devices(): void
    {
        $user = User::factory()->create(['email' => 'ana@kudos.test', 'name' => 'Ana Ruiz']);
        $known = Passkey::factory()->create(['authenticatable_id' => $user->id, 'name' => 'Old Mac']);

        $component = Livewire::actingAs($user)->withHeaders(['User-Agent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X)'])
            ->test(Passkeys::class)
            ->assertSet('name', 'iPhone')
            ->assertSee('Old Mac')
            ->call('prepareRegistration');

        $options = $component->effects['returns'][0]['options'];
        $this->assertSame('does.example.com', $options['rp']['id']);
        $this->assertSame(['ana@kudos.test', 'Ana Ruiz'], [$options['user']['name'], $options['user']['displayName']]);
        $this->assertSame([-7, -257], array_column($options['pubKeyCredParams'], 'alg'));
        $this->assertSame('required', $options['authenticatorSelection']['residentKey']);
        $this->assertSame('none', $options['attestation']);
        $this->assertCount(1, $options['excludeCredentials']);
        $this->assertNotNull(session(Passkeys::OPTIONS_SESSION_KEY));

        $component->set('name', '')->call('prepareRegistration')->assertHasErrors('name');
        $this->assertSame($known->id, $user->passkeys()->sole()->id);
    }

    public function test_storing_needs_a_fresh_challenge_and_a_valid_answer(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)->test(Passkeys::class)
            ->set('name', 'MacBook')
            ->call('storePasskey', '{"id":"x"}')->assertHasErrors('name')->assertReturned(['ok' => false])
            ->call('prepareRegistration')
            ->call('storePasskey', '{"id":"not a real credential"}')->assertHasErrors('name')->assertReturned(['ok' => false]);

        $this->assertSame(0, $user->passkeys()->count());

        FakeStorePasskey::$calls = [];
        config(['passkeys.actions.store_passkey' => FakeStorePasskey::class]);
        Livewire::actingAs($user)->test(Passkeys::class)
            ->set('name', ' MacBook ')
            ->call('prepareRegistration')
            ->call('storePasskey', '{"id":"real"}')
            ->assertReturned(['ok' => true])->assertHasNoErrors()->assertSet('name', '')->assertDispatched('toast')
            ->assertSee('MacBook');

        $this->assertSame(['MacBook'], array_column(FakeStorePasskey::$calls, 'name'));
        $this->assertSame(1, $user->passkeys()->count());
    }

    public function test_people_remove_only_their_own_passkeys_and_the_card_sits_in_security(): void
    {
        $user = User::factory()->create();
        $mine = Passkey::factory()->create(['authenticatable_id' => $user->id]);
        $theirs = Passkey::factory()->create();

        Livewire::actingAs($user)->test(Passkeys::class)
            ->call('deletePasskey', $theirs->id)
            ->call('deletePasskey', $mine->id)
            ->assertDispatched('toast');

        $this->assertModelMissing($mine);
        $this->assertModelExists($theirs);

        Livewire::actingAs($user)->test(ProfileSettings::class)->call('setTab', 'security')->assertSeeLivewire(Passkeys::class);
    }

    public function test_both_locales_render_the_passkey_texts(): void
    {
        $user = User::factory()->create();

        foreach (['en', 'es'] as $locale) {
            app()->setLocale($locale);
            $this->get(route('login'))->assertSee(__('Sign in with a passkey'));
        }

        foreach (['en', 'es'] as $locale) {
            app()->setLocale($locale);
            Livewire::actingAs($user)->test(Passkeys::class)->assertSee(__('Add a passkey'))->assertSee(__('No passkeys yet.'));
        }
    }
}

/**
 * Stands in for the WebAuthn check of a sign-in.
 */
class FakeFindPasskey extends FindPasskeyToAuthenticateAction
{
    public static ?Passkey $passkey = null;

    public function execute(string $publicKeyCredentialJson, string $passkeyOptionsJson): ?Passkey
    {
        return self::$passkey;
    }
}

/**
 * Stands in for the WebAuthn check of a new passkey and stores a dummy one.
 */
class FakeStorePasskey extends StorePasskeyAction
{
    /** @var list<array<string, mixed>> */
    public static array $calls = [];

    public function execute(HasPasskeys $authenticatable, string $passkeyJson, string $passkeyOptionsJson, string $hostName, array $additionalProperties = []): Passkey
    {
        self::$calls[] = $additionalProperties;

        return Passkey::factory()->create(['authenticatable_id' => $authenticatable->getKey(), ...$additionalProperties]);
    }
}
