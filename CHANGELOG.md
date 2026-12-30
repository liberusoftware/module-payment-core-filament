# Changelog

## 1.0.0
- The Payment gateways page lists every installed gateway with whether it is offered to customers and why not. If `liberusoftware/module-manager` is present, it also lists payment adapter modules that are installed but not active.
- Enable and disable gateways, test connections, and see the last test result.
- The Configure page sets activation, test or live mode, per-mode credentials and payment methods, and shows the webhook endpoint. Secret credentials are never sent to the browser: the input shows the last four characters, and leaving it blank keeps the stored value. Values set in the environment are shown as fixed.
- Both pages require the `manage-payment-gateways` ability, which the host grants.
