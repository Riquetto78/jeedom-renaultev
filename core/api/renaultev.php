<?php
/* This file is part of Jeedom.
 *
 * Jeedom is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

require_once dirname(__FILE__) . '/../../../../core/php/core.inc.php';

if (!jeedom::apiAccess(init('apikey'), 'renaultev')) {
    echo __('Vous n\'êtes pas autorisé à effectuer cette action', __FILE__);
    die();
}

$vin = init('vin');
$action = init('action');
if (empty($vin)) {
    echo 'Missing vin';
    die();
}

$eq = renaultev::byLogicalId($vin, 'renaultev');
if (!is_object($eq)) {
    echo 'Vehicle not found';
    die();
}

if ($action === 'liveStart') {
    $eq->setLiveMode(true);
    echo 'OK';
} elseif ($action === 'liveStop') {
    $eq->setLiveMode(false);
    echo 'OK';
} else {
    echo 'Unknown action';
}
