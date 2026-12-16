<?php
/* This file is part of Jeedom.
 *
 * Jeedom is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

require_once dirname(__FILE__) . '/../../../core/php/core.inc.php';

function renaultev_install() {
    if (config::byKey('port_server', 'renaultev', '') === '') {
        config::save('port_server', '8096', 'renaultev');
    }
    if (config::byKey('locale', 'renaultev', '') === '') {
        config::save('locale', 'fr_FR', 'renaultev');
    }
    if (config::byKey('apikey', 'renaultev', '', true) === '') {
        config::save('apikey', config::genKey(48), 'renaultev');
    }
}

function renaultev_update() {
    renaultev_install();
}

function renaultev_remove() {
    if (class_exists('renaultev')) {
        renaultev::deamon_stop();
    }
    @unlink('/tmp/jeedom/renaultev/daemon_cfg.json');
    @unlink('/tmp/jeedom/renaultev/daemon.pid');
}
