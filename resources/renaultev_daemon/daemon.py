#!/usr/bin/env python3
"""Renault EV Jeedom Python daemon powered by renault-api."""

from __future__ import annotations

import argparse
import asyncio
import datetime as dt
import json
import logging
import os
import signal
import sys
import time
from pathlib import Path
from typing import Any

import aiohttp
from aiohttp import web

from serializer import serialize_vehicle_link, serialize_vehicle_state

logging.basicConfig(
    level=logging.INFO,
    format="[%(asctime)s][%(levelname)s] %(message)s",
    datefmt="%Y-%m-%d %H:%M:%S",
)
LOG = logging.getLogger("renaultev_daemon")


def _import_renault_client() -> Any:
    from renault_api.renault_client import RenaultClient  # type: ignore

    return RenaultClient


class RenaultDaemonService:
    """Async renault-api wrapper with transparent re-authentication and multi-model tolerance."""

    def __init__(self, cfg: dict[str, Any]) -> None:
        self.locale = str(cfg.get("locale", "fr_FR") or "fr_FR")
        self.username = str(cfg.get("username", ""))
        self.password = str(cfg.get("password", ""))
        self.configured_account_id = str(cfg.get("account_id", "") or "").strip()
        self.apikey = str(cfg.get("apikey", ""))
        self.port = int(cfg.get("port", 8096))

        self.lock = asyncio.Lock()
        self._session: aiohttp.ClientSession | None = None
        self._client: Any = None
        self._account_id: str | None = self.configured_account_id or None
        self._account: Any = None
        self._vehicle_meta_cache: dict[str, dict[str, Any]] = {}
        self._logged_in_at: float = 0.0
        self._auth_backoff_until: float = 0.0
        self.last_refresh_at: str | None = None
        self.last_error: str = ""

    async def close(self) -> None:
        if self._session is not None and not self._session.closed:
            await self._session.close()
        self._session = None
        self._client = None
        self._account = None

    async def _ensure_session(self) -> aiohttp.ClientSession:
        if self._session is None or self._session.closed:
            timeout = aiohttp.ClientTimeout(total=35)
            self._session = aiohttp.ClientSession(timeout=timeout)
        return self._session

    async def _select_account(self, client: Any, preferred_id: str = "") -> tuple[str, Any, list[dict[str, Any]]]:
        person = await client.get_person()
        accounts = getattr(person, "accounts", None) or []
        if not accounts:
            raise RuntimeError("Aucun compte Kamereon trouvé pour cet utilisateur MyRenault.")

        # Priorité : compte configuré > comptes MYRENAULT actifs > autres comptes actifs
        ordered: list[Any] = []
        if preferred_id:
            for acc in accounts:
                if getattr(acc, "accountId", None) == preferred_id:
                    ordered.append(acc)
        for acc in accounts:
            if acc not in ordered and str(getattr(acc, "accountType", "")).upper() == "MYRENAULT":
                ordered.append(acc)
        for acc in accounts:
            if acc not in ordered:
                ordered.append(acc)

        fallback: tuple[str, Any, list[dict[str, Any]]] | None = None
        for acc in ordered:
            acc_id = getattr(acc, "accountId", None)
            if not acc_id:
                continue
            try:
                api_acc = await client.get_api_account(acc_id)
                vresp = await api_acc.get_vehicles()
                links = getattr(vresp, "vehicleLinks", None) or []
                summaries = [serialize_vehicle_link(lk) for lk in links if getattr(lk, "vin", None)]
                if summaries or acc_id == preferred_id:
                    return str(acc_id), api_acc, summaries
                if fallback is None:
                    fallback = (str(acc_id), api_acc, summaries)
            except Exception as exc:  # noqa: BLE001
                LOG.debug("Compte %s ignoré (%s)", acc_id, exc)
                continue

        if fallback is not None:
            return fallback
        raise RuntimeError("Impossible d'accéder à un compte Kamereon valide.")

    @staticmethod
    def _is_auth_lockout_or_bad_creds(exc: Exception) -> bool:
        msg = str(exc)
        return any(code in msg for code in ("403120", "403042", "Account temporarily locked", "invalid loginID"))

    async def _ensure_authenticated(self, force_login: bool = False) -> Any:
        # Laisser renault-api renouveler le JWT Kamereon via le jeton Gigya sans forcer accounts.login
        if not force_login and self._account is not None:
            return self._account

        now = time.time()
        if now < self._auth_backoff_until:
            remaining_min = max(1, int((self._auth_backoff_until - now + 59) // 60))
            raise RuntimeError(
                f"Pause sécurité Gigya active ({remaining_min} min restantes) suite à une erreur d'authentification."
            )

        if not self.username or not self.password:
            raise RuntimeError("Identifiants MyRenault non configurés.")

        session = await self._ensure_session()
        RenaultClient = _import_renault_client()
        client = RenaultClient(websession=session, locale=self.locale)
        try:
            await client.session.login(self.username, self.password)
        except Exception as exc:
            if self._is_auth_lockout_or_bad_creds(exc):
                self._auth_backoff_until = time.time() + 1800  # 30 min backoff
                LOG.warning("Erreur Gigya (%s) : pause authentification 30 min activée.", exc)
            raise

        acc_id, api_acc, summaries = await self._select_account(client, self.configured_account_id)

        self._client = client
        self._account_id = acc_id
        self._account = api_acc
        self._logged_in_at = time.time()
        self._auth_backoff_until = 0.0
        for item in summaries:
            if item.get("vin"):
                self._vehicle_meta_cache[item["vin"]] = item
        return self._account

    async def test_login(self, params: dict[str, Any]) -> dict[str, Any]:
        locale = str(params.get("locale") or self.locale or "fr_FR")
        username = str(params.get("username") or self.username or "")
        password = str(params.get("password") or self.password or "")
        account_id = str(params.get("account_id") or "").strip()

        if not username or not password:
            raise RuntimeError("Email et mot de passe requis.")

        RenaultClient = _import_renault_client()
        timeout = aiohttp.ClientTimeout(total=35)
        async with aiohttp.ClientSession(timeout=timeout) as tmp_session:
            client = RenaultClient(websession=tmp_session, locale=locale)
            await client.session.login(username, password)
            acc_id, _api_acc, summaries = await self._select_account(client, account_id)

        return {
            "ok": True,
            "account_id": acc_id,
            "vehicles_count": len(summaries),
            "vehicles": summaries,
        }

    async def list_vehicles(self) -> list[dict[str, Any]]:
        async with self.lock:
            account = await self._ensure_authenticated()
            vresp = await account.get_vehicles()
            links = getattr(vresp, "vehicleLinks", None) or []
            summaries = [serialize_vehicle_link(lk) for lk in links if getattr(lk, "vin", None)]
            for item in summaries:
                if item.get("vin"):
                    self._vehicle_meta_cache[item["vin"]] = item
            return summaries

    async def _safe_call(self, vehicle: Any, method_name: str) -> Any:
        fn = getattr(vehicle, method_name, None)
        if fn is None:
            return None
        try:
            return await fn()
        except Exception as exc:  # noqa: BLE001
            LOG.debug("Endpoint %s non disponible/erreur pour %s : %s", method_name, getattr(vehicle, "vin", "?"), exc)
            return None

    async def _get_vehicle(self, vin: str, force_login: bool = False) -> Any:
        account = await self._ensure_authenticated(force_login=force_login)
        return await account.get_api_vehicle(vin)

    async def get_vehicle_status(self, vin: str) -> dict[str, Any]:
        async with self.lock:
            try:
                vehicle = await self._get_vehicle(vin)
                battery = await self._safe_call(vehicle, "get_battery_status")
            except Exception as exc:
                if self._is_auth_lockout_or_bad_creds(exc) or time.time() < self._auth_backoff_until:
                    raise
                # Re-tentative unique après reconnexion fraîche (ex. session expirée)
                vehicle = await self._get_vehicle(vin, force_login=True)
                battery = await self._safe_call(vehicle, "get_battery_status")

            if vin not in self._vehicle_meta_cache:
                try:
                    vresp = await self._account.get_vehicles()
                    for lk in getattr(vresp, "vehicleLinks", None) or []:
                        item = serialize_vehicle_link(lk)
                        if item.get("vin"):
                            self._vehicle_meta_cache[item["vin"]] = item
                except Exception:  # noqa: BLE001
                    pass

            cockpit = await self._safe_call(vehicle, "get_cockpit")
            location = await self._safe_call(vehicle, "get_location")
            hvac = await self._safe_call(vehicle, "get_hvac_status")
            charge_mode = await self._safe_call(vehicle, "get_charge_mode")
            charging_settings = await self._safe_call(vehicle, "get_charging_settings")
            lock_status = await self._safe_call(vehicle, "get_lock_status")
            soc_levels = await self._safe_call(vehicle, "get_battery_soc")
            if soc_levels is None:
                soc_levels = await self._safe_call(vehicle, "get_battery_soc_levels")

            if all(x is None for x in (battery, cockpit, location, hvac, charge_mode, lock_status)):
                raise RuntimeError(f"Aucune donnée remontée par Kamereon pour le VIN {vin}.")

            meta = self._vehicle_meta_cache.get(vin, {"vin": vin, "name": vin})
            self.last_refresh_at = dt.datetime.now(dt.timezone.utc).isoformat()
            self.last_error = ""
            return serialize_vehicle_state(
                meta=meta,
                battery=battery,
                cockpit=cockpit,
                location=location,
                hvac=hvac,
                charge_mode=charge_mode,
                charging_settings=charging_settings,
                lock_status=lock_status,
                soc_levels=soc_levels,
            )

    async def start_charge(self, vin: str, ensure_always: bool = True) -> dict[str, Any]:
        async with self.lock:
            vehicle = await self._get_vehicle(vin)
            mode_switched = False
            if ensure_always and hasattr(vehicle, "set_charge_mode"):
                try:
                    await vehicle.set_charge_mode("always_charging")
                    mode_switched = True
                except Exception as exc:  # noqa: BLE001
                    LOG.debug("set_charge_mode('always_charging') ignoré sur %s : %s", vin, exc)

            # Essai set_charge_start (standard Zoé/Kamereon), puis set_charge_resume si dispo
            last_err: Exception | None = None
            for method_name in ("set_charge_start", "set_charge_resume"):
                fn = getattr(vehicle, method_name, None)
                if fn is None:
                    continue
                try:
                    await fn()
                    return {"ok": True, "method": method_name, "mode_switched": mode_switched}
                except Exception as exc:  # noqa: BLE001
                    last_err = exc
                    LOG.warning("%s a échoué pour %s : %s", method_name, vin, exc)

            if mode_switched:
                return {"ok": True, "method": "always_charging_only", "mode_switched": True}
            raise RuntimeError(f"Échec démarrage de charge : {last_err}")

    async def stop_charge(self, vin: str, strategy: str = "auto") -> dict[str, Any]:
        strategy = (strategy or "auto").strip().lower()
        async with self.lock:
            vehicle = await self._get_vehicle(vin)

            if strategy == "schedule_only":
                await vehicle.set_charge_mode("schedule_mode")
                return {"ok": True, "method": "schedule_mode"}

            last_err: Exception | None = None
            for method_name in ("set_charge_stop", "set_charge_pause"):
                fn = getattr(vehicle, method_name, None)
                if fn is None:
                    continue
                try:
                    await fn()
                    return {"ok": True, "method": method_name}
                except Exception as exc:  # noqa: BLE001
                    last_err = exc
                    LOG.info("%s non accepté sur %s : %s", method_name, vin, exc)

            if strategy == "auto" and hasattr(vehicle, "set_charge_mode"):
                LOG.info("Fallback arrêt charge vers schedule_mode pour %s", vin)
                await vehicle.set_charge_mode("schedule_mode")
                return {
                    "ok": True,
                    "method": "schedule_mode_fallback",
                    "native_error": str(last_err) if last_err else None,
                }

            raise RuntimeError(f"Échec arrêt de charge (stratégie={strategy}) : {last_err}")

    async def set_charge_mode(self, vin: str, mode: str) -> dict[str, Any]:
        if mode not in ("always_charging", "schedule_mode"):
            raise ValueError(f"Mode de charge invalide : {mode}")
        async with self.lock:
            vehicle = await self._get_vehicle(vin)
            await vehicle.set_charge_mode(mode)
            return {"ok": True, "mode": mode}

    async def set_charge_limits(self, vin: str, soc_min: int | None, soc_max: int) -> dict[str, Any]:
        async with self.lock:
            vehicle = await self._get_vehicle(vin)
            min_val = int(soc_min) if soc_min is not None else 20
            fn_new = getattr(vehicle, "set_battery_soc", None)
            if fn_new is not None:
                await fn_new(min=min_val, target=int(soc_max))
                return {"ok": True, "soc_min": min_val, "soc_max": int(soc_max)}
            fn_old = getattr(vehicle, "set_battery_soc_levels", None)
            if fn_old is not None:
                await fn_old(min_val, int(soc_max))
                return {"ok": True, "soc_min": min_val, "soc_max": int(soc_max)}
            raise RuntimeError("La limite de charge SoC n'est pas supportée par cette version de renault-api.")

    async def start_climate(self, vin: str, temperature: float = 21.0) -> dict[str, Any]:
        async with self.lock:
            vehicle = await self._get_vehicle(vin)
            await vehicle.set_ac_start(temperature=float(temperature))
            return {"ok": True, "temperature": float(temperature)}

    async def stop_climate(self, vin: str) -> dict[str, Any]:
        async with self.lock:
            vehicle = await self._get_vehicle(vin)
            await vehicle.set_ac_stop()
            return {"ok": True}

    async def horn_lights(self, vin: str, target: str = "lights") -> dict[str, Any]:
        async with self.lock:
            vehicle = await self._get_vehicle(vin)
            if target == "horn" and hasattr(vehicle, "start_horn"):
                await vehicle.start_horn()
                return {"ok": True, "target": "horn"}
            if target == "lights" and hasattr(vehicle, "start_lights"):
                await vehicle.start_lights()
                return {"ok": True, "target": "lights"}
            if target == "horn_and_lights" and hasattr(vehicle, "start_horn") and hasattr(vehicle, "start_lights"):
                await vehicle.start_lights()
                await vehicle.start_horn()
                return {"ok": True, "target": "horn_and_lights"}
            fn = getattr(vehicle, "start_horn_lights", None)
            if fn is None:
                raise RuntimeError("Commande klaxon/feux non supportée par ce modèle ou cette version de renault-api.")
            await fn(target=target)
            return {"ok": True, "target": target}


def create_app(service: RenaultDaemonService) -> web.Application:
    @web.middleware
    async def auth_middleware(request: web.Request, handler: Any) -> web.StreamResponse:
        if request.path != "/health" and service.apikey:
            provided = request.headers.get("X-API-Key", "")
            if provided != service.apikey:
                return web.json_response({"ok": False, "error": "Unauthorized"}, status=401)
        return await handler(request)

    app = web.Application(middlewares=[auth_middleware])

    async def _on_cleanup(_app: web.Application) -> None:
        await service.close()

    app.on_cleanup.append(_on_cleanup)

    async def handle_health(_request: web.Request) -> web.Response:
        return web.json_response(
            {
                "ok": True,
                "locale": service.locale,
                "account_id": service._account_id,
                "last_refresh_at": service.last_refresh_at,
                "last_error": service.last_error,
            }
        )

    async def handle_test_login(request: web.Request) -> web.Response:
        try:
            body = await request.json() if request.can_read_body else {}
            res = await service.test_login(body)
            return web.json_response(res)
        except Exception as exc:  # noqa: BLE001
            LOG.error("test-login failed: %s", exc)
            return web.json_response({"ok": False, "error": str(exc)}, status=500)

    async def handle_vehicles(_request: web.Request) -> web.Response:
        try:
            vehicles = await service.list_vehicles()
            return web.json_response({"ok": True, "vehicles": vehicles})
        except Exception as exc:  # noqa: BLE001
            service.last_error = str(exc)
            LOG.error("vehicles failed: %s", exc)
            return web.json_response({"ok": False, "error": str(exc)}, status=500)

    async def handle_status(request: web.Request) -> web.Response:
        vin = request.match_info["vin"]
        try:
            data = await service.get_vehicle_status(vin)
            return web.json_response({"ok": True, "data": data})
        except Exception as exc:  # noqa: BLE001
            service.last_error = str(exc)
            LOG.error("status(%s) failed: %s", vin, exc)
            return web.json_response({"ok": False, "error": str(exc)}, status=500)

    async def handle_charge_start(request: web.Request) -> web.Response:
        vin = request.match_info["vin"]
        try:
            body = await request.json() if request.can_read_body else {}
            ensure_always = bool(body.get("ensure_always", True))
            res = await service.start_charge(vin, ensure_always=ensure_always)
            return web.json_response(res)
        except Exception as exc:  # noqa: BLE001
            LOG.error("charge/start(%s) failed: %s", vin, exc)
            return web.json_response({"ok": False, "error": str(exc)}, status=500)

    async def handle_charge_stop(request: web.Request) -> web.Response:
        vin = request.match_info["vin"]
        try:
            body = await request.json() if request.can_read_body else {}
            strategy = str(body.get("strategy", "auto"))
            res = await service.stop_charge(vin, strategy=strategy)
            return web.json_response(res)
        except Exception as exc:  # noqa: BLE001
            LOG.error("charge/stop(%s) failed: %s", vin, exc)
            return web.json_response({"ok": False, "error": str(exc)}, status=500)

    async def handle_charge_mode(request: web.Request) -> web.Response:
        vin = request.match_info["vin"]
        try:
            body = await request.json() if request.can_read_body else {}
            mode = str(body.get("mode", "always_charging"))
            res = await service.set_charge_mode(vin, mode)
            return web.json_response(res)
        except Exception as exc:  # noqa: BLE001
            LOG.error("charge/mode(%s) failed: %s", vin, exc)
            return web.json_response({"ok": False, "error": str(exc)}, status=500)

    async def handle_charge_limits(request: web.Request) -> web.Response:
        vin = request.match_info["vin"]
        try:
            body = await request.json() if request.can_read_body else {}
            soc_min = body.get("min")
            soc_max = int(body.get("max", 80))
            res = await service.set_charge_limits(vin, soc_min, soc_max)
            return web.json_response(res)
        except Exception as exc:  # noqa: BLE001
            LOG.error("charge/limits(%s) failed: %s", vin, exc)
            return web.json_response({"ok": False, "error": str(exc)}, status=500)

    async def handle_climate_start(request: web.Request) -> web.Response:
        vin = request.match_info["vin"]
        try:
            body = await request.json() if request.can_read_body else {}
            temp = float(body.get("temperature", 21.0))
            res = await service.start_climate(vin, temperature=temp)
            return web.json_response(res)
        except Exception as exc:  # noqa: BLE001
            LOG.error("climate/start(%s) failed: %s", vin, exc)
            return web.json_response({"ok": False, "error": str(exc)}, status=500)

    async def handle_climate_stop(request: web.Request) -> web.Response:
        vin = request.match_info["vin"]
        try:
            res = await service.stop_climate(vin)
            return web.json_response(res)
        except Exception as exc:  # noqa: BLE001
            LOG.error("climate/stop(%s) failed: %s", vin, exc)
            return web.json_response({"ok": False, "error": str(exc)}, status=500)

    async def handle_horn_lights(request: web.Request) -> web.Response:
        vin = request.match_info["vin"]
        try:
            body = await request.json() if request.can_read_body else {}
            target = str(body.get("target", "lights"))
            res = await service.horn_lights(vin, target=target)
            return web.json_response(res)
        except Exception as exc:  # noqa: BLE001
            LOG.error("horn-lights(%s) failed: %s", vin, exc)
            return web.json_response({"ok": False, "error": str(exc)}, status=500)

    app.router.add_get("/health", handle_health)
    app.router.add_post("/test-login", handle_test_login)
    app.router.add_get("/vehicles", handle_vehicles)
    app.router.add_get("/vehicles/{vin}/status", handle_status)
    app.router.add_post("/vehicles/{vin}/charge/start", handle_charge_start)
    app.router.add_post("/vehicles/{vin}/charge/stop", handle_charge_stop)
    app.router.add_post("/vehicles/{vin}/charge/mode", handle_charge_mode)
    app.router.add_post("/vehicles/{vin}/charge/limits", handle_charge_limits)
    app.router.add_post("/vehicles/{vin}/climate/start", handle_climate_start)
    app.router.add_post("/vehicles/{vin}/climate/stop", handle_climate_stop)
    app.router.add_post("/vehicles/{vin}/horn-lights", handle_horn_lights)
    return app


def _load_and_delete_config(path: str) -> dict[str, Any]:
    p = Path(path)
    data = json.loads(p.read_text(encoding="utf-8"))
    try:
        p.unlink()
    except OSError:
        pass
    return data


def main() -> int:
    parser = argparse.ArgumentParser(description="Renault EV Jeedom Daemon")
    parser.add_argument("--config", required=True, help="Path to 0600 JSON config file")
    parser.add_argument("--pid", required=True, help="Path to PID file")
    args = parser.parse_args()

    cfg = _load_and_delete_config(args.config)
    pid_path = Path(args.pid)
    pid_path.parent.mkdir(parents=True, exist_ok=True)
    pid_path.write_text(str(os.getpid()), encoding="utf-8")

    service = RenaultDaemonService(cfg)
    app = create_app(service)

    LOG.info(
        "Starting Renault EV daemon on 127.0.0.1:%s (locale=%s)",
        service.port,
        service.locale,
    )
    try:
        web.run_app(app, host="127.0.0.1", port=service.port, print=None, handle_signals=True)
    finally:
        try:
            pid_path.unlink(missing_ok=True)
        except OSError:
            pass
    return 0


if __name__ == "__main__":
    sys.exit(main())
