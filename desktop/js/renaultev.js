/* global jeedom, init */

$('#table_cmd').sortable({
    axis: 'y',
    cursor: 'move',
    items: '.cmd',
    placeholder: 'ui-state-highlight',
    tolerance: 'intersect',
    forcePlaceholderSize: true
});

function addCmdToTable(_cmd) {
    if (!isset(_cmd)) {
        _cmd = { configuration: {} };
    }
    if (!isset(_cmd.configuration)) {
        _cmd.configuration = {};
    }
    var tr = '<tr class="cmd" data-cmd_id="' + init(_cmd.id) + '">';
    tr += '<td class="hidden-xs"><span class="cmdAttr" data-l1key="id"></span></td>';
    tr += '<td><input class="cmdAttr form-control input-sm" data-l1key="name" placeholder="{{Nom}}"></td>';
    tr += '<td><span class="type" type="' + init(_cmd.type) + '">' + jeedom.cmd.availableType() + '</span>';
    tr += '<span class="subType" subType="' + init(_cmd.subType) + '"></span></td>';
    tr += '<td><input class="cmdAttr form-control input-sm" data-l1key="logicalId"></td>';
    tr += '<td>';
    tr += '<input class="cmdAttr form-control input-sm" data-l1key="unite" placeholder="{{Unité}}" style="width:70px;display:inline-block;margin-right:4px;">';
    tr += '</td>';
    tr += '<td>';
    tr += '<label class="checkbox-inline"><input type="checkbox" class="cmdAttr" data-l1key="isVisible" checked />{{Afficher}}</label> ';
    tr += '<label class="checkbox-inline"><input type="checkbox" class="cmdAttr" data-l1key="isHistorized" />{{Historiser}}</label>';
    tr += '</td>';
    tr += '<td><span class="cmdAttr" data-l1key="htmlstate"></span></td>';
    tr += '<td>';
    if (is_numeric(_cmd.id)) {
        tr += '<a class="btn btn-default btn-xs cmdAction" data-action="configure"><i class="fas fa-cogs"></i></a> ';
        tr += '<a class="btn btn-default btn-xs cmdAction" data-action="test"><i class="fas fa-rss"></i> {{Tester}}</a> ';
    }
    tr += '<i class="fas fa-minus-circle pull-right cmdAction cursor" data-action="remove"></i>';
    tr += '</td>';
    tr += '</tr>';

    $('#table_cmd tbody').append(tr);
    var $tr = $('#table_cmd tbody tr').last();
    jeedom.eqLogic.buildSelectCmd({
        id: $('.eqLogicAttr[data-l1key=id]').value(),
        filter: { type: 'info' },
        error: function (error) {
            $('#div_alert').showAlert({ message: error.message, level: 'danger' });
        },
        success: function () {
            $tr.setValues(_cmd, '.cmdAttr');
            jeedom.cmd.changeType($tr, init(_cmd.subType));
        }
    });
}

$('.eqLogicAttr[data-l1key=logicalId]').on('change', function () {
    var vin = $(this).val() || 'VIN';
    $('.renaultev_live_vin').text(vin);
});

$('.bt_renaultev_apply_ctrl').off('click').on('click', function () {
    var eqId = $('.eqLogicAttr[data-l1key=id]').value();
    var target = $(this).data('target');
    if (!eqId) {
        $('#div_alert').showAlert({ message: '{{Veuillez d\'abord sauvegarder l\'équipement.}}', level: 'warning' });
        return;
    }
    var eqValues = $('.eqLogic').getValues('.eqLogicAttr');
    var cfg = (eqValues && eqValues[0] && eqValues[0].configuration) ? eqValues[0].configuration : {};
    $.ajax({
        type: 'POST',
        url: 'plugins/renaultev/core/ajax/renaultev.ajax.php',
        dataType: 'json',
        data: {
            action: 'applyControl',
            eqLogic_id: eqId,
            target: target,
            config: JSON.stringify(cfg)
        },
        success: function (data) {
            if (data.state !== 'ok') {
                $('#div_alert').showAlert({ message: data.result, level: 'danger' });
                return;
            }
            modifyWithoutSave = false;
            $('#div_alert').showAlert({ message: '{{Commande envoyée au véhicule avec succès.}}', level: 'success' });
        }
    });
});

$('#bt_renaultev_load_odo').off('click').on('click', function () {
    var eqId = $('.eqLogicAttr[data-l1key=id]').value();
    if (!eqId) {
        $('#div_alert').showAlert({ message: '{{Veuillez d\'abord sauvegarder l\'équipement.}}', level: 'warning' });
        return;
    }
    $.ajax({
        type: 'POST',
        url: 'plugins/renaultev/core/ajax/renaultev.ajax.php',
        dataType: 'json',
        data: {
            action: 'getCurrentOdometer',
            eqLogic_id: eqId
        },
        success: function (resp) {
            if (!resp || resp.state !== 'ok' || !resp.result || resp.result.odometer === undefined) {
                $('#div_alert').showAlert({ message: (resp && resp.result) ? resp.result : '{{Impossible de lire l\'odomètre}}', level: 'danger' });
                return;
            }
            $('.eqLogicAttr[data-l1key=configuration][data-l2key=insStartKm]').val(resp.result.odometer).trigger('change');
            $('#div_alert').showAlert({ message: '{{Kilométrage actuel chargé}} (' + resp.result.odometer + ' km). {{Pensez à sauvegarder l\'équipement.}}', level: 'success' });
        }
    });
});

var renaultevUploadTarget = null;
$('.bt_renaultev_upload_img').off('click').on('click', function () {
    renaultevUploadTarget = $(this).data('target');
    $('#in_renaultev_img_upload').val('').trigger('click');
});

$('#in_renaultev_img_upload').off('change').on('change', function () {
    var file = this.files && this.files[0];
    if (!file || !renaultevUploadTarget) return;

    var fd = new FormData();
    fd.append('action', 'uploadImage');
    fd.append('file', file);

    $.ajax({
        type: 'POST',
        url: 'plugins/renaultev/core/ajax/renaultev.ajax.php',
        data: fd,
        processData: false,
        contentType: false,
        dataType: 'json',
        success: function (resp) {
            if (!resp || resp.state !== 'ok' || !resp.result || !resp.result.filename) {
                $('#div_alert').showAlert({ message: (resp && resp.result) ? resp.result : '{{Erreur lors du téléversement}}', level: 'danger' });
                return;
            }
            var fn = resp.result.filename;
            ['#sel_renaultev_img_unplugged', '#sel_renaultev_img_plugged'].forEach(function (sel) {
                if ($(sel + ' option[value="' + fn + '"]').length === 0) {
                    $(sel).append($('<option>', { value: fn, text: fn }));
                }
            });
            $(renaultevUploadTarget).val(fn);
            $('#div_alert').showAlert({ message: '{{Image téléversée : }} ' + fn + '. {{Pensez à sauvegarder l\'équipement.}}', level: 'success' });
        },
        error: function () {
            $('#div_alert').showAlert({ message: '{{Erreur réseau lors du téléversement}}', level: 'danger' });
        }
    });
});
