<?php

declare(strict_types=1);

namespace Liberu\Payment\CoreFilament\Support;

use Filament\Notifications\Notification;
use Liberu\Payment\Core\Services\GatewayConnectionTester;

final class ConnectionTestNotification
{
    public static function run(string $providerKey): void
    {
        $health = app(GatewayConnectionTester::class)->test($providerKey);

        Notification::make()
            ->title($health->healthy ? 'Connection verified' : 'Connection failed')
            ->body($health->message)
            ->status($health->healthy ? 'success' : 'danger')
            ->send();
    }
}
