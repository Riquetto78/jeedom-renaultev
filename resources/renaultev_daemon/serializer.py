"""Pure serialization helpers for renault-api Kamereon data objects."""

from __future__ import annotations

import datetime as dt
from typing import Any


def _round_num(val: Any, digits: int = 2) -> float | None:
    if val is None:
        return None
    try:
        return round(float(val), digits)
    except (TypeError, ValueError):
        return None


def _to_int(val: Any) -> int | None:
    if val is None:
        return None
    try:
        return int(round(float(val)))
    except (TypeError, ValueError):
        return None


def _to_iso(val: Any) -> str | None:
    if val is None:
        return None
    if isinstance(val, dt.datetime):
        return val.isoformat()
    if isinstance(val, dt.time):
        return val.strftime("%H:%M")
    s = str(val).strip()
    return s if s else None


def _attr(obj: Any, *names: str) -> Any:
    """Safely read attribute or dict key from obj across renault-api versions."""
    if obj is None:
        return None
    for name in names:
        if isinstance(obj, dict):
            if name in obj and obj[name] is not None:
                return obj[name]
        else:
            val = getattr(obj, name, None)
            if val is not None:
                return val
    return None


def _extract_label(val: Any) -> str | None:
    if val is None:
        return None
    if isinstance(val, str):
        return val.strip() or None
    label = _attr(val, "label", "name", "code")
    return str(label).strip() if label else None


def normalize_power_kw(raw_power: Any, model_code: str | None = None) -> float | None:
    """Normalize chargingInstantaneousPower to kW.

    Older Zoe Ph1 / some models report Watts (e.g. 7400 or 22000) while
    Zoe Ph2 / Megane / newer models report kW (e.g. 7.4 or 22.0 or 130.0).
    Values > 350 are safely treated as Watts and divided by 1000.
    """
    if raw_power is None:
        return None
    try:
        p = float(raw_power)
    except (TypeError, ValueError):
        return None
    if p < 0:
        return 0.0
    if p > 350.0:
        return round(p / 1000.0, 2)
    return round(p, 2)


def is_plugged_from_status(plug_status: Any) -> bool | None:
    if plug_status is None:
        return None
    try:
        code = int(float(plug_status))
    except (TypeError, ValueError):
        s = str(plug_status).strip().lower()
        if s in ("plugged", "plugged_in", "true", "1"):
            return True
        if s in ("unplugged", "false", "0"):
            return False
        return None
    # Kamereon: 0 = unplugged, 1 = plugged, -1 = error/unknown
    if code == 1:
        return True
    if code == 0:
        return False
    return None


def is_charging_from_status(charging_status: Any) -> bool | None:
    if charging_status is None:
        return None
    try:
        code = float(charging_status)
    except (TypeError, ValueError):
        s = str(charging_status).strip().lower()
        if s in ("charging", "charge_in_progress", "true", "1", "1.0"):
            return True
        if s in ("not_in_charge", "waiting_for_planned_charge", "charge_ended", "false", "0", "0.0"):
            return False
        return None
    # Kamereon: 1.0 = charging; 0.0 / 0.1 / 0.2 / 0.3 / 0.4 = not actively charging; <0 = unavailable/error
    if code == 1.0:
        return True
    if code >= 0.0:
        return False
    return None


def serialize_vehicle_link(link: Any) -> dict[str, Any]:
    """Serialize a KamereonVehiclesLink into a vehicle summary dict."""
    vin = _attr(link, "vin")
    details = _attr(link, "vehicleDetails")
    brand = _extract_label(_attr(details, "brand"))
    model = _extract_label(_attr(details, "model"))
    model_code = _attr(_attr(details, "model"), "code") if details is not None else None
    energy = _extract_label(_attr(details, "energy"))
    reg_num = _attr(details, "registrationNumber")
    radio_type = _extract_label(_attr(details, "radioType"))

    display_name = " ".join(part for part in (brand, model) if part) or str(vin or "Renault EV")
    return {
        "vin": vin,
        "name": display_name,
        "brand": brand,
        "model": model,
        "model_code": str(model_code) if model_code else None,
        "registration_number": str(reg_num) if reg_num else None,
        "energy": energy,
        "radio_type": radio_type,
    }


def _pick_latest_timestamp(*timestamps: Any) -> str | None:
    valid = [_to_iso(t) for t in timestamps if _to_iso(t)]
    if not valid:
        return None
    # ISO-8601 strings compare chronologically when formatted consistently
    return max(valid)


def _parse_kamereon_utc_time(start_str: str) -> tuple[int, int] | None:
    s = str(start_str or "").strip().upper()
    if s.startswith("T"):
        s = s[1:]
    if s.endswith("Z"):
        s = s[:-1]
    parts = s.split(":")
    if len(parts) < 2:
        return None
    try:
        h, m = int(parts[0]), int(parts[1])
        if 0 <= h <= 23 and 0 <= m <= 59:
            return h, m
    except ValueError:
        return None
    return None


def _format_schedules_summary(charging_settings: Any) -> str | None:
    if charging_settings is None:
        return None
    schedules = _attr(charging_settings, "schedules")
    if not isinstance(schedules, list) or not schedules:
        return None

    days_meta = [
        ("monday", 0),
        ("tuesday", 1),
        ("wednesday", 2),
        ("thursday", 3),
        ("friday", 4),
        ("saturday", 5),
        ("sunday", 6),
    ]
    day_names_fr = ["Lundi", "Mardi", "Mercredi", "Jeudi", "Vendredi", "Samedi", "Dimanche"]

    entries: list[tuple[int, int, str]] = []
    seen: set[tuple[int, str, str]] = set()
    for sched in schedules:
        if not _attr(sched, "activated"):
            continue
        for day_attr, day_idx in days_meta:
            day_obj = _attr(sched, day_attr)
            if day_obj is None:
                continue
            start_raw = _attr(day_obj, "startTime")
            dur_raw = _attr(day_obj, "duration")
            hm = _parse_kamereon_utc_time(start_raw)
            if hm is None:
                continue
            try:
                dur_min = int(dur_raw) if dur_raw is not None else 0
            except (TypeError, ValueError):
                dur_min = 0

            # Kamereon EasyLink (Zoé) met un suffixe 'Z' sur des heures déjà en heure locale véhicule
            start_min_total = hm[0] * 60 + hm[1]
            end_min_total = (start_min_total + max(0, dur_min)) % 1440
            start_txt = f"{hm[0]:02d}:{hm[1]:02d}"
            end_txt = f"{end_min_total // 60:02d}:{end_min_total % 60:02d}"
            key = (day_idx, start_txt, end_txt)
            if key in seen:
                continue
            seen.add(key)
            line = f"{day_names_fr[day_idx]} : {start_txt} - {end_txt}" if dur_min > 0 else f"{day_names_fr[day_idx]} : {start_txt}"
            entries.append((day_idx, start_min_total, line))

    if not entries:
        return None
    entries.sort(key=lambda item: (item[0], item[1]))
    return "\n".join(item[2] for item in entries)


def serialize_vehicle_state(
    meta: dict[str, Any],
    battery: Any = None,
    cockpit: Any = None,
    location: Any = None,
    hvac: Any = None,
    charge_mode: Any = None,
    charging_settings: Any = None,
    lock_status: Any = None,
    soc_levels: Any = None,
) -> dict[str, Any]:
    """Build unified Jeedom state payload from optional Kamereon endpoint responses."""
    plug_raw = _attr(battery, "plugStatus")
    chg_raw = _attr(battery, "chargingStatus")
    is_plugged = is_plugged_from_status(plug_raw)
    is_charging = is_charging_from_status(chg_raw)

    cap_raw = _round_num(_attr(battery, "batteryCapacity"), 2)
    capacity_kwh = cap_raw if (cap_raw is not None and cap_raw > 0) else None
    remain_raw = _round_num(_attr(battery, "batteryAvailableEnergy"), 2)
    remain_kwh = remain_raw if (remain_raw is not None and remain_raw >= 0) else None

    power_kw = normalize_power_kw(
        _attr(battery, "chargingInstantaneousPower"),
        meta.get("model_code"),
    )

    mode_str = _attr(charge_mode, "chargeMode") or _attr(charging_settings, "mode")
    if mode_str is not None:
        mode_str = str(mode_str).strip()

    hvac_raw = _attr(hvac, "hvacStatus")
    hvac_active: bool | None = None
    if hvac_raw is not None:
        hvac_s = str(hvac_raw).strip().lower()
        if hvac_s in ("on", "true", "1", "active"):
            hvac_active = True
        elif hvac_s in ("off", "false", "0", "inactive", "unavailable"):
            hvac_active = False

    lock_raw = _attr(lock_status, "lockStatus")
    locked: bool | None = None
    if lock_raw is not None:
        lock_s = str(lock_raw).strip().lower()
        if lock_s == "locked":
            locked = True
        elif lock_s == "unlocked":
            locked = False

    lat = _round_num(_attr(location, "gpsLatitude"), 6)
    lon = _round_num(_attr(location, "gpsLongitude"), 6)
    if lat == 0 and lon == 0:
        lat, lon = None, None

    soc_min = _to_int(_attr(soc_levels, "socMin"))
    soc_max = _to_int(_attr(soc_levels, "socTarget", "socMax"))

    updated_at = _pick_latest_timestamp(
        _attr(battery, "timestamp"),
        _attr(location, "lastUpdateTime"),
        _attr(lock_status, "lastUpdateTime"),
        _attr(hvac, "lastUpdateTime"),
    )

    return {
        "meta": meta,
        "battery": {
            "hv_pct": _to_int(_attr(battery, "batteryLevel")),
            "remain_kwh": remain_kwh,
            "capacity_kwh": capacity_kwh,
            "temp_c": _round_num(_attr(battery, "batteryTemperature"), 1),
        },
        "charging": {
            "is_plugged_in": is_plugged,
            "is_charging": is_charging,
            "plug_status_code": _to_int(plug_raw),
            "charging_status_code": _round_num(chg_raw, 2),
            "power_kw": power_kw,
            "est_remaining_min": _to_int(_attr(battery, "chargingRemainingTime")),
            "charge_mode": mode_str,
            "soc_min_pct": soc_min,
            "soc_max_pct": soc_max,
            "schedules_summary": _format_schedules_summary(charging_settings),
        },
        "driving": {
            "odometer": _round_num(_attr(cockpit, "totalMileage"), 1),
            "range_ev": _to_int(_attr(battery, "batteryAutonomy")),
            "range_fuel": _to_int(_attr(cockpit, "fuelAutonomy")),
            "fuel_quantity": _round_num(_attr(cockpit, "fuelQuantity"), 1),
        },
        "climate": {
            "active": hvac_active,
            "status_raw": str(hvac_raw) if hvac_raw is not None else None,
            "external_temp": _round_num(_attr(hvac, "externalTemperature"), 1),
            "internal_temp": _round_num(_attr(hvac, "internalTemperature"), 1),
            "next_start": _to_iso(_attr(hvac, "nextHvacStartDate")),
        },
        "chassis": {
            "locked": locked,
        },
        "location": {
            "latitude": lat,
            "longitude": lon,
        },
        "updated_at": updated_at,
    }
