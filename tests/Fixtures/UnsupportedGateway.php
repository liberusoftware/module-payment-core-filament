<?php

declare(strict_types=1);

namespace Liberu\Payment\CoreFilament\Tests\Fixtures;

use Liberu\Payment\Contracts\Contracts\PaymentGatewayAdapterContract;
use Liberu\Payment\Contracts\DTOs\ConnectionHealthDto;
use Liberu\Payment\Contracts\DTOs\MerchantAccountContextDto;
use Liberu\Payment\Contracts\DTOs\PaymentCapabilityDescriptorDto;

/** Like the unavailable adapters: registered, but it implements no payment operation. */
final class UnsupportedGateway implements PaymentGatewayAdapterContract
{
    public function providerKey(): string
    {
        return 'legacy';
    }

    public function descriptor(): PaymentCapabilityDescriptorDto
    {
        return new PaymentCapabilityDescriptorDto('legacy', 'Legacy Pay', [], [], false, false, false, false, false, false, false, false, false);
    }

    public function testConnection(MerchantAccountContextDto $account): ConnectionHealthDto
    {
        return new ConnectionHealthDto('legacy', false, 'Unavailable.');
    }
}
