<?php
/* This file is part of Jeedom.
 *
 * Jeedom is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

try {
    require_once dirname(__FILE__) . '/../../../../core/php/core.inc.php';
    include_file('core', 'authentification', 'php');

    if (!isConnect('admin')) {
        throw new Exception(__('401 - Accès non autorisé', __FILE__));
    }

    ajax::init();
    $action = init('action');

    if ($action === 'testLogin') {
        $params = [
            'locale' => init('locale', 'fr_FR'),
            'username' => init('username', ''),
            'password' => init('password', ''),
            'account_id' => init('account_id', ''),
        ];
        $res = renaultev::testConnectionStandalone($params);
        ajax::success($res);
    }

    if ($action === 'getVehicles') {
        $res = renaultev::callDaemon('/vehicles', 'GET');
        ajax::success($res['vehicles'] ?? []);
    }

    if ($action === 'getCurrentOdometer') {
        $eqId = intval(init('eqLogic_id'));
        /** @var renaultev $eq */
        $eq = renaultev::byId($eqId);
        if (!is_object($eq) || $eq->getEqType_name() !== 'renaultev') {
            throw new Exception(__('Équipement introuvable', __FILE__));
        }
        $odoCmd = $eq->getCmd('info', 'odometer');
        if (!is_object($odoCmd)) {
            throw new Exception(__('Commande odomètre introuvable', __FILE__));
        }
        $val = $odoCmd->execCmd();
        if (!is_numeric($val)) {
            throw new Exception(__('Kilométrage actuel indisponible', __FILE__));
        }
        ajax::success(['odometer' => round(floatval($val))]);
    }

    if ($action === 'applyControl') {
        $eqId = intval(init('eqLogic_id'));
        $target = init('target');
        /** @var renaultev $eq */
        $eq = renaultev::byId($eqId);
        if (!is_object($eq) || $eq->getEqType_name() !== 'renaultev') {
            throw new Exception(__('Équipement introuvable', __FILE__));
        }
        $cfgJson = init('config');
        if ($cfgJson) {
            $cfgArr = json_decode($cfgJson, true);
            if (is_array($cfgArr)) {
                foreach ($cfgArr as $k => $v) {
                    $eq->setConfiguration($k, $v);
                }
                $eq->save(true);
            }
        }
        if ($target === 'charge') {
            $res = $eq->applyChargeSettings();
            ajax::success($res);
        } elseif ($target === 'climate') {
            $res = $eq->startClimateDefault();
            ajax::success($res);
        } else {
            throw new Exception(__('Action de contrôle inconnue', __FILE__));
        }
    }

    if ($action === 'uploadImage') {
        if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
            throw new Exception(__('Aucun fichier reçu ou erreur d\'envoi', __FILE__));
        }
        if ($_FILES['file']['size'] > 10 * 1024 * 1024) {
            throw new Exception(__('Fichier trop volumineux (max 10 Mo)', __FILE__));
        }
        $origName = basename((string)$_FILES['file']['name']);
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        $allowed = ['png', 'jpg', 'jpeg', 'webp', 'svg'];
        if (!in_array($ext, $allowed, true)) {
            throw new Exception(__('Format non supporté (autorisés : png, jpg, webp, svg)', __FILE__));
        }
        $base = preg_replace('/[^a-zA-Z0-9_-]/', '_', pathinfo($origName, PATHINFO_FILENAME));
        $base = trim((string)$base, '_') ?: 'vehicle';
        $targetDir = realpath(__DIR__ . '/../../data/img/vehicles');
        if (!$targetDir || !is_dir($targetDir)) {
            throw new Exception(__('Répertoire images introuvable', __FILE__));
        }
        $tmpPath = $_FILES['file']['tmp_name'];

        // Redimensionnement automatique (max 640px) si GD disponible pour les images matricielles
        if ($ext !== 'svg' && function_exists('imagecreatefromstring') && function_exists('getimagesize')) {
            $raw = file_get_contents($tmpPath);
            $srcImg = $raw !== false ? @imagecreatefromstring($raw) : false;
            if ($srcImg !== false) {
                $w = imagesx($srcImg);
                $h = imagesy($srcImg);
                if ($w > 640) {
                    $newW = 640;
                    $newH = max(1, intval(round($h * (640 / $w))));
                    $dstImg = imagecreatetruecolor($newW, $newH);
                    imagealphablending($dstImg, false);
                    imagesavealpha($dstImg, true);
                    $trans = imagecolorallocatealpha($dstImg, 0, 0, 0, 127);
                    imagefilledrectangle($dstImg, 0, 0, $newW, $newH, $trans);
                    imagecopyresampled($dstImg, $srcImg, 0, 0, 0, 0, $newW, $newH, $w, $h);
                    imagedestroy($srcImg);
                    $srcImg = $dstImg;
                } else {
                    imagealphablending($srcImg, false);
                    imagesavealpha($srcImg, true);
                }
                $safeName = $base . '.png';
                $destPath = $targetDir . '/' . $safeName;
                imagepng($srcImg, $destPath, 6);
                imagedestroy($srcImg);
                @chmod($destPath, 0644);
                ajax::success(['filename' => $safeName]);
            }
        }

        $safeName = $base . '.' . $ext;
        $destPath = $targetDir . '/' . $safeName;
        if (!move_uploaded_file($tmpPath, $destPath)) {
            throw new Exception(__('Impossible d\'enregistrer l\'image', __FILE__));
        }
        @chmod($destPath, 0644);
        ajax::success(['filename' => $safeName]);
    }

    throw new Exception(__('Aucune méthode correspondante à : ', __FILE__) . $action);
} catch (Exception $e) {
    ajax::error(displayException($e), $e->getCode());
}
