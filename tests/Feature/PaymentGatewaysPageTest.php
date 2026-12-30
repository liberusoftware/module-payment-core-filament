<?php

declare(strict_types=1);

use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Gate;
use Liberu\Foundation\ModuleManager\Manifest;
use Liberu\Foundation\ModuleManager\ModuleRegistry;
use Liberu\PackageTestbench\TestUser;
use Liberu\Payment\Core\Enums\GatewayMode;
use Liberu\Payment\Core\Models\GatewayConfiguration;
use Liberu\Payment\Core\Services\GatewayConfigurationRepository;
use Liberu\Payment\CoreFilament\Pages\PaymentGateways;
use Liberu\Payment\CoreFilament\PaymentCoreFilamentPlugin;
use Liberu\Payment\CoreFilament\Support\GatewayAccess;
use Liberu\Payment\CoreFilament\Support\GatewayRows;
use Livewire\Livewire;

function administrator(): TestUser
{
    Gate::define(GatewayAccess::ABILITY, fn () => true);
    $user = TestUser::factory()->create();
    test()->actingAs($user);

    return $user;
}

function configureAcme(bool $enabled = false): void
{
    app(GatewayConfigurationRepository::class)->save('acme', $enabled, GatewayMode::Test, ['test' => ['secret_key' => 'sk_test_abcdef123456', 'webhook_secret' => 'whsec_test_1']]);
}

it('is closed to users the host has not granted the ability', function () {
    test()->actingAs(TestUser::factory()->create());

    expect(PaymentGateways::canAccess())->toBeFalse();
    $this->get(PaymentGateways::getUrl())->assertForbidden();
});

it('registers both pages through the plugin', function () {
    expect(PaymentCoreFilamentPlugin::make()->getId())->toBe('liberu-payment-gateways');

    administrator();
    $this->get(PaymentGateways::getUrl())->assertOk()->assertSee('Acme Pay')->assertSee('Legacy Pay');
});

it('shows why each installed gateway is or is not offered', function () {
    administrator();
    $rows = app(GatewayRows::class)->all();

    expect($rows['acme']['status'])->toBe(GatewayRows::NOT_CONFIGURED)
        ->and($rows['acme']['detail'])->toBe('Missing for test mode: secret_key, webhook_secret')
        ->and($rows['legacy']['status'])->toBe(GatewayRows::UNSUPPORTED)
        ->and($rows['legacy']['configurable'])->toBeFalse();

    configureAcme();
    expect(app(GatewayRows::class)->all()['acme']['status'])->toBe(GatewayRows::DISABLED);

    configureAcme(enabled: true);
    expect(app(GatewayRows::class)->all()['acme'])
        ->status->toBe(GatewayRows::AVAILABLE)
        ->methods->toBe('card, bank_transfer')
        ->last_test->toBeNull();
});

it('enables and disables a configured gateway', function () {
    administrator();
    configureAcme();

    Livewire::test(PaymentGateways::class)
        ->assertActionHidden(TestAction::make('enable')->table('legacy'))
        ->assertActionHidden(TestAction::make('disable')->table('acme'))
        ->callAction(TestAction::make('enable')->table('acme'))
        ->assertNotified('Gateway enabled');
    expect(GatewayConfiguration::query()->where('provider_key', 'acme')->value('enabled'))->toBeTrue();

    Livewire::test(PaymentGateways::class)
        ->assertActionHidden(TestAction::make('enable')->table('acme'))
        ->callAction(TestAction::make('disable')->table('acme'))
        ->assertNotified('Gateway disabled');
    expect(GatewayConfiguration::query()->where('provider_key', 'acme')->value('enabled'))->toBeFalse();
});

it('does not offer to enable a gateway that is not configured', function () {
    administrator();

    Livewire::test(PaymentGateways::class)
        ->assertActionHidden(TestAction::make('enable')->table('acme'))
        ->assertActionHidden(TestAction::make('test')->table('acme'))
        ->assertActionVisible(TestAction::make('configure')->table('acme'))
        ->assertActionHidden(TestAction::make('configure')->table('legacy'));
});

it('leaves activation that the environment sets alone', function () {
    administrator();
    configureAcme(enabled: true);
    config(['payment-core.gateways.acme.enabled' => true]);

    Livewire::test(PaymentGateways::class)
        ->assertActionHidden(TestAction::make('disable')->table('acme'));
});

it('tests the connection and records the result without showing the key', function () {
    administrator();
    configureAcme();
    $this->acme->healthy = false;

    Livewire::test(PaymentGateways::class)
        ->callAction(TestAction::make('test')->table('acme'))
        ->assertNotified('Connection failed');

    $row = app(GatewayRows::class)->all()['acme'];
    expect($row['last_test'])->toStartWith('Failed: Acme refused key [redacted].')
        ->and($row['last_test'])->not->toContain('sk_test_abcdef123456');

    $this->acme->healthy = true;
    Livewire::test(PaymentGateways::class)
        ->callAction(TestAction::make('test')->table('acme'))
        ->assertNotified('Connection verified');
    expect(app(GatewayRows::class)->all()['acme']['last_test'])->toStartWith('Passed: Acme answered.');
});

it('lists adapter modules that are installed but not active', function () {
    administrator();
    $path = sys_get_temp_dir().'/payment-paypal-module-'.uniqid().'.json';
    file_put_contents($path, json_encode([
        'name' => 'payment-paypal', 'display_name' => 'Payment PayPal Adapter', 'description' => 'x', 'version' => '2.0.1',
        'category' => 'adapter', 'provider' => 'X', 'requires' => [], 'capabilities' => ['payments.gateway.paypal'], 'features' => ['PayPal'], 'default_enabled' => false,
    ], JSON_THROW_ON_ERROR));
    app()->instance(ModuleRegistry::class, new ModuleRegistry(['payment-paypal' => Manifest::fromFile($path)]));

    $row = app(GatewayRows::class)->all()['paypal'];
    unlink($path);

    expect($row['status'])->toBe(GatewayRows::MODULE_INACTIVE)
        ->and($row['name'])->toBe('Payment PayPal Adapter')
        ->and($row['registered'])->toBeFalse();
    Livewire::test(PaymentGateways::class)
        ->assertSee('Module not active')
        ->assertActionHidden(TestAction::make('configure')->table('paypal'))
        ->assertActionHidden(TestAction::make('disable')->table('paypal'));
});

it('lists only registered gateways without the module manager', function () {
    administrator();
    app()->offsetUnset(ModuleRegistry::class);

    expect(array_keys(app(GatewayRows::class)->all()))->toBe(['acme', 'legacy']);
});
