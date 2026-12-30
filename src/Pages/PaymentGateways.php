<?php

declare(strict_types=1);

namespace Liberu\Payment\CoreFilament\Pages;

use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Liberu\Payment\Core\Models\GatewayConfiguration;
use Liberu\Payment\CoreFilament\Support\ConnectionTestNotification;
use Liberu\Payment\CoreFilament\Support\GatewayAccess;
use Liberu\Payment\CoreFilament\Support\GatewayRows;

class PaymentGateways extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-credit-card';

    protected static string|\UnitEnum|null $navigationGroup = 'Settings';

    protected static ?string $navigationLabel = 'Payment gateways';

    protected static ?string $title = 'Payment gateways';

    protected static ?string $slug = 'payment-gateways';

    public static function canAccess(): bool
    {
        return GatewayAccess::allowed();
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (): array => app(GatewayRows::class)->all())
            ->columns([
                TextColumn::make('name')->label('Gateway')->description(fn (array $record): string => $record['key']),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        GatewayRows::AVAILABLE => 'success',
                        GatewayRows::DISABLED => 'gray',
                        GatewayRows::NOT_CONFIGURED => 'warning',
                        default => 'danger',
                    })
                    ->description(fn (array $record): string => $record['detail']),
                TextColumn::make('mode')->badge()->color(fn (?string $state): string => $state === 'live' ? 'danger' : 'info')->placeholder('—'),
                TextColumn::make('methods')->label('Payment methods')->placeholder('—')->wrap(),
                TextColumn::make('last_test')->label('Last connection test')->placeholder('Never')->wrap(),
            ])
            ->recordActions([
                Action::make('configure')
                    ->icon('heroicon-o-cog-6-tooth')
                    ->url(fn (array $record): string => ConfigurePaymentGateway::getUrl(['gateway' => $record['key']]))
                    ->visible(fn (array $record): bool => $record['configurable']),
                Action::make('test')
                    ->label('Test connection')
                    ->icon('heroicon-o-signal')
                    ->action(fn (array $record) => ConnectionTestNotification::run($record['key']))
                    ->visible(fn (array $record): bool => $record['configured']),
                Action::make('enable')
                    ->icon('heroicon-o-play')
                    ->color('success')
                    ->requiresConfirmation()
                    ->modalDescription('Customers will be offered this gateway at checkout.')
                    ->action(fn (array $record) => $this->setEnabled($record['key'], true))
                    ->visible(fn (array $record): bool => $record['configured'] && $record['processes_payments'] && ! $record['enabled'] && ! $record['enabled_locked']),
                Action::make('disable')
                    ->icon('heroicon-o-pause')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription('Customers will no longer be offered this gateway. Payments already taken are unaffected, and its webhooks are still processed.')
                    ->action(fn (array $record) => $this->setEnabled($record['key'], false))
                    ->visible(fn (array $record): bool => $record['registered'] && $record['enabled'] && ! $record['enabled_locked']),
            ])
            ->paginated(false)
            ->emptyStateHeading('No payment gateways installed')
            ->emptyStateDescription('Install and activate a payment adapter module, such as payment-stripe.');
    }

    private function setEnabled(string $providerKey, bool $enabled): void
    {
        GatewayConfiguration::query()->updateOrCreate(['provider_key' => strtolower($providerKey)], ['enabled' => $enabled]);

        Notification::make()->title($enabled ? 'Gateway enabled' : 'Gateway disabled')->success()->send();
    }
}
