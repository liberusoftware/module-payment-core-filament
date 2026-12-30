<?php

declare(strict_types=1);

namespace Liberu\Payment\CoreFilament\Tests\Fixtures;

use Liberu\Payment\Contracts\Contracts\ConfigurableGatewayContract;
use Liberu\Payment\Contracts\Contracts\PaymentGatewayAdapterContract;
use Liberu\Payment\Contracts\Contracts\PaymentIntentServiceContract;
use Liberu\Payment\Contracts\DTOs\CancelPaymentIntentCommand;
use Liberu\Payment\Contracts\DTOs\ConfirmPaymentIntentCommand;
use Liberu\Payment\Contracts\DTOs\ConnectionHealthDto;
use Liberu\Payment\Contracts\DTOs\CreatePaymentIntentCommand;
use Liberu\Payment\Contracts\DTOs\GatewayCredentialField;
use Liberu\Payment\Contracts\DTOs\MerchantAccountContextDto;
use Liberu\Payment\Contracts\DTOs\PaymentCapabilityDescriptorDto;
use Liberu\Payment\Contracts\DTOs\PaymentIntentResultDto;
use LogicException;

final class ConfigurableGateway implements ConfigurableGatewayContract, PaymentGatewayAdapterContract, PaymentIntentServiceContract
{
    public bool $healthy = true;

    public ?MerchantAccountContextDto $testedWith = null;

    public function providerKey(): string
    {
        return 'acme';
    }

    public function descriptor(): PaymentCapabilityDescriptorDto
    {
        return new PaymentCapabilityDescriptorDto(
            providerKey: 'acme',
            displayName: 'Acme Pay',
            supportedMethods: ['card', 'bank_transfer'],
            supportedCurrencies: ['GBP'],
            supportsAuthorizeOnly: false,
            supportsPartialCapture: false,
            supportsPartialRefund: false,
            supportsVaulting: false,
            supportsMandates: false,
            supportsDisputes: false,
            supportsSettlementReconciliation: false,
            supportsPosTerminal: false,
            isMerchantOfRecord: false,
        );
    }

    public function credentialFields(): array
    {
        return [
            new GatewayCredentialField('secret_key', 'Secret key', help: 'From the Acme dashboard.'),
            new GatewayCredentialField('public_key', 'Public key', secret: false, required: false),
            new GatewayCredentialField('webhook_secret', 'Webhook secret'),
        ];
    }

    public function testConnection(MerchantAccountContextDto $account): ConnectionHealthDto
    {
        $this->testedWith = $account;

        return new ConnectionHealthDto('acme', $this->healthy, $this->healthy ? 'Acme answered.' : 'Acme refused key '.$account->credentials['secret_key'].'.');
    }

    public function createIntent(CreatePaymentIntentCommand $command): PaymentIntentResultDto
    {
        throw new LogicException('Not used.');
    }

    public function confirmIntent(ConfirmPaymentIntentCommand $command): PaymentIntentResultDto
    {
        throw new LogicException('Not used.');
    }

    public function cancelIntent(CancelPaymentIntentCommand $command): PaymentIntentResultDto
    {
        throw new LogicException('Not used.');
    }
}
