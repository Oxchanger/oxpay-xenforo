# OxPay Crypto Payment Provider for XenForo 2.2 / 2.3

Accept global cryptocurrency payments — **USDT (TRC-20, TON, BEP-20, Polygon, Arbitrum, ERC-20), USDC, TON, SOL, BTC**, and more — natively in **XenForo 2.2 and 2.3** for User Upgrades and purchasables via **OxPay by OxWallet / OxLabs**.

- **Website:** https://oxwallet.app/oxpay
- **Repository:** https://github.com/Oxchanger/oxpay-xenforo
- **Add-on ID:** `OxLabs/OxPay`
- **License:** MIT

## Features

- Native XenForo 2.2 / 2.3 Payment Provider (`OxLabs\OxPay\Payment\OxPay extends XF\Payment\AbstractProvider`)
- Automatic `xf_payment_provider` registration & cleanup via `Setup.php`
- Admin Control Panel profile form template (`payment_profile_oxpay`)
- Supports Non-Custodial (Direct to Merchant Wallet) and Custodial (OxPay Merchant Vault) modes
- Strict HMAC-SHA256 webhook verification (`X-OxPay-Timestamp` + `.` + raw body, verified via `hash_equals`)
- Idempotent payment completion via `XF:PaymentProviderLog` duplicate transaction checks
- Supports `webhook.test`, `PAID`, `OVERPAID`, `PARTIALLY_PAID`, `EXPIRED`, and `FAILED` statuses
- Includes `getInvoice()` helper for `GET /v1/pay/invoices/{invoiceCode}`

## Requirements

- XenForo 2.2.0 or 2.3.x
- PHP 7.4+ / 8.x
- An OxPay merchant account at [oxwallet.app/oxpay](https://oxwallet.app/oxpay)

## Installation

1. Upload `src/addons/OxLabs/OxPay/` to your XenForo installation root:
   ```
   src/addons/OxLabs/OxPay/
   ├── addon.json
   ├── Setup.php
   ├── Payment/OxPay.php
   └── _data/templates.xml
   ```
2. In your XenForo Admin Control Panel, go to **Add-ons** and install **OxPay Crypto Payment Gateway**.
3. Go to **Setup -> Payment profiles -> Add payment profile** and choose **OxPay Crypto Payment Gateway**.
4. Configure:
   - **OxPay API Base URL:** `https://oxwallet.app`
   - **OxPay API Key:** Your `oxp_live_...` or `oxp_test_...` API key
   - **Webhook Secret:** Your OxPay HMAC-SHA256 webhook secret
   - **Custody Mode:** Store Default, Non-Custodial, or Custodial
5. In your OxPay Merchant Dashboard, set the Webhook URL to:
   ```
   https://your-forum-domain.com/payment_callback.php?_xfProvider=oxpay
   ```
6. Send a test webhook from OxPay to confirm `{"ok": true, "message": "OxPay XenForo webhook verified"}`.

<!-- oxpay-seo-links-v1 -->
## Merchant Resources & Comparisons

- **Simple Flat Pricing (0% Direct Non-Custodial, 0.5% flat Vault):** [OxPay Merchant Hub](https://oxwallet.app/oxpay?utm_source=github&utm_campaign=plugin_xenforo)
- **Migrating from Custodial Gateways:** [OxPay vs Cryptomus & NOWPayments (No-KYC Comparison)](https://oxwallet.app/cryptomus-alternative?utm_source=github&utm_campaign=plugin_xenforo)
- **No-Code Invoices & Telegram Billing:** [Hosted Crypto Payment Links (`/paylink`)](https://oxwallet.app/crypto-payment-links?utm_source=github&utm_campaign=plugin_xenforo)
- **Instant Multi-Chain Swaps (USDT, BTC, XMR, TON, SOL):** [No-KYC Crypto Swap](https://oxwallet.app/no-kyc-crypto-swap?utm_source=github&utm_campaign=plugin_xenforo)
- **All 25 Official MIT Plugins:** [Oxchanger/oxpay-plugins](https://github.com/Oxchanger/oxpay-plugins)

## License

Released under the [MIT License](LICENSE). Copyright (c) 2026 OxWallet / OxLabs.
