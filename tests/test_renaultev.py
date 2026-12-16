"""Unit tests for Renault EV daemon modules (serializer & daemon service/routes)."""

import asyncio
import sys
import types
import unittest
from pathlib import Path
from unittest.mock import AsyncMock

try:
    from aiohttp.test_utils import AioHTTPTestCase
    HAS_AIOHTTP = True
except ModuleNotFoundError:
    HAS_AIOHTTP = False
    # Minimal stub so daemon.py can be unit-tested in environments without aiohttp installed
    _fake_aiohttp = types.ModuleType("aiohttp")
    _fake_web = types.ModuleType("aiohttp.web")
    _fake_web.middleware = lambda fn: fn
    _fake_web.Application = object
    _fake_web.Request = object
    _fake_web.Response = object
    _fake_web.StreamResponse = object
    _fake_aiohttp.web = _fake_web
    _fake_aiohttp.ClientSession = object
    _fake_aiohttp.ClientTimeout = lambda **kw: kw
    sys.modules["aiohttp"] = _fake_aiohttp
    sys.modules["aiohttp.web"] = _fake_web
    AioHTTPTestCase = object  # type: ignore[assignment,misc]

DAEMON_DIR = Path(__file__).resolve().parents[1] / "resources" / "renaultev_daemon"
sys.path.insert(0, str(DAEMON_DIR))

from daemon import RenaultDaemonService, create_app  # noqa: E402
from serializer import (  # noqa: E402
    is_charging_from_status,
    is_plugged_from_status,
    normalize_power_kw,
    serialize_vehicle_link,
    serialize_vehicle_state,
)


class TestSerializer(unittest.TestCase):
    def test_power_normalization_kw_and_watts(self):
        self.assertEqual(normalize_power_kw(7.4), 7.4)
        self.assertEqual(normalize_power_kw(22.0), 22.0)
        self.assertEqual(normalize_power_kw(7400), 7.4)
        self.assertEqual(normalize_power_kw(22000), 22.0)
        self.assertEqual(normalize_power_kw(-1), 0.0)
        self.assertIsNone(normalize_power_kw(None))

    def test_plug_and_charging_status_parsing(self):
        self.assertTrue(is_plugged_from_status(1))
        self.assertFalse(is_plugged_from_status(0))
        self.assertIsNone(is_plugged_from_status(-1))

        self.assertTrue(is_charging_from_status(1.0))
        self.assertFalse(is_charging_from_status(0.0))
        self.assertFalse(is_charging_from_status(0.3))
        self.assertIsNone(is_charging_from_status(-1.0))

    def test_serialize_zoe_phase2_2022(self):
        link = types.SimpleNamespace(
            vin="VF1AG000068123456",
            vehicleDetails=types.SimpleNamespace(
                brand=types.SimpleNamespace(label="RENAULT"),
                model=types.SimpleNamespace(label="ZOE", code="X102VE"),
                energy=types.SimpleNamespace(label="ELECTRIC"),
                registrationNumber="GG-123-AA",
                radioType=types.SimpleNamespace(label="EASY_LINK"),
            ),
        )
        meta = serialize_vehicle_link(link)
        self.assertEqual(meta["vin"], "VF1AG000068123456")
        self.assertEqual(meta["name"], "RENAULT ZOE")
        self.assertEqual(meta["model"], "ZOE")

        battery = types.SimpleNamespace(
            timestamp="2026-12-12T22:15:00Z",
            batteryLevel=72,
            batteryAutonomy=245,
            batteryAvailableEnergy=37.4,
            batteryCapacity=0,
            batteryTemperature=14,
            plugStatus=1,
            chargingStatus=1.0,
            chargingRemainingTime=95,
            chargingInstantaneousPower=7.2,
        )
        cockpit = types.SimpleNamespace(totalMileage=41234.5, fuelAutonomy=None, fuelQuantity=None)
        location = types.SimpleNamespace(
            gpsLatitude=45.764043, gpsLongitude=4.835659, lastUpdateTime="2026-12-12T22:10:00Z"
        )
        hvac = types.SimpleNamespace(hvacStatus="off", externalTemperature=6.5, internalTemperature=None)
        charge_mode = types.SimpleNamespace(chargeMode="always_charging")

        state = serialize_vehicle_state(
            meta=meta,
            battery=battery,
            cockpit=cockpit,
            location=location,
            hvac=hvac,
            charge_mode=charge_mode,
            lock_status=None,
            soc_levels=None,
        )
        self.assertEqual(state["battery"]["hv_pct"], 72)
        self.assertEqual(state["battery"]["remain_kwh"], 37.4)
        self.assertIsNone(state["battery"]["capacity_kwh"])
        self.assertEqual(state["battery"]["temp_c"], 14.0)
        self.assertTrue(state["charging"]["is_plugged_in"])
        self.assertTrue(state["charging"]["is_charging"])
        self.assertEqual(state["charging"]["power_kw"], 7.2)
        self.assertEqual(state["charging"]["est_remaining_min"], 95)
        self.assertEqual(state["charging"]["charge_mode"], "always_charging")
        self.assertEqual(state["driving"]["odometer"], 41234.5)
        self.assertEqual(state["driving"]["range_ev"], 245)
        self.assertFalse(state["climate"]["active"])
        self.assertEqual(state["climate"]["external_temp"], 6.5)
        self.assertIsNone(state["chassis"]["locked"])
        self.assertEqual(state["location"]["latitude"], 45.764043)
        self.assertEqual(state["updated_at"], "2026-12-12T22:15:00Z")

    def test_serialize_megane_with_lock_and_soc_and_zero_gps_filter(self):
        state = serialize_vehicle_state(
            meta={"vin": "VF1MEGANE", "name": "RENAULT MEGANE"},
            battery=types.SimpleNamespace(batteryLevel=80, plugStatus=0, chargingStatus=0.0),
            location=types.SimpleNamespace(gpsLatitude=0.0, gpsLongitude=0.0),
            lock_status=types.SimpleNamespace(lockStatus="locked", lastUpdateTime="2026-12-12T23:00:00Z"),
            soc_levels=types.SimpleNamespace(socMin=20, socTarget=80),
        )
        self.assertTrue(state["chassis"]["locked"])
        self.assertEqual(state["charging"]["soc_min_pct"], 20)
        self.assertEqual(state["charging"]["soc_max_pct"], 80)
        self.assertIsNone(state["location"]["latitude"])
        self.assertIsNone(state["location"]["longitude"])

    def test_schedule_formatting_one_slot_per_line(self):
        sched1 = types.SimpleNamespace(
            id=1,
            activated=True,
            monday=types.SimpleNamespace(startTime="T00:15Z", duration=345),
            tuesday=types.SimpleNamespace(startTime="T00:15Z", duration=345),
        )
        sched2 = types.SimpleNamespace(
            id=2,
            activated=True,
            monday=types.SimpleNamespace(startTime="T12:45Z", duration=110),
        )
        settings = types.SimpleNamespace(mode="scheduled", schedules=[sched1, sched2])
        state = serialize_vehicle_state(
            meta={"vin": "VF1ZOE", "name": "RENAULT ZOE"},
            charging_settings=settings,
        )
        summary = state["charging"]["schedules_summary"]
        self.assertIsNotNone(summary)
        lines = summary.splitlines()
        self.assertEqual(lines, [
            "Lundi : 00:15 - 06:00",
            "Lundi : 12:45 - 14:35",
            "Mardi : 00:15 - 06:00",
        ])


class TestStopChargeStrategies(unittest.IsolatedAsyncioTestCase):
    async def test_auto_strategy_falls_back_to_schedule_mode_on_zoe(self):
        svc = RenaultDaemonService({"apikey": "secret"})
        fake_vehicle = types.SimpleNamespace(
            set_charge_stop=AsyncMock(side_effect=RuntimeError("400 Bad Request")),
            set_charge_mode=AsyncMock(return_value=None),
        )
        svc._get_vehicle = AsyncMock(return_value=fake_vehicle)

        res = await svc.stop_charge("VF1ZOE", strategy="auto")
        self.assertTrue(res["ok"])
        self.assertEqual(res["method"], "schedule_mode_fallback")
        fake_vehicle.set_charge_stop.assert_awaited_once()
        fake_vehicle.set_charge_mode.assert_awaited_once_with("schedule_mode")

    async def test_native_only_strategy_raises_when_rejected(self):
        svc = RenaultDaemonService({"apikey": "secret"})
        fake_vehicle = types.SimpleNamespace(
            set_charge_stop=AsyncMock(side_effect=RuntimeError("400 Bad Request")),
            set_charge_mode=AsyncMock(return_value=None),
        )
        svc._get_vehicle = AsyncMock(return_value=fake_vehicle)

        with self.assertRaises(RuntimeError):
            await svc.stop_charge("VF1ZOE", strategy="native_only")
        fake_vehicle.set_charge_mode.assert_not_awaited()

    async def test_schedule_only_strategy(self):
        svc = RenaultDaemonService({"apikey": "secret"})
        fake_vehicle = types.SimpleNamespace(
            set_charge_stop=AsyncMock(),
            set_charge_mode=AsyncMock(return_value=None),
        )
        svc._get_vehicle = AsyncMock(return_value=fake_vehicle)

        res = await svc.stop_charge("VF1ZOE", strategy="schedule_only")
        self.assertEqual(res["method"], "schedule_mode")
        fake_vehicle.set_charge_stop.assert_not_awaited()
        fake_vehicle.set_charge_mode.assert_awaited_once_with("schedule_mode")

    async def test_auth_backoff_triggered_on_403120(self):
        svc = RenaultDaemonService({"username": "u@example.com", "password": "secret"})
        svc._ensure_session = AsyncMock(return_value=object())

        class FakeSession:
            login = AsyncMock(side_effect=RuntimeError("(403120, 'Account temporarily locked out')"))

        class FakeClient:
            def __init__(self, websession, locale):
                self.session = FakeSession()

        import daemon as daemon_mod
        orig_import = daemon_mod._import_renault_client
        daemon_mod._import_renault_client = lambda: FakeClient
        try:
            with self.assertRaises(RuntimeError):
                await svc._ensure_authenticated()
            self.assertGreater(svc._auth_backoff_until, 0.0)
            # Second call must fail immediately from backoff without calling Gigya again
            with self.assertRaises(RuntimeError) as ctx:
                await svc._ensure_authenticated()
            self.assertIn("Pause sécurité Gigya", str(ctx.exception))
            self.assertEqual(FakeSession.login.await_count, 1)
        finally:
            daemon_mod._import_renault_client = orig_import


if HAS_AIOHTTP:
    class TestDaemonHttpRoutes(AioHTTPTestCase):
        async def get_application(self):
            self.svc = RenaultDaemonService({"locale": "fr_FR", "apikey": "test-key", "port": 8096})
            self.svc.list_vehicles = AsyncMock(return_value=[{"vin": "VF1ZOE", "name": "RENAULT ZOE"}])
            self.svc.get_vehicle_status = AsyncMock(
                return_value={"meta": {"vin": "VF1ZOE"}, "battery": {"hv_pct": 65}}
            )
            self.svc.start_charge = AsyncMock(return_value={"ok": True, "method": "set_charge_start"})
            self.svc.stop_charge = AsyncMock(return_value={"ok": True, "method": "schedule_mode_fallback"})
            self.svc.start_climate = AsyncMock(return_value={"ok": True, "temperature": 21.0})
            return create_app(self.svc)

        async def test_health_open_and_auth_enforced(self):
            resp = await self.client.get("/health")
            self.assertEqual(resp.status, 200)
            body = await resp.json()
            self.assertTrue(body["ok"])

            resp_unauth = await self.client.get("/vehicles")
            self.assertEqual(resp_unauth.status, 401)

            resp_ok = await self.client.get("/vehicles", headers={"X-API-Key": "test-key"})
            self.assertEqual(resp_ok.status, 200)
            data = await resp_ok.json()
            self.assertEqual(len(data["vehicles"]), 1)

        async def test_charge_and_climate_routes(self):
            headers = {"X-API-Key": "test-key"}
            r1 = await self.client.post("/vehicles/VF1ZOE/charge/start", headers=headers, json={"ensure_always": True})
            self.assertEqual(r1.status, 200)
            self.assertEqual((await r1.json())["method"], "set_charge_start")

            r2 = await self.client.post("/vehicles/VF1ZOE/charge/stop", headers=headers, json={"strategy": "auto"})
            self.assertEqual(r2.status, 200)
            self.assertEqual((await r2.json())["method"], "schedule_mode_fallback")

            r3 = await self.client.post("/vehicles/VF1ZOE/climate/start", headers=headers, json={"temperature": 21.0})
            self.assertEqual(r3.status, 200)
            self.assertEqual((await r3.json())["temperature"], 21.0)


if __name__ == "__main__":
    unittest.main()
