<?php

declare(strict_types=1);

namespace Liberu\Payment\CoreFilament\Support;

use Liberu\Foundation\ModuleManager\ModuleRegistry;
use Liberu\Payment\Core\Services\GatewayAvailability;
use Liberu\Payment\Core\Services\GatewayConfigurationRepository;
use Liberu\Payment\Core\Support\GatewayStatus;

/** The rows of the gateways table: every registered gateway, then adapter modules installed but not active. */
final class GatewayRows
{
    public const AVAILABLE = 'Available';

    public const DISABLED = 'Disabled';

    public const NOT_CONFIGURED = 'Not configured';

    public const UNSUPPORTED = 'Cannot take payments';

    public const MODULE_INACTIVE = 'Module not active';

    public function __construct(
        private readonly GatewayAvailability $availability,
        private readonly GatewayConfigurationRepository $configuration,
    ) {}

    /** @return array<string, array<string, mixed>> */
    public function all(): array
    {
        $rows = [];
        foreach ($this->availability->statuses() as $status) {
            $rows[$status->providerKey] = $this->row($status);
        }

        foreach ($this->inactiveModules() as $key => $name) {
            $rows[$key] ??= [
                'key' => $key,
                'name' => $name,
                'registered' => false,
                'status' => self::MODULE_INACTIVE,
                'detail' => 'Activate the module to configure this gateway.',
                'mode' => null,
                'methods' => '',
                'enabled' => false,
                'configurable' => false,
                'configured' => false,
                'processes_payments' => false,
                'enabled_locked' => false,
                'last_test' => null,
            ];
        }

        return $rows;
    }

    /** @return array<string, mixed> */
    private function row(GatewayStatus $status): array
    {
        $settings = $this->configuration->settings($status->providerKey);
        $test = $this->configuration->lastConnectionTest($status->providerKey);

        [$label, $detail] = match (true) {
            ! $status->processesPayments => [self::UNSUPPORTED, 'This adapter does not process payments.'],
            ! $status->configured() => [self::NOT_CONFIGURED, 'Missing for '.$status->mode->value.' mode: '.implode(', ', $status->missingCredentials)],
            ! $status->enabled => [self::DISABLED, 'Configured, not offered to customers.'],
            default => [self::AVAILABLE, 'Offered to customers.'],
        };

        return [
            'key' => $status->providerKey,
            'name' => $status->displayName,
            'registered' => true,
            'status' => $label,
            'detail' => $detail,
            'mode' => $status->mode->value,
            'methods' => implode(', ', $status->paymentMethods),
            'enabled' => $status->enabled,
            'configurable' => $status->configurable,
            'configured' => $status->configured(),
            'processes_payments' => $status->processesPayments,
            'enabled_locked' => $settings->isOverridden('enabled'),
            'last_test' => $test === null ? null : ($test->last_test_healthy ? 'Passed' : 'Failed').': '.$test->last_test_message.' ('.$test->last_tested_at?->diffForHumans().')',
        ];
    }

    /** @return array<string, string> provider key => module display name */
    private function inactiveModules(): array
    {
        if (! class_exists(ModuleRegistry::class) || ! app()->bound(ModuleRegistry::class)) {
            return [];
        }

        $modules = [];
        foreach (app(ModuleRegistry::class)->all() as $manifest) {
            foreach ($manifest->capabilities() as $capability) {
                if (str_starts_with($capability, 'payments.gateway.')) {
                    $modules[substr($capability, strlen('payments.gateway.'))] = $manifest->displayName();
                }
            }
        }

        return $modules;
    }
}
