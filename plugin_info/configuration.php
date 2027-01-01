<?php
/* This file is part of Jeedom.
 *
 * Jeedom is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

require_once dirname(__FILE__) . '/../../../core/php/core.inc.php';

if (!isConnect('admin')) {
    include_file('desktop', '404', 'php');
    die();
}

$locales = [
    'fr_FR' => 'France (fr_FR)',
    'fr_BE' => 'Belgique FR (fr_BE)',
    'nl_BE' => 'Belgique NL (nl_BE)',
    'fr_CH' => 'Suisse FR (fr_CH)',
    'de_CH' => 'Suisse DE (de_CH)',
    'fr_LU' => 'Luxembourg (fr_LU)',
    'en_GB' => 'Royaume-Uni (en_GB)',
    'de_DE' => 'Allemagne (de_DE)',
    'es_ES' => 'Espagne (es_ES)',
    'it_IT' => 'Italie (it_IT)',
    'nl_NL' => 'Pays-Bas (nl_NL)',
    'pt_PT' => 'Portugal (pt_PT)',
    'de_AT' => 'Autriche (de_AT)',
    'pl_PL' => 'Pologne (pl_PL)',
    'sv_SE' => 'Suède (sv_SE)',
    'nb_NO' => 'Norvège (nb_NO)',
    'da_DK' => 'Danemark (da_DK)',
];
?>
<form class="form-horizontal">
    <fieldset>
        <div class="form-group">
            <label class="col-lg-4 control-label">{{Pays / Locale MyRenault}}</label>
            <div class="col-lg-3">
                <select class="configKey form-control" data-l1key="locale">
                    <?php foreach ($locales as $code => $label) { ?>
                        <option value="<?php echo htmlspecialchars($code, ENT_QUOTES); ?>"><?php echo htmlspecialchars($label); ?></option>
                    <?php } ?>
                </select>
            </div>
        </div>
        <div class="form-group">
            <label class="col-lg-4 control-label">{{Email du compte MyRenault / MyDacia}}</label>
            <div class="col-lg-3">
                <input class="configKey form-control" data-l1key="username" autocomplete="username" />
            </div>
        </div>
        <div class="form-group">
            <label class="col-lg-4 control-label">{{Mot de passe}}</label>
            <div class="col-lg-3">
                <input class="configKey form-control" data-l1key="password" type="password" autocomplete="current-password" />
            </div>
        </div>
        <div class="form-group">
            <label class="col-lg-4 control-label">{{ID Compte Kamereon (optionnel)}}</label>
            <div class="col-lg-3">
                <input class="configKey form-control" data-l1key="account_id" placeholder="{{Auto-détection si vide}}" />
            </div>
            <div class="col-lg-5">
                <span class="help-block" style="margin:6px 0 0;">{{Laisser vide pour sélectionner automatiquement le compte contenant vos véhicules.}}</span>
            </div>
        </div>
        <div class="form-group" id="renaultev_login_test">
            <label class="col-lg-4 control-label">{{Connexion compte (Gigya / Kamereon)}}</label>
            <div class="col-lg-6">
                <button type="button" class="btn btn-info" id="bt_renaultev_test_login">
                    <i class="fas fa-plug"></i> {{Tester la connexion}}
                </button>
                <span id="renaultev_login_status" style="margin-left:10px;">
                    <span class="label label-default">{{Non testé}}</span>
                </span>
            </div>
        </div>
        <div class="form-group">
            <label class="col-lg-4 control-label">{{Port du démon Python}}</label>
            <div class="col-lg-2">
                <input class="configKey form-control" data-l1key="port_server" type="number" min="1024" max="65535" placeholder="8096" />
            </div>
        </div>
        <hr />
        <div class="form-group">
            <label class="col-lg-4 control-label">{{Soutenir le développement}}</label>
            <div class="col-lg-8">
                <a href="https://ko-fi.com/riquet78" target="_blank" rel="noopener noreferrer" class="btn btn-default" style="background-color:#FF5E5B;border-color:#FF5E5B;color:#fff;">
                    <i class="fas fa-coffee"></i> {{M'offrir un café sur Ko-fi}}
                </a>
                <span class="help-block" style="margin:6px 0 0;">{{Ce plugin est gratuit et open-source. Si vous l'appréciez, vous pouvez soutenir sa maintenance sur Ko-fi.}}</span>
            </div>
        </div>
    </fieldset>
</form>

<script>
(function () {
    var $status = $('#renaultev_login_status');

    $('#bt_renaultev_test_login').off('click').on('click', function (e) {
        e.preventDefault();
        var $btn = $(this);
        $btn.prop('disabled', true);
        $status.html('<span class="label label-info">{{Connexion en cours...}}</span>');

        $.ajax({
            type: 'POST',
            url: 'plugins/renaultev/core/ajax/renaultev.ajax.php',
            dataType: 'json',
            data: {
                action: 'testLogin',
                locale: $('[data-l1key="locale"]').val(),
                username: $('[data-l1key="username"]').val(),
                password: $('[data-l1key="password"]').val(),
                account_id: $('[data-l1key="account_id"]').val()
            }
        }).done(function (resp) {
            if (resp && resp.state === 'ok') {
                var count = (resp.result && resp.result.vehicles_count !== undefined) ? resp.result.vehicles_count : '?';
                var accId = (resp.result && resp.result.account_id) ? resp.result.account_id : '';
                if (accId && !$('[data-l1key="account_id"]').val()) {
                    $('[data-l1key="account_id"]').val(accId);
                }
                $status.html('<span class="label label-success">{{Connecté}} (' + count + ' {{véhicule(s)}})</span>');
                $('#div_alert').showAlert({
                    message: '{{Connexion réussie. Vous pouvez sauvegarder puis (re)démarrer le démon.}}',
                    level: 'success'
                });
            } else {
                var msg = (resp && resp.result) ? resp.result : '{{Erreur de connexion}}';
                $status.html('<span class="label label-danger">{{Échec}}</span>');
                $('#div_alert').showAlert({ message: msg, level: 'danger' });
            }
        }).fail(function () {
            $status.html('<span class="label label-danger">{{Erreur réseau}}</span>');
        }).always(function () {
            $btn.prop('disabled', false);
        });
    });
})();
</script>
