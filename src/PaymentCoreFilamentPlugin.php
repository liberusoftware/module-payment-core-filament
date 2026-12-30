<?php

declare(strict_types=1);

namespace Liberu\Payment\CoreFilament;

use Filament\Contracts\Plugin;
use Filament\Panel;
use Liberu\Payment\CoreFilament\Pages\ConfigurePaymentGateway;
use Liberu\Payment\CoreFilament\Pages\PaymentGateways;

final class PaymentCoreFilamentPlugin implements Plugin
{
    public static function make(): self
    {
        return new self();
    }

    public function getId(): string
    {
        return 'liberu-payment-gateways';
    }

    public function register(Panel $panel): void
    {
        $panel->pages([PaymentGateways::class, ConfigurePaymentGateway::class]);
    }

    public function boot(Panel $panel): void {}
}
