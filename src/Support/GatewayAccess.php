<?php

declare(strict_types=1);

namespace Liberu\Payment\CoreFilament\Support;

use Illuminate\Support\Facades\Gate;

/**
 * Gateway credentials are platform-wide, so the pages fail closed: a host grants the
 * ability to the administrators who may change them.
 */
final class GatewayAccess
{
    public const ABILITY = 'manage-payment-gateways';

    public static function allowed(): bool
    {
        return Gate::allows(self::ABILITY);
    }
}
