<?php
/* This file is part of Jeedom.
 *
 * Jeedom is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

if (!class_exists('eqLogic')) {
    require_once dirname(__FILE__) . '/../../../../core/php/core.inc.php';
}

class renaultev extends eqLogic
{
    public const PLUGIN_ID = 'renaultev';
    public const RUN_DIR = '/tmp/jeedom/renaultev';
    public const PID_FILE = '/tmp/jeedom/renaultev/daemon.pid';
    public const CFG_FILE = '/tmp/jeedom/renaultev/daemon_cfg.json';

    public static function getApiKey(): string
    {
        $key = config::byKey('apikey', self::PLUGIN_ID, '', true);
        if (empty($key)) {
            $key = config::genKey(48);
            config::save('apikey', $key, self::PLUGIN_ID);
        }
        return $key;
    }

    public static function getDaemonPort(): int
    {
        $port = intval(config::byKey('port_server', self::PLUGIN_ID, 8096));
        return ($port >= 1024 && $port <= 65535) ? $port : 8096;
    }

    public static function getVenvPython(): string
    {
        // Resolve venv directory only (not bin/python3 symlink) so Python reads pyvenv.cfg
        $venvDir = realpath(__DIR__ . '/../../resources/venv');
        return $venvDir ? ($venvDir . '/bin/python3') : '';
    }

    public static function dependancy_info(): array
    {
        $return = [];
        $return['log'] = log::getPathToLog(self::PLUGIN_ID . '_dep');
        $return['progress_file'] = jeedom::getTmpFolder(self::PLUGIN_ID) . '/dependancy';
        $return['state'] = 'nok';

        $venvPython = self::getVenvPython();
        if ($venvPython && is_executable($venvPython)) {
            $hasLib = !empty(glob(__DIR__ . '/../../resources/venv/lib/python*/site-packages/renault_api'));
            $hasHttp = !empty(glob(__DIR__ . '/../../resources/venv/lib/python*/site-packages/aiohttp'));
            if ($hasLib && $hasHttp) {
                $return['state'] = 'ok';
            }
        }
        return $return;
    }

    public static function dependancy_install(): array
    {
        log::remove(self::PLUGIN_ID . '_dep');
        $script = realpath(__DIR__ . '/../../resources/install_apt.sh');
        $progress = jeedom::getTmpFolder(self::PLUGIN_ID) . '/dependancy';
        return [
            'script' => $script . ' ' . escapeshellarg($progress),
            'log' => log::getPathToLog(self::PLUGIN_ID . '_dep'),
        ];
    }

    public static function deamon_info(): array
    {
        $return = [];
        $return['log'] = self::PLUGIN_ID . '_daemon';
        $return['launchable'] = 'ok';
        $return['state'] = 'nok';

        $dep = self::dependancy_info();
        if ($dep['state'] !== 'ok') {
            $return['launchable'] = 'nok';
            $return['launchable_message'] = __('Dépendances Python non installées', __FILE__);
            return $return;
        }

        $username = config::byKey('username', self::PLUGIN_ID, '');
        $password = config::byKey('password', self::PLUGIN_ID, '');
        if (empty($username) || empty($password)) {
            $return['launchable'] = 'nok';
            $return['launchable_message'] = __('Email ou mot de passe MyRenault non configuré', __FILE__);
            return $return;
        }

        if (file_exists(self::PID_FILE)) {
            $pid = intval(trim((string)@file_get_contents(self::PID_FILE)));
            if ($pid > 0 && posix_getsid($pid) !== false) {
                $return['state'] = 'ok';
            }
        }
        return $return;
    }

    public static function deamon_start(): void
    {
        self::deamon_stop();
        $info = self::deamon_info();
        if ($info['launchable'] !== 'ok') {
            throw new Exception(__('Impossible de démarrer le démon : ', __FILE__) . ($info['launchable_message'] ?? ''));
        }

        if (!is_dir(self::RUN_DIR)) {
            mkdir(self::RUN_DIR, 0700, true);
        }
        @chmod(self::RUN_DIR, 0700);

        $cfg = [
            'locale' => config::byKey('locale', self::PLUGIN_ID, 'fr_FR'),
            'username' => config::byKey('username', self::PLUGIN_ID, ''),
            'password' => config::byKey('password', self::PLUGIN_ID, ''),
            'account_id' => config::byKey('account_id', self::PLUGIN_ID, ''),
            'port' => self::getDaemonPort(),
            'apikey' => self::getApiKey(),
        ];

        file_put_contents(self::CFG_FILE, json_encode($cfg));
        @chmod(self::CFG_FILE, 0600);

        $venvPython = self::getVenvPython();
        $daemonScript = realpath(__DIR__ . '/../../resources/renaultev_daemon/daemon.py');
        $logFile = log::getPathToLog(self::PLUGIN_ID . '_daemon');

        $cmd = sprintf(
            'nohup %s %s --config %s --pid %s >> %s 2>&1 &',
            escapeshellarg($venvPython),
            escapeshellarg($daemonScript),
            escapeshellarg(self::CFG_FILE),
            escapeshellarg(self::PID_FILE),
            escapeshellarg($logFile)
        );
        log::add(self::PLUGIN_ID, 'info', 'Démarrage du démon Renault EV sur le port ' . self::getDaemonPort());
        exec($cmd);

        for ($i = 0; $i < 10; $i++) {
            usleep(500000);
            try {
                $health = self::callDaemon('/health', 'GET', null, 2);
                if (!empty($health['ok'])) {
                    return;
                }
            } catch (Exception $e) {
                // Continue d'attendre
            }
        }
    }

    public static function deamon_stop(): void
    {
        if (file_exists(self::PID_FILE)) {
            $pid = intval(trim((string)@file_get_contents(self::PID_FILE)));
            if ($pid > 0) {
                @posix_kill($pid, 15);
                for ($i = 0; $i < 15; $i++) {
                    if (@posix_getsid($pid) === false) {
                        break;
                    }
                    usleep(200000);
                }
                if (@posix_getsid($pid) !== false) {
                    @posix_kill($pid, 9);
                }
            }
            @unlink(self::PID_FILE);
        }
        @unlink(self::CFG_FILE);
    }

    public static function callDaemon(string $path, string $method = 'GET', ?array $body = null, int $timeout = 40): array
    {
        $url = 'http://127.0.0.1:' . self::getDaemonPort() . $path;
        $ch = curl_init($url);
        $headers = ['X-API-Key: ' . self::getApiKey()];

        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);

        if (strtoupper($method) === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            $jsonBody = json_encode($body ?? []);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $jsonBody);
            $headers[] = 'Content-Type: application/json';
        }

        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        $raw = curl_exec($ch);
        $httpCode = intval(curl_getinfo($ch, CURLINFO_HTTP_CODE));
        $curlErr = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            throw new Exception('Erreur de communication avec le démon Renault EV : ' . $curlErr);
        }

        $decoded = json_decode($raw, true);
        if ($httpCode >= 400 || !is_array($decoded)) {
            $errMsg = is_array($decoded) && isset($decoded['error']) ? $decoded['error'] : ('HTTP ' . $httpCode);
            throw new Exception('Démon Renault EV : ' . $errMsg);
        }
        if (isset($decoded['ok']) && $decoded['ok'] === false) {
            throw new Exception('Démon Renault EV : ' . ($decoded['error'] ?? 'erreur inconnue'));
        }
        return $decoded;
    }

    public static function testConnectionStandalone(array $params): array
    {
        $dInfo = self::deamon_info();
        if ($dInfo['state'] === 'ok') {
            return self::callDaemon('/test-login', 'POST', $params, 45);
        }

        $venvPython = self::getVenvPython();
        $daemonDir = realpath(__DIR__ . '/../../resources/renaultev_daemon');
        if (!$venvPython || !$daemonDir) {
            throw new Exception(__('Dépendances Python non installées', __FILE__));
        }

        if (!is_dir(self::RUN_DIR)) {
            mkdir(self::RUN_DIR, 0700, true);
        }
        $tmpCfg = self::RUN_DIR . '/test_login_' . uniqid('', true) . '.json';
        file_put_contents($tmpCfg, json_encode($params));
        @chmod($tmpCfg, 0600);

        $script = 'import json,os,sys,asyncio;sys.path.insert(0,sys.argv[1]);'
            . 'from daemon import RenaultDaemonService;'
            . 'p=sys.argv[2];cfg=json.load(open(p));os.unlink(p);'
            . 'svc=RenaultDaemonService(cfg);'
            . 'print(json.dumps(asyncio.run(svc.test_login(cfg))))';

        $cmd = sprintf(
            '%s -c %s %s %s 2>&1',
            escapeshellarg($venvPython),
            escapeshellarg($script),
            escapeshellarg($daemonDir),
            escapeshellarg($tmpCfg)
        );
        $out = [];
        $rc = 1;
        exec($cmd, $out, $rc);
        @unlink($tmpCfg);

        $rawOut = trim(implode("\n", $out));
        $json = json_decode($rawOut, true);
        if ($rc !== 0 || !is_array($json) || empty($json['ok'])) {
            throw new Exception(is_array($json) && isset($json['error']) ? $json['error'] : ($rawOut ?: 'Échec connexion'));
        }
        return $json;
    }

    public static function cron(): void
    {
        $dInfo = self::deamon_info();
        if ($dInfo['state'] !== 'ok') {
            return;
        }
        $cars = eqLogic::byType(self::PLUGIN_ID, true);
        foreach ($cars as $car) {
            /** @var renaultev $car */
            if (!$car->getLogicalId()) {
                continue;
            }
            $liveCmd = renaultevCmd::byEqLogicIdAndLogicalId($car->getId(), 'liveModeEnabled');
            $liveMode = is_object($liveCmd) ? (bool)$liveCmd->execCmd() : false;

            $freqNormal = intval($car->getConfiguration('updateFrequency', 15)) * 60;
            $freqLive = max(1, intval($car->getConfiguration('updateLiveModeFrequency', 3))) * 60;
            $lastQuery = intval($car->getConfiguration('lastTimeQueried', 0));

            $now = time();
            $interval = $liveMode ? $freqLive : $freqNormal;
            $doSync = ($interval > 0 && ($now - $lastQuery >= $interval));

            try {
                if ($doSync) {
                    $car->sync(false);
                }
            } catch (Exception $e) {
                log::add(self::PLUGIN_ID, 'warning', $car->getHumanName() . ' : ' . $e->getMessage());
            }

            try {
                $car->checkJeedomChargeSchedules();
            } catch (Exception $e) {
                log::add(self::PLUGIN_ID, 'warning', $car->getHumanName() . ' (programmation charge) : ' . $e->getMessage());
            }
        }
    }

    public function getStopStrategy(): string
    {
        $strategy = (string)$this->getConfiguration('cfgStopStrategy', 'auto');
        return in_array($strategy, ['auto', 'native_only', 'schedule_only'], true) ? $strategy : 'auto';
    }

    public function checkJeedomChargeSchedules(): void
    {
        $vin = $this->getLogicalId();
        if (!$vin) {
            return;
        }
        $nowHM = date('H:i');
        $todayKey = date('Y-m-d') . ' ' . $nowHM;
        $plugCmd = $this->getCmd('info', 'pluged');
        $isPlugged = !is_object($plugCmd) || intval($plugCmd->execCmd()) === 1;
        $chgCmd = $this->getCmd('info', 'charging');
        $isCharging = is_object($chgCmd) && intval($chgCmd->execCmd()) === 1;

        for ($i = 1; $i <= 2; $i++) {
            if (intval($this->getConfiguration('cfgJeedomSched' . $i . 'Enabled', 0)) !== 1) {
                continue;
            }
            $start = trim((string)$this->getConfiguration('cfgJeedomSched' . $i . 'Start', ''));
            $end = trim((string)$this->getConfiguration('cfgJeedomSched' . $i . 'End', ''));

            if ($start !== '' && $start === $nowHM) {
                $cKey = 'renaultev::sched::' . $this->getId() . '::' . $i . '::start';
                if ((string)cache::byKey($cKey)->getValue('') !== $todayKey) {
                    cache::set($cKey, $todayKey, 120);
                    if (!$isPlugged) {
                        log::add(self::PLUGIN_ID, 'info', $this->getHumanName() . " : Plage {$i} ({$start}) démarrage ignoré (véhicule non branché)");
                    } else {
                        self::callDaemon('/vehicles/' . urlencode($vin) . '/charge/start', 'POST', ['ensure_always' => true]);
                        log::add(self::PLUGIN_ID, 'info', $this->getHumanName() . " : Plage {$i} démarrage de charge envoyé ({$start})");
                    }
                }
            }

            if ($end !== '' && $end === $nowHM) {
                $cKey = 'renaultev::sched::' . $this->getId() . '::' . $i . '::stop';
                if ((string)cache::byKey($cKey)->getValue('') !== $todayKey) {
                    cache::set($cKey, $todayKey, 120);
                    if (!$isPlugged) {
                        log::add(self::PLUGIN_ID, 'info', $this->getHumanName() . " : Plage {$i} ({$end}) arrêt ignoré (véhicule non branché)");
                    } else {
                        self::callDaemon('/vehicles/' . urlencode($vin) . '/charge/stop', 'POST', ['strategy' => $this->getStopStrategy()]);
                        log::add(self::PLUGIN_ID, 'info', $this->getHumanName() . " : Plage {$i} arrêt de charge envoyé ({$end})");
                    }
                }
            }
        }

        // Arrêt automatique optionnel sur seuil SoC Jeedom (utile pour Zoé sans limite native)
        $socStopLimit = intval($this->getConfiguration('cfgJeedomSocStopLimit', 0));
        if ($socStopLimit >= 20 && $socStopLimit <= 99 && $isPlugged && $isCharging) {
            $socCmd = $this->getCmd('info', 'batteryChargeHV');
            $soc = is_object($socCmd) ? intval($socCmd->execCmd()) : 0;
            if ($soc >= $socStopLimit) {
                $cKey = 'renaultev::socstop::' . $this->getId();
                if ((string)cache::byKey($cKey)->getValue('') === '') {
                    cache::set($cKey, '1', 600);
                    self::callDaemon('/vehicles/' . urlencode($vin) . '/charge/stop', 'POST', ['strategy' => $this->getStopStrategy()]);
                    log::add(self::PLUGIN_ID, 'info', $this->getHumanName() . " : Seuil SoC Jeedom ({$soc}% >= {$socStopLimit}%) atteint -> arrêt de charge envoyé");
                }
            }
        }
    }

    public static function computeInsuranceMetrics(
        float $odometer,
        string $anniversaryDate,
        float $startKm,
        float $annualMaxKm,
        float $thresholdPct,
        ?int $nowTs = null
    ): array {
        $now = $nowTs ?? time();
        $annivTs = strtotime($anniversaryDate . ' 00:00:00');

        if ($annivTs === false || $annualMaxKm <= 0) {
            return [
                'usedKm' => 0.0,
                'expectedKm' => 0.0,
                'deltaKm' => 0.0,
                'deltaPct' => 0.0,
                'projectedKm' => 0.0,
                'remainingKm' => max(0.0, round($annualMaxKm, 1)),
                'remainingDays' => 0,
                'periodStart' => '',
                'periodEnd' => '',
                'alert' => 0,
                'status' => 'ok',
                'message' => __('Configuration assurance incomplète', __FILE__),
            ];
        }

        // Déterminer automatiquement la période annuelle en cours [periodStart ; periodEnd]
        $month = intval(date('m', $annivTs));
        $day = intval(date('d', $annivTs));
        $curYear = intval(date('Y', $now));
        $startDt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', sprintf('%04d-%02d-%02d 00:00:00', $curYear, $month, $day));
        if (!$startDt) {
            $startDt = new DateTimeImmutable(date('Y-m-d 00:00:00', $annivTs));
        }
        if ($startDt->getTimestamp() > $now) {
            $startDt = $startDt->modify('-1 year');
        }
        $endDt = $startDt->modify('+1 year')->modify('-1 second');

        $startTs = $startDt->getTimestamp();
        $endTs = $endDt->getTimestamp();
        $totalDays = max(1.0, ($endTs - $startTs) / 86400.0);
        $elapsedDays = max(0.0, min($totalDays, ($now - $startTs) / 86400.0));
        $remainingDays = (int)max(0, ceil(($endTs - $now) / 86400.0));

        $usedKm = max(0.0, round($odometer - $startKm, 1));
        $expectedKm = round($annualMaxKm * ($elapsedDays / $totalDays), 1);
        $deltaKm = round($usedKm - $expectedKm, 1);

        if ($elapsedDays >= 1.0 && $expectedKm > 0.0) {
            $deltaPct = round(($deltaKm / $expectedKm) * 100.0, 1);
            $projectedKm = round(($usedKm / $elapsedDays) * $totalDays, 0);
        } else {
            $deltaPct = 0.0;
            $projectedKm = round($usedKm, 0);
        }

        $remainingKm = round($annualMaxKm - $usedKm, 1);
        $alert = ($usedKm > $annualMaxKm || ($elapsedDays >= 1.0 && $deltaPct > $thresholdPct)) ? 1 : 0;

        if ($usedKm > $annualMaxKm) {
            $status = 'exceeded';
            $message = sprintf(
                'Forfait dépassé : %.0f / %.0f km (+%.0f km, %d j restants)',
                $usedKm,
                $annualMaxKm,
                $usedKm - $annualMaxKm,
                $remainingDays
            );
        } elseif ($alert === 1) {
            $status = 'over';
            $message = sprintf(
                'Rythme élevé : %.0f / %.0f km (+%.1f%%, proj. %.0f km/an, %d j restants)',
                $usedKm,
                $annualMaxKm,
                $deltaPct,
                $projectedKm,
                $remainingDays
            );
        } else {
            $status = 'ok';
            $message = sprintf(
                'OK : %.0f / %.0f km (écart %+.1f%%, proj. %.0f km/an, reste %.0f km / %d j)',
                $usedKm,
                $annualMaxKm,
                $deltaPct,
                $projectedKm,
                $remainingKm,
                $remainingDays
            );
        }

        return [
            'usedKm' => $usedKm,
            'expectedKm' => $expectedKm,
            'deltaKm' => $deltaKm,
            'deltaPct' => $deltaPct,
            'projectedKm' => $projectedKm,
            'remainingKm' => $remainingKm,
            'remainingDays' => $remainingDays,
            'periodStart' => $startDt->format('Y-m-d'),
            'periodEnd' => $endDt->format('Y-m-d'),
            'alert' => $alert,
            'status' => $status,
            'message' => $message,
        ];
    }

    public function updateInsuranceMetrics(float $odometer, bool $forceEvent = false): void
    {
        if (intval($this->getConfiguration('insEnabled', 0)) !== 1) {
            return;
        }
        $annivDate = (string)$this->getConfiguration('insAnniversaryDate', '');
        $startKm = floatval($this->getConfiguration('insStartKm', 0));
        $annualMaxKm = floatval($this->getConfiguration('insAnnualMaxKm', 0));
        $threshold = floatval($this->getConfiguration('insAlertThresholdPct', 10));

        $res = self::computeInsuranceMetrics($odometer, $annivDate, $startKm, $annualMaxKm, $threshold);
        $this->updateInfoCommand('insUsedKm', __('Assurance km parcourus', __FILE__), 'numeric', $res['usedKm'], true, $forceEvent, 'km');
        $this->updateInfoCommand('insExpectedKm', __('Assurance km théorique', __FILE__), 'numeric', $res['expectedKm'], true, $forceEvent, 'km');
        $this->updateInfoCommand('insDeltaKm', __('Assurance écart km', __FILE__), 'numeric', $res['deltaKm'], true, $forceEvent, 'km');
        $this->updateInfoCommand('insDeltaPct', __('Assurance écart %', __FILE__), 'numeric', $res['deltaPct'], true, $forceEvent, '%');
        $this->updateInfoCommand('insProjectedKm', __('Assurance projection annuelle', __FILE__), 'numeric', $res['projectedKm'], false, $forceEvent, 'km');
        $this->updateInfoCommand('insRemainingKm', __('Assurance km restants', __FILE__), 'numeric', $res['remainingKm'], false, $forceEvent, 'km');
        $this->updateInfoCommand('insRemainingDays', __('Assurance jours restants', __FILE__), 'numeric', $res['remainingDays'], false, $forceEvent, 'j');
        $this->updateInfoCommand('insAlert', __('Assurance alerte', __FILE__), 'binary', $res['alert'], true, $forceEvent);
        $this->updateInfoCommand('insAlertMessage', __('Assurance message', __FILE__), 'string', $res['message'], false, $forceEvent);
    }

    public function updateInfoCommand(
        string $logicalId,
        string $name,
        string $subType,
        $value,
        bool $isHistorized = false,
        bool $forceEvent = false,
        string $unite = ''
    ): ?renaultevCmd {
        $cmd = renaultevCmd::byEqLogicIdAndLogicalId($this->getId(), $logicalId);
        if (!is_object($cmd)) {
            $cmd = new renaultevCmd();
            $cmd->setEqLogic_id($this->getId());
            $cmd->setType('info');
            $cmd->setLogicalId($logicalId);
            $cmd->setName($name);
            $cmd->setIsHistorized($isHistorized ? 1 : 0);
        }
        $cmd->setSubType($subType);
        if ($unite !== '' && $cmd->getUnite() === '') {
            $cmd->setUnite($unite);
        }
        $prev = $cmd->getConfiguration('value');
        if ($value !== null) {
            if ($subType === 'binary') {
                $value = $value ? 1 : 0;
            }
            $cmd->setConfiguration('value', $value);
        }
        $cmd->save();

        if ($value !== null && ($prev !== $value || $forceEvent)) {
            $cmd->event($value);
        }
        return $cmd;
    }

    public function defineActionCommand(
        string $logicalId,
        string $name,
        string $subType = 'other',
        ?int $targetInfoId = null
    ): renaultevCmd {
        $cmd = renaultevCmd::byEqLogicIdAndLogicalId($this->getId(), $logicalId);
        if (!is_object($cmd)) {
            $cmd = new renaultevCmd();
            $cmd->setEqLogic_id($this->getId());
            $cmd->setType('action');
            $cmd->setLogicalId($logicalId);
            $cmd->setSubType($subType);
            $cmd->setName($name);
            $cmd->save();
        }
        $changed = false;
        if ($targetInfoId !== null && $targetInfoId !== intval($cmd->getValue())) {
            $cmd->setValue($targetInfoId);
            $changed = true;
        }
        if ($cmd->getSubType() !== $subType) {
            $cmd->setSubType($subType);
            $changed = true;
        }
        if ($changed) {
            $cmd->save();
        }
        return $cmd;
    }

    public function sync(bool $forceEvent = false): void
    {
        $vin = $this->getLogicalId();
        if (!$vin) {
            return;
        }

        $resp = self::callDaemon('/vehicles/' . urlencode($vin) . '/status');
        $data = $resp['data'] ?? null;
        if (!is_array($data)) {
            return;
        }

        $meta = $data['meta'] ?? [];
        if (!empty($meta['model'])) {
            $this->setConfiguration('vehicleModel', $meta['model']);
            $this->updateInfoCommand('vehicleModel', __('modèle', __FILE__), 'string', $meta['model'], false, $forceEvent);
        }
        if (!empty($meta['brand'])) {
            $this->updateInfoCommand('vehicleBrand', __('marque', __FILE__), 'string', $meta['brand'], false, $forceEvent);
        }

        // Batterie
        $bat = $data['battery'] ?? [];
        $this->updateInfoCommand('batteryChargeHV', __('batterie HV', __FILE__), 'numeric', $bat['hv_pct'] ?? null, true, $forceEvent, '%');
        if (isset($bat['hv_pct']) && $bat['hv_pct'] !== null) {
            $this->batteryStatus(intval($bat['hv_pct']));
        }
        $this->updateInfoCommand('batteryRemainKwh', __('énergie batterie restante', __FILE__), 'numeric', $bat['remain_kwh'] ?? null, true, $forceEvent, 'kWh');
        if (isset($bat['capacity_kwh']) && $bat['capacity_kwh'] !== null) {
            $this->updateInfoCommand('batteryCapacityKwh', __('capacité batterie', __FILE__), 'numeric', $bat['capacity_kwh'], false, $forceEvent, 'kWh');
        }
        $this->updateInfoCommand('batteryTemp', __('température batterie', __FILE__), 'numeric', $bat['temp_c'] ?? null, true, $forceEvent, '°C');

        // Charge
        $chg = $data['charging'] ?? [];
        $this->updateInfoCommand('charging', __('en charge', __FILE__), 'binary', $chg['is_charging'] ?? null, true, $forceEvent);
        $this->updateInfoCommand('pluged', __('branchée', __FILE__), 'binary', $chg['is_plugged_in'] ?? null, false, $forceEvent);
        $this->updateInfoCommand('realTimePowerKw', __('puissance charge', __FILE__), 'numeric', $chg['power_kw'] ?? null, true, $forceEvent, 'kW');
        $pwrKw = floatval($chg['power_kw'] ?? 0);
        if (!empty($chg['is_charging']) && $pwrKw > 0 && $pwrKw <= 22.5) {
            $this->setConfiguration('lastAcChargePowerKw', round($pwrKw, 2));
        }
        $lastAcPwr = floatval($this->getConfiguration('lastAcChargePowerKw', 0));
        $this->updateInfoCommand('lastAcChargePowerKw', __('puissance dernière charge AC', __FILE__), 'numeric', $lastAcPwr > 0 ? $lastAcPwr : null, false, $forceEvent, 'kW');
        $this->updateInfoCommand('estimatedCurrentChargeDuration', __('durée charge restante', __FILE__), 'numeric', $chg['est_remaining_min'] ?? null, false, $forceEvent, 'min');
        $this->updateInfoCommand('chargeMode', __('mode de charge', __FILE__), 'string', $chg['charge_mode'] ?? null, false, $forceEvent);
        if (!empty($chg['schedules_summary'])) {
            $this->updateInfoCommand('chargeSchedules', __('plannings véhicule', __FILE__), 'string', $chg['schedules_summary'], false, $forceEvent);
        }

        $vSocMaxCmd = null;
        if (isset($chg['soc_min_pct']) && $chg['soc_min_pct'] !== null) {
            $this->updateInfoCommand('chargeLimitMin', __('limite charge min', __FILE__), 'numeric', $chg['soc_min_pct'], false, $forceEvent, '%');
        }
        if (isset($chg['soc_max_pct']) && $chg['soc_max_pct'] !== null) {
            $vSocMaxCmd = $this->updateInfoCommand('chargeLimitMax', __('limite charge max', __FILE__), 'numeric', $chg['soc_max_pct'], false, $forceEvent, '%');
        }

        // Conduite
        $drv = $data['driving'] ?? [];
        $this->updateInfoCommand('odometer', __('odomètre', __FILE__), 'numeric', $drv['odometer'] ?? null, true, $forceEvent, 'km');
        $this->updateInfoCommand('rangeEV', __('autonomie électrique', __FILE__), 'numeric', $drv['range_ev'] ?? null, true, $forceEvent, 'km');
        if (isset($drv['range_fuel']) && $drv['range_fuel'] !== null) {
            $this->updateInfoCommand('rangeFuel', __('autonomie carburant', __FILE__), 'numeric', $drv['range_fuel'], false, $forceEvent, 'km');
        }

        // Climatisation
        $clm = $data['climate'] ?? [];
        $this->updateInfoCommand('climateActive', __('climatisation active', __FILE__), 'binary', $clm['active'] ?? null, true, $forceEvent);
        $curSetpoint = floatval($this->getConfiguration('cfgClimateTemp', 21.0));
        $vClimSetpointCmd = $this->updateInfoCommand('climateSetpoint', __('consigne température clim', __FILE__), 'numeric', $curSetpoint, false, false, '°C');
        if (isset($clm['external_temp']) && $clm['external_temp'] !== null) {
            $this->updateInfoCommand('externalTemperature', __('température extérieure', __FILE__), 'numeric', $clm['external_temp'], true, $forceEvent, '°C');
        }
        if (isset($clm['internal_temp']) && $clm['internal_temp'] !== null) {
            $this->updateInfoCommand('internalTemperature', __('température intérieure', __FILE__), 'numeric', $clm['internal_temp'], false, $forceEvent, '°C');
        }

        // Verrouillage (uniquement si remonté par le véhicule)
        $chs = $data['chassis'] ?? [];
        if (isset($chs['locked']) && $chs['locked'] !== null) {
            $this->updateInfoCommand('locked', __('verrouillée', __FILE__), 'binary', $chs['locked'], true, $forceEvent);
        }

        // Position GPS (protection contre 0,0)
        $loc = $data['location'] ?? [];
        if (isset($loc['latitude'], $loc['longitude']) && ($loc['latitude'] != 0 || $loc['longitude'] != 0)) {
            $this->updateInfoCommand('lat', __('latitude', __FILE__), 'numeric', $loc['latitude'], true, $forceEvent);
            $this->updateInfoCommand('long', __('longitude', __FILE__), 'numeric', $loc['longitude'], true, $forceEvent);
        }

        $this->updateInfoCommand('lastCommunication', __('dernière mise à jour véhicule', __FILE__), 'string', $data['updated_at'] ?? null, false, $forceEvent);

        // Calcul suivi assurance petit rouleur (local, 0 appel API)
        if (isset($drv['odometer']) && is_numeric($drv['odometer'])) {
            $this->updateInsuranceMetrics(floatval($drv['odometer']), $forceEvent);
        }

        // Actions
        $this->defineActionCommand('refresh', __('rafraîchir', __FILE__));
        $this->defineActionCommand('startCharging', __('démarrer la charge', __FILE__));
        $this->defineActionCommand('stopCharging', __('arrêter la charge', __FILE__));
        $this->defineActionCommand('setChargeModeAlways', __('mode charge immédiate', __FILE__));
        $this->defineActionCommand('setChargeModeSchedule', __('mode charge différée', __FILE__));
        $this->defineActionCommand('startClimate', __('démarrer la climatisation', __FILE__));
        if (is_object($vClimSetpointCmd)) {
            $climTempCmd = $this->defineActionCommand('startClimateTemp', __('démarrer clim avec température', __FILE__), 'slider', intval($vClimSetpointCmd->getId()));
            if ($climTempCmd->getConfiguration('minValue', '') === '' || $climTempCmd->getConfiguration('maxValue', '') === '') {
                $climTempCmd->setConfiguration('minValue', 16);
                $climTempCmd->setConfiguration('maxValue', 26);
                $climTempCmd->setUnite('°C');
                $climTempCmd->save();
            }
        }
        $this->defineActionCommand('stopClimate', __('arrêter la climatisation', __FILE__));
        $this->defineActionCommand('liveStart', __('activer mode live', __FILE__));
        $this->defineActionCommand('liveStop', __('désactiver mode live', __FILE__));

        if (is_object($vSocMaxCmd)) {
            $this->defineActionCommand('setChargeLimitMax', __('définir limite charge max', __FILE__), 'slider', intval($vSocMaxCmd->getId()));
        }

        $this->setConfiguration('lastTimeQueried', (string)time());
        $this->save(true);
    }

    public function applyChargeSettings(): array
    {
        $vin = urlencode($this->getLogicalId());
        $mode = (string)$this->getConfiguration('cfgChargeMode', 'always_charging');
        $res = self::callDaemon('/vehicles/' . $vin . '/charge/mode', 'POST', ['mode' => $mode]);
        $this->updateInfoCommand('chargeMode', __('mode de charge', __FILE__), 'string', $mode, false, true);

        $socMax = intval($this->getConfiguration('cfgLimitMax', 0));
        if ($socMax >= 50 && $socMax <= 100) {
            try {
                self::callDaemon('/vehicles/' . $vin . '/charge/limits', 'POST', ['min' => 20, 'max' => $socMax]);
                $this->updateInfoCommand('chargeLimitMax', __('limite charge max', __FILE__), 'numeric', $socMax, false, true, '%');
            } catch (Exception $e) {
                log::add(self::PLUGIN_ID, 'warning', 'Limite SoC non supportée par ce modèle : ' . $e->getMessage());
            }
        }
        return $res;
    }

    public function startClimateDefault(?float $temperature = null): array
    {
        $temp = $temperature !== null ? $temperature : floatval($this->getConfiguration('cfgClimateTemp', 21.0));
        $temp = max(16.0, min(26.0, $temp));
        return self::callDaemon('/vehicles/' . urlencode($this->getLogicalId()) . '/climate/start', 'POST', [
            'temperature' => $temp,
        ]);
    }

    public function setLiveMode(bool $enabled): void
    {
        $this->updateInfoCommand('liveModeEnabled', __('mode live actif', __FILE__), 'binary', $enabled ? 1 : 0, false, true);
    }

    public function preInsert(): void
    {
        $this->setConfiguration('updateFrequency', '15');
        $this->setConfiguration('updateLiveModeFrequency', '3');
        $this->setConfiguration('widgetTemplate', 1);
        $this->setConfiguration('vehicleImage', 'generic_ev.svg');
        $this->setConfiguration('cfgChargeMode', 'always_charging');
        $this->setConfiguration('cfgStopStrategy', 'auto');
        $this->setConfiguration('cfgClimateTemp', 21);
        $this->setConfiguration('cfgJeedomSocStopLimit', 0);
        $this->setConfiguration('insAlertThresholdPct', 10);
        $this->setConfiguration('widgetTile_rangeEV', 1);
        $this->setConfiguration('widgetTile_odometer', 1);
        $this->setConfiguration('widgetTile_climate', 1);
        $this->setConfiguration('widgetTile_chargeMode', 1);
        $this->setConfiguration('widgetTile_batteryTemp', 1);
        $this->setConfiguration('widgetTile_power', 1);
        $this->setConfiguration('widgetTile_remainingTime', 0);
        $this->setConfiguration('widgetTile_chargeLimitMax', 1);
        $this->setConfiguration('widgetTile_externalTemp', 1);
        $this->setConfiguration('widgetTile_schedules', 0);
        $this->setIsEnable(1);
        $this->setIsVisible(1);
    }

    public function postSave(): void
    {
        if (intval($this->getConfiguration('insEnabled', 0)) === 1) {
            $odoCmd = $this->getCmd('info', 'odometer');
            if (is_object($odoCmd)) {
                $odoVal = $odoCmd->execCmd();
                if (is_numeric($odoVal)) {
                    $this->updateInsuranceMetrics(floatval($odoVal), true);
                }
            }
        }
        if ($this->getLogicalId() && $this->getIsEnable()) {
            $dInfo = self::deamon_info();
            if ($dInfo['state'] === 'ok') {
                try {
                    $this->sync(false);
                } catch (Exception $e) {
                    log::add(self::PLUGIN_ID, 'warning', 'Sync postSave : ' . $e->getMessage());
                }
            }
        }
    }

    public function toHtml($_version = 'dashboard')
    {
        $replace = $this->preToHtml($_version);
        if (!is_array($replace)) {
            return $replace;
        }
        if (intval($this->getConfiguration('widgetTemplate', 1)) !== 1) {
            return parent::toHtml($_version);
        }

        $version = jeedom::versionAlias($_version);
        $keys = [
            'batteryChargeHV', 'batteryRemainKwh', 'batteryCapacityKwh', 'batteryTemp',
            'charging', 'pluged', 'realTimePowerKw', 'lastAcChargePowerKw',
            'estimatedCurrentChargeDuration', 'chargeMode', 'chargeLimitMax', 'chargeSchedules',
            'odometer', 'rangeEV', 'rangeFuel',
            'climateActive', 'climateSetpoint', 'externalTemperature', 'locked',
            'lat', 'long', 'lastCommunication', 'liveModeEnabled',
            'insUsedKm', 'insExpectedKm', 'insDeltaKm', 'insDeltaPct',
            'insProjectedKm', 'insRemainingKm', 'insRemainingDays', 'insAlert', 'insAlertMessage',
        ];
        foreach ($keys as $k) {
            $cmd = $this->getCmd('info', $k);
            if (is_object($cmd)) {
                $replace['#' . $k . '#'] = $cmd->execCmd();
                $replace['#' . $k . '_id#'] = $cmd->getId();
            } else {
                $replace['#' . $k . '#'] = '';
                $replace['#' . $k . '_id#'] = '';
            }
        }
        if ($replace['#climateSetpoint#'] === '' || $replace['#climateSetpoint#'] === null) {
            $replace['#climateSetpoint#'] = floatval($this->getConfiguration('cfgClimateTemp', 21.0));
        }

        $actions = [
            'refresh', 'startCharging', 'stopCharging',
            'setChargeModeAlways', 'setChargeModeSchedule',
            'startClimate', 'startClimateTemp', 'stopClimate', 'liveStart', 'liveStop',
        ];
        foreach ($actions as $act) {
            $cmd = $this->getCmd('action', $act);
            $replace['#action_' . $act . '_id#'] = is_object($cmd) ? $cmd->getId() : '';
        }

        $img = basename((string)$this->getConfiguration('vehicleImage', 'generic_ev.svg'));
        if ($img === '') {
            $img = 'generic_ev.svg';
        }
        $imgPath = __DIR__ . '/../../data/img/vehicles/' . $img;
        $imgVer = file_exists($imgPath) ? ('?v=' . filemtime($imgPath)) : '';
        $replace['#vehicle_image#'] = 'plugins/' . self::PLUGIN_ID . '/data/img/vehicles/' . $img . $imgVer;

        $imgPlugged = basename((string)$this->getConfiguration('vehicleImagePlugged', ''));
        if ($imgPlugged === '') {
            $autoPlugged = pathinfo($img, PATHINFO_FILENAME) . '_branchee.' . pathinfo($img, PATHINFO_EXTENSION);
            $autoPath = __DIR__ . '/../../data/img/vehicles/' . $autoPlugged;
            $imgPlugged = file_exists($autoPath) ? $autoPlugged : $img;
        }
        $imgPluggedPath = __DIR__ . '/../../data/img/vehicles/' . $imgPlugged;
        $imgPluggedVer = file_exists($imgPluggedPath) ? ('?v=' . filemtime($imgPluggedPath)) : '';
        $replace['#vehicle_image_plugged#'] = 'plugins/' . self::PLUGIN_ID . '/data/img/vehicles/' . $imgPlugged . $imgPluggedVer;
        $replace['#vehicle_model#'] = (string)$this->getConfiguration('vehicleModel', $this->getName());
        $replace['#ins_enabled#'] = intval($this->getConfiguration('insEnabled', 0));
        $replace['#ins_annual_max_km#'] = floatval($this->getConfiguration('insAnnualMaxKm', 0));

        // Résumé des plages Jeedom actives pour le widget
        $schedLabels = [];
        for ($i = 1; $i <= 2; $i++) {
            if (intval($this->getConfiguration('cfgJeedomSched' . $i . 'Enabled', 0)) === 1) {
                $s = trim((string)$this->getConfiguration('cfgJeedomSched' . $i . 'Start', ''));
                $e = trim((string)$this->getConfiguration('cfgJeedomSched' . $i . 'End', ''));
                if ($s !== '' || $e !== '') {
                    $schedLabels[] = ($s ?: '--') . '–' . ($e ?: '--');
                }
            }
        }
        $socStop = intval($this->getConfiguration('cfgJeedomSocStopLimit', 0));
        if ($socStop >= 20 && $socStop <= 99) {
            $schedLabels[] = 'Max ' . $socStop . '%';
        }
        $replace['#jeedom_sched_summary#'] = implode(' · ', $schedLabels);

        $tileDefaults = [
            'rangeEV' => 1,
            'odometer' => 1,
            'climate' => 1,
            'chargeMode' => 1,
            'batteryTemp' => 1,
            'power' => 1,
            'remainingTime' => 0,
            'chargeLimitMax' => 1,
            'externalTemp' => 1,
            'schedules' => 0,
        ];
        foreach ($tileDefaults as $tKey => $tDef) {
            $replace['#tile_' . $tKey . '#'] = intval($this->getConfiguration('widgetTile_' . $tKey, $tDef));
        }

        $tplPath = ($version === 'mobile') ? 'mobile' : 'dashboard';
        return $this->postToHtml($_version, template_replace($replace, getTemplate('core', $tplPath, 'renaultev.template', self::PLUGIN_ID)));
    }
}

class renaultevCmd extends cmd
{
    public function execute($_options = [])
    {
        /** @var renaultev $eq */
        $eq = $this->getEqLogic();
        $vin = $eq->getLogicalId();
        $logicalId = $this->getLogicalId();
        if (!$vin) {
            return;
        }

        switch ($logicalId) {
            case 'refresh':
                $eq->sync(true);
                break;
            case 'startCharging':
                renaultev::callDaemon('/vehicles/' . urlencode($vin) . '/charge/start', 'POST', ['ensure_always' => true]);
                break;
            case 'stopCharging':
                renaultev::callDaemon('/vehicles/' . urlencode($vin) . '/charge/stop', 'POST', ['strategy' => $eq->getStopStrategy()]);
                break;
            case 'setChargeModeAlways':
                renaultev::callDaemon('/vehicles/' . urlencode($vin) . '/charge/mode', 'POST', ['mode' => 'always_charging']);
                $eq->updateInfoCommand('chargeMode', __('mode de charge', __FILE__), 'string', 'always_charging', false, true);
                break;
            case 'setChargeModeSchedule':
                renaultev::callDaemon('/vehicles/' . urlencode($vin) . '/charge/mode', 'POST', ['mode' => 'schedule_mode']);
                $eq->updateInfoCommand('chargeMode', __('mode de charge', __FILE__), 'string', 'schedule_mode', false, true);
                break;
            case 'setChargeLimitMax':
                $lim = max(50, min(100, intval(round(floatval($_options['slider'] ?? 80) / 5) * 5)));
                renaultev::callDaemon('/vehicles/' . urlencode($vin) . '/charge/limits', 'POST', ['min' => 20, 'max' => $lim]);
                $eq->updateInfoCommand('chargeLimitMax', __('limite charge max', __FILE__), 'numeric', $lim, false, true, '%');
                break;
            case 'startClimate':
                $eq->startClimateDefault(isset($_options['slider']) ? floatval($_options['slider']) : null);
                break;
            case 'startClimateTemp':
                $rawTemp = isset($_options['slider']) ? floatval($_options['slider']) : floatval($eq->getConfiguration('cfgClimateTemp', 21.0));
                $temp = max(16.0, min(26.0, round($rawTemp * 2) / 2));
                $eq->setConfiguration('cfgClimateTemp', $temp);
                $eq->save(true);
                $eq->updateInfoCommand('climateSetpoint', __('consigne température clim', __FILE__), 'numeric', $temp, false, true, '°C');
                $eq->startClimateDefault($temp);
                break;
            case 'stopClimate':
                renaultev::callDaemon('/vehicles/' . urlencode($vin) . '/climate/stop', 'POST');
                break;
            case 'liveStart':
                $eq->setLiveMode(true);
                break;
            case 'liveStop':
                $eq->setLiveMode(false);
                break;
            default:
                throw new Exception('Action inconnue : ' . $logicalId);
        }
    }
}
