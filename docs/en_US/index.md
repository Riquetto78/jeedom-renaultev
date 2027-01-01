# Documentation — Jeedom Plugin **Renault EV** (`renaultev`)

The **Renault EV** plugin monitors and controls **Renault**, **Dacia** and **Mobilize** electric and plug-in hybrid vehicles in Jeedom (v4.4 / v4.6+) via the MyRenault / MyDacia API (**Gigya + Kamereon**, powered by [`renault-api`](https://github.com/hacf-fr/renault-api)).

Supports all models exposed by the Renault API: **Zoe (Phase 1 & Phase 2)**, **Megane E-Tech**, **Scenic E-Tech**, **R5 E-Tech**, **Twingo E-Tech**, **Kangoo E-Tech**, **Dacia Spring**, and E-Tech hybrids. Supported endpoints are detected dynamically per vehicle.

---

## 1. Prerequisites

- **Jeedom 4.4+** on Debian 11 (Bullseye) or Debian 12 (Bookworm).
- Active **MyRenault** or **MyDacia** account linked to your vehicle.
- Active connected services subscription (*EV Remote Control* pack) for telemetry and remote commands.

---

## 2. Installation & Plugin Configuration

1. Install the plugin from the **Jeedom Market**.
2. Run **Install dependencies** (creates an isolated Python virtualenv in `resources/venv` with `renault-api` and `aiohttp`).
3. Open **Plugins → Communication → Renault EV** configuration:
   - **Country / Locale** (e.g. `fr_FR`, `en_GB`, `de_DE`, `es_ES`, etc.).
   - **MyRenault / MyDacia Email** and **Password**.
   - **Kamereon Account ID (optional)**: leave blank for automatic detection.
   - Click **Test connection**, then **Save**.
   - **Python daemon port**: defaults to `8096` (coexists cleanly with `khgev` on `8095`).
4. Start the **Local** daemon.

> **Gigya anti-lockout protection**: the daemon relies on automatic Kamereon JWT refresh without forcing repeated `accounts.login` calls, and automatically enables a **30-minute safety backoff** on Gigya `403042` / `403120` errors.

---

## 3. Vehicle Configuration & Tabs

Create a device under **Plugins → Communication → Renault EV** and configure its **4 tabs**:

- **Equipment**: select vehicle VIN, upload custom unplugged/plugged images (`*_branchee.*` auto-switching), choose which metric tiles to display (unavailable metrics are automatically hidden), set refresh & live-mode intervals.
- **Control & Charge** (3 panels):
  - **Charge & Climate**: vehicle charge mode (`always_charging` / `schedule_mode`), configurable stop-charge strategy (`auto` with `schedule_mode` fallback for Zoe, `native_only`, `schedule_only`), native max SoC limit (compatible models), climate target temperature (`16–26 °C`).
  - **Jeedom Charge Schedule**: 2 independent time windows managed by Jeedom + optional **Auto-stop at SoC (%)** limit (ideal for Zoe).
  - **Low-mileage Insurance Tracking**: contract anniversary date (current annual period computed automatically), starting odometer (with **Current km** one-click button), annual mileage allowance, alert threshold (`+ %`), computed locally with 0 API calls.
- **Commands**: all info & action commands, including `startClimateTemp` slider (`16–26 °C`).
- **Live Mode**: ready-to-use HTTP URLs (`liveStart` / `liveStop`).

---

## 4. Known Renault API Limitations

- **Battery SoH**: not exposed by Renault's Kamereon cloud API.
- **Zoe Phase 2 (ZE50)**: battery temperature, external temperature, lock status and native SoC limits are not returned by Renault; corresponding tiles are hidden automatically.

---

## About Development

This plugin's code was generated with AI under the author's supervision.

## Support Development

This plugin is free and open-source. If you find it useful and want to support ongoing maintenance and updates:

[![ko-fi](https://ko-fi.com/img/githubbutton_sm.svg)](https://ko-fi.com/riquet78)
