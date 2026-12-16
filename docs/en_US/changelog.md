# Changelog — Renault EV (`renaultev`)

## v1.0.0 (2026-12-16)
- Initial release of the generic **Renault EV** Jeedom plugin (Renault, Dacia, Mobilize) powered by Python 3 (`renault-api` + `aiohttp`) and PHP 8.
- Isolated Python virtualenv daemon (default port `8096`), hardened credential handling (`0600` config deleted on startup, `X-API-Key`) and 30-min Gigya anti-lockout backoff.
- Dynamic multi-model endpoint handling with configurable charge-stop strategy (`auto` fallback to `schedule_mode` for Zoe).
- **Control & Charge** tab with 3 panels: Charge & Climate, Jeedom Charge Schedules (2 slots + optional SoC auto-stop), and Annual Low-Mileage Insurance Tracking (with one-click current odometer button).
- `startClimateTemp` slider command (`16–26 °C`) with inline temperature selector above the **Clim** button.
- Responsive Dashboard & Mobile widgets: selectable tiles with auto-hide of unsupported metrics, next charge slot next to **Différé**, full weekly schedule on hover, localized last-update timestamp, and custom unplugged/plugged images.
