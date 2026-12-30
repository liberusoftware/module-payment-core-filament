<?php

declare(strict_types=1);

namespace Liberu\Payment\CoreFilament\Tests;

use Filament\Facades\Filament;
use Liberu\PackageTestbench\PackageTestCase;
use Liberu\PackageTestbench\TestUser;
use Liberu\PackageTestbench\UsesTestUser;
use Liberu\Payment\Contracts\Contracts\PaymentGatewayRegistryContract;
use Liberu\Payment\Core\PaymentCoreServiceProvider;
use Liberu\Payment\CoreFilament\Tests\Fixtures\ConfigurableGateway;
use Liberu\Payment\CoreFilament\Tests\Fixtures\TestPanelProvider;
use Liberu\Payment\CoreFilament\Tests\Fixtures\UnsupportedGateway;

abstract class TestCase extends PackageTestCase
{
    use UsesTestUser;

    protected ConfigurableGateway $acme;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel('admin');
        $this->acme = new ConfigurableGateway();
        $registry = $this->app->make(PaymentGatewayRegistryContract::class);
        $registry->register($this->acme);
        $registry->register(new UnsupportedGateway());
    }

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('auth.providers.users.model', TestUser::class);
    }

    /** @return array<int, class-string> */
    protected function getPackageProviders($app): array
    {
        return array_values(array_unique([
            ...$this->discoveredProviders(),
            // A `require` sibling: installation never implies boot, so the suite boots it.
            PaymentCoreServiceProvider::class,
            ...parent::getPackageProviders($app),
            TestPanelProvider::class,
        ]));
    }

    /**
     * Filament's panel needs its whole transitive stack, which the testbench's
     * direct-dependency discovery does not reach.
     *
     * @return array<int, class-string>
     */
    private function discoveredProviders(): array
    {
        $installed = json_decode((string) file_get_contents($this->packageRoot().'/vendor/composer/installed.json'), true, flags: JSON_THROW_ON_ERROR);
        $providers = [];
        foreach ($installed['packages'] ?? [] as $package) {
            foreach ((array) ($package['extra']['laravel']['providers'] ?? []) as $provider) {
                $providers[] = $provider;
            }
        }

        return $providers;
    }
}
