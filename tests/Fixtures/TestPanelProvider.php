<?php

declare(strict_types=1);

namespace Liberu\Payment\CoreFilament\Tests\Fixtures;

use Filament\Panel;
use Filament\PanelProvider;
use Liberu\Payment\CoreFilament\PaymentCoreFilamentPlugin;

final class TestPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->plugins([PaymentCoreFilamentPlugin::make()]);
    }
}
