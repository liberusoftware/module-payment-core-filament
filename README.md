# liberusoftware/payment-core-filament

Filament 5 administration for [Liberu Payment Core](https://github.com/liberusoftware/module-payment-core). Administrators use it to see which payment gateways are installed, enable and disable them, switch between test and live mode, enter credentials, choose payment methods and test the connection.

Gateways are configured once for the platform. There is no per-store or per-team gateway configuration.

## Installation

```bash
composer require liberusoftware/payment-core-filament
php artisan migrate
```

The module manager adds `PaymentCoreFilamentPlugin` to the `admin` panel from `module.json`. Without the module manager, add it yourself:

```php
->plugins([\Liberu\Payment\CoreFilament\PaymentCoreFilamentPlugin::make()])
```

## Who may use it

Both pages require the `manage-payment-gateways` ability, and are closed until the host grants it:

```php
Gate::define('manage-payment-gateways', fn ($user) => $user->hasRole('super_admin'));
```

A `Gate::before` callback that allows super administrators, like Filament Shield's, also grants it.

## The Payment gateways page

Each installed gateway has one of these statuses:

| Status | Meaning |
| --- | --- |
| Available | Enabled, configured for its mode, and offered to customers |
| Disabled | Configured, but an administrator has not enabled it |
| Not configured | Required credentials are missing for the current mode; the row names them |
| Cannot take payments | The adapter implements no payment operation, like the unavailable PayPal, Paddle, Adyen, Mollie, Square and GoCardless adapters |
| Module not active | The adapter module is installed but not active in the module manager |

The row actions are: Configure, Test connection, and Enable or Disable. A gateway can be enabled only once it is configured. Disabling a gateway stops it being offered at checkout, but its webhooks are still processed, so payments in flight complete.

## The Configure page

- **Offer this gateway to customers**, and **Test** or **Live** mode.
- **Credentials for each mode.**
  - A secret is never sent back to the browser. Its input is empty, with the last four characters as a placeholder, and leaving it blank keeps the stored value.
  - Credentials are stored encrypted with the application key.
  - A value set in the environment (`PAYMENT_<PROVIDER>_*`, see Payment Core) is shown as fixed and cannot be changed here.
- **Payment methods** the gateway may offer, out of those the adapter supports.
- **Webhook endpoint** to register with the provider. Payment Core refuses that provider's webhooks until its signing secret is set.

The connection test shows the provider's answer with any credential value removed. The result is recorded and shown in the list.
