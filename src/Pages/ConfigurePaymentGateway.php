<?php

declare(strict_types=1);

namespace Liberu\Payment\CoreFilament\Pages;

use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;
use Liberu\Payment\Contracts\Contracts\ConfigurableGatewayContract;
use Liberu\Payment\Contracts\Contracts\PaymentGatewayAdapterContract;
use Liberu\Payment\Contracts\Contracts\PaymentGatewayRegistryContract;
use Liberu\Payment\Contracts\DTOs\GatewayCredentialField;
use Liberu\Payment\Core\Enums\GatewayMode;
use Liberu\Payment\Core\Models\GatewayConfiguration;
use Liberu\Payment\Core\Services\GatewayConfigurationRepository;
use Liberu\Payment\Core\Support\GatewaySettings;
use Liberu\Payment\CoreFilament\Support\ConnectionTestNotification;
use Liberu\Payment\CoreFilament\Support\GatewayAccess;
use Livewire\Attributes\Locked;

/**
 * Secret credentials are never sent to the browser: their inputs start empty, show the
 * last four characters as a placeholder, and a blank input keeps the stored value.
 *
 * @property-read Schema $form
 */
class ConfigurePaymentGateway extends Page
{
    protected static ?string $slug = 'payment-gateways/configure';

    protected static bool $shouldRegisterNavigation = false;

    #[Locked]
    public string $gateway = '';

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return GatewayAccess::allowed();
    }

    public function mount(): void
    {
        $this->gateway = strtolower((string) request()->query('gateway', ''));
        $this->adapter();
        $this->fillForm();
    }

    public function getTitle(): string|Htmlable
    {
        return 'Configure '.$this->adapter()->descriptor()->displayName;
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([Actions::make([Action::make('save')->label('Save')->submit('save')])]),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $adapter = $this->adapter();
        $settings = $this->settings();
        $repository = app(GatewayConfigurationRepository::class);
        $fixed = 'Set in the environment or configuration; change it there.';

        $credentialSections = array_map(fn (GatewayMode $mode): Section => Section::make(ucfirst($mode->value).' credentials')
            ->description($mode === GatewayMode::Live ? 'Used for real payments.' : 'Used with the provider\'s test environment; no money moves.')
            ->schema(array_map(function (GatewayCredentialField $field) use ($mode, $settings, $repository, $fixed): TextInput {
                $path = "credentials.{$mode->value}.{$field->key}";
                $stored = $repository->masked($this->gateway, $mode)[$field->key] ?? null;
                $input = TextInput::make($path)
                    ->label($field->label)
                    ->helperText($settings->isOverridden($path) ? $fixed : $field->help)
                    ->disabled($settings->isOverridden($path))
                    ->maxLength(500)
                    ->autocomplete('off');

                return $field->secret
                    ? $input->password()->placeholder($stored === null ? 'Not set' : $stored.' (leave blank to keep)')
                    : $input->placeholder('Not set');
            }, $adapter instanceof ConfigurableGatewayContract ? $adapter->credentialFields() : [])),
            GatewayMode::cases());

        return $schema
            ->statePath('data')
            ->components([
                Section::make('Gateway')->schema([
                    Toggle::make('enabled')
                        ->label('Offer this gateway to customers')
                        ->helperText($settings->isOverridden('enabled') ? $fixed : 'It is offered only once the credentials for the selected mode are set.')
                        ->disabled($settings->isOverridden('enabled')),
                    ToggleButtons::make('mode')
                        ->options(['test' => 'Test', 'live' => 'Live'])
                        ->colors(['test' => 'info', 'live' => 'danger'])
                        ->inline()
                        ->required()
                        ->helperText($settings->isOverridden('mode') ? $fixed : 'Live mode takes real payments.')
                        ->disabled($settings->isOverridden('mode')),
                    TextEntry::make('webhook_url')
                        ->label('Webhook endpoint')
                        ->state(config('payment-core.webhooks.enabled') ? url(trim((string) config('payment-core.webhooks.path'), '/').'/'.$this->gateway) : 'Disabled: payment-core.webhooks.enabled is false')
                        ->helperText('Register this URL with the provider and enter its signing secret below. Webhooks are refused until the secret is set.')
                        ->copyable(),
                ]),
                ...$credentialSections,
                Section::make('Payment methods')->schema([
                    CheckboxList::make('payment_methods')
                        ->label('Offer these methods')
                        ->options(array_combine($adapter->descriptor()->supportedMethods, array_map(
                            static fn (string $method): string => ucwords(str_replace('_', ' ', $method)),
                            $adapter->descriptor()->supportedMethods,
                        )))
                        ->columns(3)
                        ->helperText($settings->isOverridden('payment_methods') ? $fixed : null)
                        ->disabled($settings->isOverridden('payment_methods')),
                ]),
            ]);
    }

    /** @return array<Action> */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('test')
                ->label('Test connection')
                ->icon('heroicon-o-signal')
                ->action(fn () => ConnectionTestNotification::run($this->gateway)),
        ];
    }

    public function save(): void
    {
        abort_unless(GatewayAccess::allowed(), 403);

        $state = $this->form->getState();
        $settings = $this->settings();
        $stored = GatewayConfiguration::query()->where('provider_key', $this->gateway)->first();
        $supported = $this->adapter()->descriptor()->supportedMethods;
        $methods = array_values(array_intersect($supported, (array) ($state['payment_methods'] ?? [])));

        app(GatewayConfigurationRepository::class)->save(
            $this->gateway,
            $settings->isOverridden('enabled') ? (bool) ($stored->enabled ?? false) : (bool) ($state['enabled'] ?? false),
            $settings->isOverridden('mode') ? (GatewayMode::tryFrom((string) ($stored->mode ?? '')) ?? GatewayMode::Test) : GatewayMode::from((string) $state['mode']),
            (array) ($state['credentials'] ?? []),
            $settings->isOverridden('payment_methods') ? $stored?->payment_methods : (count($methods) === count($supported) ? null : $methods),
        );

        $this->fillForm();
        Notification::make()->title('Gateway settings saved')->success()->send();
    }

    private function fillForm(): void
    {
        $settings = $this->settings();
        $adapter = $this->adapter();
        $credentials = [];
        foreach (GatewayMode::cases() as $mode) {
            foreach ($adapter instanceof ConfigurableGatewayContract ? $adapter->credentialFields() : [] as $field) {
                $credentials[$mode->value][$field->key] = $field->secret ? null : ($settings->credentialsFor($mode)[$field->key] ?? null);
            }
        }

        $this->form->fill([
            'enabled' => $settings->enabled,
            'mode' => $settings->mode->value,
            'credentials' => $credentials,
            'payment_methods' => $settings->paymentMethods ?? $adapter->descriptor()->supportedMethods,
        ]);
    }

    private function adapter(): PaymentGatewayAdapterContract
    {
        $registry = app(PaymentGatewayRegistryContract::class);
        abort_unless($this->gateway !== '' && $registry->has($this->gateway), 404);
        $adapter = $registry->resolve($this->gateway);
        abort_unless($adapter instanceof ConfigurableGatewayContract, 404);

        return $adapter;
    }

    private function settings(): GatewaySettings
    {
        return app(GatewayConfigurationRepository::class)->settings($this->gateway);
    }
}
