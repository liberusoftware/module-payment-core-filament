<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Liberu\PackageTestbench\TestUser;
use Liberu\Payment\Core\Enums\GatewayMode;
use Liberu\Payment\Core\Models\GatewayConfiguration;
use Liberu\Payment\Core\Services\GatewayAvailability;
use Liberu\Payment\Core\Services\GatewayConfigurationRepository;
use Liberu\Payment\Core\Support\GatewaySettings;
use Liberu\Payment\CoreFilament\Pages\ConfigurePaymentGateway;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

function configurePage(string $gateway = 'acme'): Testable
{
    return Livewire::withQueryParams(['gateway' => $gateway])->test(ConfigurePaymentGateway::class);
}

function acmeSettings(): GatewaySettings
{
    return app(GatewayConfigurationRepository::class)->settings('acme');
}

it('is closed to users the host has not granted the ability', function () {
    test()->actingAs(TestUser::factory()->create());

    $this->get(ConfigurePaymentGateway::getUrl(['gateway' => 'acme']))->assertForbidden();
});

it('refuses a gateway that is not installed or has nothing to configure', function (string $gateway) {
    administrator();

    $this->get(ConfigurePaymentGateway::getUrl(['gateway' => $gateway]))->assertNotFound();
})->with(['nobody', 'legacy', '']);

it('renders the gateway form with its webhook endpoint', function () {
    administrator();

    $this->get(ConfigurePaymentGateway::getUrl(['gateway' => 'acme']))
        ->assertOk()
        ->assertSee('Configure Acme Pay')
        ->assertSee('Test credentials')
        ->assertSee('Live credentials')
        ->assertSee(url('payments/webhooks/acme'));
});

it('says when webhooks are switched off', function () {
    administrator();
    config(['payment-core.webhooks.enabled' => false]);

    configurePage()->assertSee('Disabled: payment-core.webhooks.enabled is false');
});

it('stores credentials encrypted and only ever shows their last four characters', function () {
    administrator();

    configurePage()
        ->fillForm([
            'enabled' => true,
            'mode' => 'test',
            'credentials' => ['test' => ['secret_key' => 'sk_test_abcdef123456', 'public_key' => 'pk_test_1', 'webhook_secret' => 'whsec_test_998877']],
        ])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified('Gateway settings saved')
        ->assertFormSet(['credentials.test.secret_key' => null, 'credentials.test.public_key' => 'pk_test_1']);

    $raw = (string) DB::table('payment_core_gateway_configurations')->where('provider_key', 'acme')->value('credentials');
    expect($raw)->not->toContain('sk_test_abcdef123456')
        ->and(acmeSettings()->credentialsFor(GatewayMode::Test))->toBe(['secret_key' => 'sk_test_abcdef123456', 'public_key' => 'pk_test_1', 'webhook_secret' => 'whsec_test_998877'])
        ->and(app(GatewayAvailability::class)->isAvailable('acme'))->toBeTrue();

    $page = configurePage()->assertFormSet(['credentials.test.secret_key' => null, 'credentials.test.webhook_secret' => null]);
    expect($page->html())->toContain('••••••••3456')
        ->and($page->html())->not->toContain('sk_test_abcdef123456')
        ->and($page->html())->not->toContain('whsec_test_998877');
});

it('keeps a stored secret when its input is left blank', function () {
    administrator();
    app(GatewayConfigurationRepository::class)->save('acme', true, GatewayMode::Test, ['test' => ['secret_key' => 'sk_test_old_0001', 'webhook_secret' => 'whsec_old']]);

    configurePage()
        ->fillForm(['credentials' => ['test' => ['secret_key' => null, 'webhook_secret' => 'whsec_new']]])
        ->call('save');

    expect(acmeSettings()->credentialsFor(GatewayMode::Test))->toMatchArray(['secret_key' => 'sk_test_old_0001', 'webhook_secret' => 'whsec_new']);
});

it('switches to live mode, which needs its own credentials', function () {
    administrator();
    app(GatewayConfigurationRepository::class)->save('acme', true, GatewayMode::Test, ['test' => ['secret_key' => 'sk_test_1', 'webhook_secret' => 'whsec_1']]);

    configurePage()->fillForm(['mode' => 'live'])->call('save');

    expect(acmeSettings()->mode)->toBe(GatewayMode::Live)
        ->and(app(GatewayAvailability::class)->status('acme')->missingCredentials)->toBe(['secret_key', 'webhook_secret'])
        ->and(app(GatewayAvailability::class)->isAvailable('acme'))->toBeFalse();
});

it('saves the payment methods to offer', function () {
    administrator();

    configurePage()->assertFormSet(['payment_methods' => ['card', 'bank_transfer']])
        ->fillForm(['payment_methods' => ['card']])->call('save');
    expect(acmeSettings()->paymentMethods)->toBe(['card']);

    configurePage()->assertFormSet(['payment_methods' => ['card']])
        ->fillForm(['payment_methods' => ['bank_transfer', 'card']])->call('save');
    expect(acmeSettings()->paymentMethods)->toBeNull();
});

it('shows values set in the environment as fixed and leaves the stored ones alone', function () {
    administrator();
    app(GatewayConfigurationRepository::class)->save('acme', false, GatewayMode::Test, [], ['card']);
    config(['payment-core.gateways.acme' => [
        'enabled' => true,
        'mode' => 'live',
        'payment_methods' => ['bank_transfer'],
        'credentials' => ['live' => ['secret_key' => 'sk_live_from_env_7777']],
    ]]);

    configurePage()
        ->assertFormFieldDisabled('enabled')
        ->assertFormFieldDisabled('mode')
        ->assertFormFieldDisabled('payment_methods')
        ->assertFormFieldDisabled('credentials.live.secret_key')
        ->assertFormFieldEnabled('credentials.live.webhook_secret')
        ->assertSee('Set in the environment or configuration; change it there.')
        ->fillForm(['credentials' => ['live' => ['webhook_secret' => 'whsec_live_1']]])
        ->call('save');

    $row = GatewayConfiguration::query()->where('provider_key', 'acme')->sole();
    expect($row->enabled)->toBeFalse()
        ->and($row->mode)->toBe('test')
        ->and($row->payment_methods)->toBe(['card'])
        ->and($row->credentials['live'])->toBe(['webhook_secret' => 'whsec_live_1']);
});

it('tests the connection with the current mode\'s credentials', function () {
    administrator();
    app(GatewayConfigurationRepository::class)->save('acme', false, GatewayMode::Test, ['test' => ['secret_key' => 'sk_test_1', 'webhook_secret' => 'w']]);

    configurePage()->callAction('test')->assertNotified('Connection verified');

    expect($this->acme->testedWith->credentials['secret_key'])->toBe('sk_test_1')
        ->and($this->acme->testedWith->sandbox)->toBeTrue();
});

it('refuses to save once access is withdrawn', function () {
    administrator();
    $page = configurePage();
    Gate::define('manage-payment-gateways', fn () => false);

    $page->call('save')->assertForbidden();
    expect(GatewayConfiguration::query()->count())->toBe(0);
});
