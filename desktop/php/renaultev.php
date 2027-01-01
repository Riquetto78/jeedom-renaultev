<?php
if (!isConnect('admin')) {
    throw new Exception('{{401 - Accès non autorisé}}');
}

$plugin = plugin::byId('renaultev');
sendVarToJS('eqType', $plugin->getId());
$eqLogics = eqLogic::byType($plugin->getId());

$internalUrl = network::getNetworkAccess('internal', 'proto:dns:port');
$externalUrl = network::getNetworkAccess('external', 'proto:dns:port');
$baseUrl = empty($externalUrl) ? $internalUrl : $externalUrl;
$apiKey = renaultev::getApiKey();

$listedCars = [];
try {
    $dInfo = renaultev::deamon_info();
    if ($dInfo['state'] === 'ok') {
        $resp = renaultev::callDaemon('/vehicles', 'GET', null, 15);
        $listedCars = $resp['vehicles'] ?? [];
    }
} catch (Exception $e) {
    $listedCars = [];
}

$vehicleImgs = [];
$imgDir = __DIR__ . '/../../data/img/vehicles';
if (is_dir($imgDir)) {
    foreach (scandir($imgDir) as $f) {
        if ($f !== '.' && $f !== '..' && preg_match('/\.(svg|png|jpe?g|webp|avif)$/i', $f)) {
            $vehicleImgs[] = $f;
        }
    }
}
if (empty($vehicleImgs)) {
    $vehicleImgs[] = 'generic_ev.svg';
}
?>

<div class="row row-overflow">
    <div class="col-xs-12 eqLogicThumbnailDisplay">
        <legend><i class="fas fa-cog"></i> {{Gestion}}</legend>
        <div class="eqLogicThumbnailContainer">
            <div class="cursor eqLogicAction logoPrimary" data-action="add">
                <i class="fas fa-plus-circle"></i>
                <br>
                <span>{{Ajouter}}</span>
            </div>
            <div class="cursor eqLogicAction logoSecondary" data-action="gotoPluginConf">
                <i class="fas fa-wrench"></i>
                <br>
                <span>{{Configuration}}</span>
            </div>
        </div>
        <legend><i class="fas fa-car"></i> {{Mes véhicules Renault EV}}</legend>
        <input class="form-control" placeholder="{{Rechercher}}" id="in_searchEqlogic" />
        <div class="eqLogicThumbnailContainer">
            <?php
            foreach ($eqLogics as $car) {
                $opacity = $car->getIsEnable() ? '' : 'disableCard';
                echo '<div class="eqLogicDisplayCard cursor ' . $opacity . '" data-eqLogic_id="' . $car->getId() . '">';
                echo '<img src="' . $plugin->getPathImgIcon() . '"/>';
                echo '<br>';
                echo '<span class="name">' . $car->getHumanName(true, true) . '</span>';
                echo '</div>';
            }
            ?>
        </div>
    </div>

    <div class="col-xs-12 eqLogic" style="display: none;">
        <div class="input-group pull-right" style="display:inline-flex">
            <span class="input-group-btn">
                <a class="btn btn-default btn-sm eqLogicAction roundedLeft" data-action="configure"><i class="fas fa-cogs"></i> {{Configuration avancée}}</a>
                <a class="btn btn-sm btn-success eqLogicAction" data-action="save"><i class="fas fa-check-circle"></i> {{Sauvegarder}}</a>
                <a class="btn btn-danger btn-sm eqLogicAction roundedRight" data-action="remove"><i class="fas fa-minus-circle"></i> {{Supprimer}}</a>
            </span>
        </div>

        <ul class="nav nav-tabs" role="tablist">
            <li role="presentation"><a href="#" class="eqLogicAction" data-action="returnToThumbnailDisplay"><i class="fas fa-arrow-circle-left"></i></a></li>
            <li role="presentation" class="active"><a href="#eqlogictab" role="tab" data-toggle="tab"><i class="fas fa-tachometer-alt"></i> {{Équipement}}</a></li>
            <li role="presentation"><a href="#controltab" role="tab" data-toggle="tab"><i class="fas fa-sliders-h"></i> {{Contrôle & Charge}}</a></li>
            <li role="presentation"><a href="#commandtab" role="tab" data-toggle="tab"><i class="fas fa-list-alt"></i> {{Commandes}}</a></li>
            <li role="presentation"><a href="#livetab" role="tab" data-toggle="tab"><i class="fas fa-wifi"></i> {{Mode live}}</a></li>
        </ul>

        <div class="tab-content" style="height:calc(100% - 50px);overflow:auto;overflow-x:hidden;">
            <!-- Onglet Équipement -->
            <div role="tabpanel" class="tab-pane active" id="eqlogictab">
                <br />
                <form class="form-horizontal">
                    <fieldset>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Nom du véhicule}}</label>
                            <div class="col-sm-3">
                                <input type="text" class="eqLogicAttr form-control" data-l1key="id" style="display:none;" />
                                <input type="text" class="eqLogicAttr form-control" data-l1key="name" placeholder="{{Nom du véhicule}}" />
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Objet parent}}</label>
                            <div class="col-sm-3">
                                <select id="sel_object" class="eqLogicAttr form-control" data-l1key="object_id">
                                    <option value="">{{Aucun}}</option>
                                    <?php
                                    foreach (jeeObject::all() as $object) {
                                        echo '<option value="' . $object->getId() . '">' . $object->getName() . '</option>';
                                    }
                                    ?>
                                </select>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Catégories}}</label>
                            <div class="col-sm-9">
                                <?php
                                foreach (jeedom::getConfiguration('eqLogic:category') as $key => $value) {
                                    echo '<label class="checkbox-inline">';
                                    echo '<input type="checkbox" class="eqLogicAttr" data-l1key="category" data-l2key="' . $key . '" />' . $value['name'];
                                    echo '</label>';
                                }
                                ?>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label"></label>
                            <div class="col-sm-9">
                                <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="isEnable" checked />{{Actif}}</label>
                                <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="isVisible" checked />{{Visible}}</label>
                            </div>
                        </div>

                        <legend><i class="fas fa-car"></i> {{Identification & Affichage}}</legend>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Véhicule (VIN)}}</label>
                            <div class="col-sm-4">
                                <select class="eqLogicAttr form-control" data-l1key="logicalId">
                                    <option value="">{{Sélectionner un véhicule}}</option>
                                    <?php
                                    foreach ($listedCars as $c) {
                                        $vin = htmlspecialchars((string)($c['vin'] ?? ''), ENT_QUOTES);
                                        $label = htmlspecialchars(($c['name'] ?? $c['model'] ?? 'Véhicule') . ' (' . ($c['vin'] ?? '') . ')', ENT_QUOTES);
                                        echo '<option value="' . $vin . '">' . $label . '</option>';
                                    }
                                    ?>
                                </select>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Image (débranchée)}}</label>
                            <div class="col-sm-4" style="display:flex;gap:6px;align-items:center;">
                                <select id="sel_renaultev_img_unplugged" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="vehicleImage">
                                    <?php foreach ($vehicleImgs as $imgFile) { ?>
                                        <option value="<?php echo htmlspecialchars($imgFile, ENT_QUOTES); ?>"><?php echo htmlspecialchars($imgFile); ?></option>
                                    <?php } ?>
                                </select>
                                <button type="button" class="btn btn-default btn-sm bt_renaultev_upload_img" data-target="#sel_renaultev_img_unplugged" title="{{Téléverser une image}}"><i class="fas fa-upload"></i> {{Téléverser}}</button>
                            </div>
                            <div class="col-sm-4">
                                <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="widgetTemplate" checked />{{Utiliser le widget Renault EV}}</label>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Image (branchée)}}</label>
                            <div class="col-sm-4" style="display:flex;gap:6px;align-items:center;">
                                <select id="sel_renaultev_img_plugged" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="vehicleImagePlugged">
                                    <option value="">{{Automatique (*_branchee / identique)}}</option>
                                    <?php foreach ($vehicleImgs as $imgFile) { ?>
                                        <option value="<?php echo htmlspecialchars($imgFile, ENT_QUOTES); ?>"><?php echo htmlspecialchars($imgFile); ?></option>
                                    <?php } ?>
                                </select>
                                <button type="button" class="btn btn-default btn-sm bt_renaultev_upload_img" data-target="#sel_renaultev_img_plugged" title="{{Téléverser une image}}"><i class="fas fa-upload"></i> {{Téléverser}}</button>
                            </div>
                            <input type="file" id="in_renaultev_img_upload" accept=".png,.jpg,.jpeg,.webp,.svg" style="display:none;" />
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Tuiles affichées sur le widget}}</label>
                            <div class="col-sm-9">
                                <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="widgetTile_rangeEV" checked />{{Autonomie EV}}</label>
                                <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="widgetTile_odometer" checked />{{Odomètre}}</label>
                                <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="widgetTile_climate" checked />{{Climatisation}}</label>
                                <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="widgetTile_chargeMode" checked />{{Mode de charge}}</label>
                                <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="widgetTile_batteryTemp" checked />{{Temp. batterie}}</label>
                                <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="widgetTile_power" checked />{{Puissance charge}}</label>
                                <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="widgetTile_remainingTime" />{{Durée restante}}</label>
                                <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="widgetTile_chargeLimitMax" checked />{{Limite SoC max}}</label>
                                <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="widgetTile_externalTemp" checked />{{Temp. extérieure}}</label>
                                <span class="help-block" style="margin:4px 0 0;font-size:11px;">{{Les tuiles dont la donnée n'est pas remontée par le véhicule sont automatiquement masquées. Les plannings véhicule s'affichent automatiquement dans le widget lorsque le mode différé est actif.}}</span>
                            </div>
                        </div>

                        <legend><i class="fas fa-sync-alt"></i> {{Actualisation des données}}</legend>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Fréquence d'actualisation}}</label>
                            <div class="col-sm-2">
                                <div class="input-group">
                                    <input type="number" min="0" step="1" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="updateFrequency" placeholder="15" />
                                    <span class="input-group-addon">min</span>
                                </div>
                            </div>
                            <span class="help-block col-sm-6">{{0 pour désactiver. Défaut : 15 min (lecture serveurs Kamereon).}}</span>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Fréquence mode live}}</label>
                            <div class="col-sm-2">
                                <div class="input-group">
                                    <input type="number" min="1" step="1" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="updateLiveModeFrequency" placeholder="3" />
                                    <span class="input-group-addon">min</span>
                                </div>
                            </div>
                        </div>

                        <legend><i class="fas fa-coffee"></i> {{Soutenir le développement}}</legend>
                        <div class="form-group">
                            <label class="col-sm-3 control-label"></label>
                            <div class="col-sm-9">
                                <a href="https://ko-fi.com/riquet78" target="_blank" rel="noopener noreferrer" class="btn btn-default" style="background-color:#FF5E5B;border-color:#FF5E5B;color:#fff;">
                                    <i class="fas fa-coffee"></i> {{M'offrir un café sur Ko-fi}}
                                </a>
                                <span class="help-block" style="margin:6px 0 0;">{{Ce plugin est gratuit et open-source. Si vous l'appréciez, vous pouvez soutenir sa maintenance sur Ko-fi.}}</span>
                            </div>
                        </div>
                    </fieldset>
                </form>
            </div>

            <!-- Onglet Contrôle & Charge -->
            <div role="tabpanel" class="tab-pane" id="controltab">
                <br />
                <div class="alert alert-info">
                    <i class="fas fa-info-circle"></i> {{Sauvegardez l'équipement après toute modification de paramètre avant d'appliquer un réglage au véhicule.}}
                </div>
                <form class="form-horizontal">
                    <div class="row">
                        <!-- Bloc Charge & Climatisation -->
                        <div class="col-md-6">
                            <div class="panel panel-success">
                                <div class="panel-heading">
                                    <h3 class="panel-title"><i class="fas fa-charging-station"></i> {{Charge & Climatisation}}
                                        <button type="button" class="btn btn-xs btn-default pull-right bt_renaultev_apply_ctrl" data-target="charge"><i class="fas fa-upload"></i> {{Appliquer charge}}</button>
                                    </h3>
                                </div>
                                <div class="panel-body">
                                    <div class="form-group">
                                        <label class="col-sm-5 control-label">{{Mode de charge véhicule}}</label>
                                        <div class="col-sm-7">
                                            <select class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="cfgChargeMode">
                                                <option value="always_charging">{{Charge immédiate (always_charging)}}</option>
                                                <option value="schedule_mode">{{Charge différée / programmée (schedule_mode)}}</option>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="form-group">
                                        <label class="col-sm-5 control-label">{{Stratégie d'arrêt de charge}}</label>
                                        <div class="col-sm-7">
                                            <select class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="cfgStopStrategy">
                                                <option value="auto">{{Auto : arrêt/pause natif puis fallback différé (recommandé Zoé)}}</option>
                                                <option value="native_only">{{Arrêt/pause natif uniquement (Mégane/R5/Scénic)}}</option>
                                                <option value="schedule_only">{{Bascule en mode différé uniquement}}</option>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="form-group">
                                        <label class="col-sm-5 control-label">{{Limite SoC max véhicule (%)}}</label>
                                        <div class="col-sm-4">
                                            <input type="number" min="0" max="100" step="5" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="cfgLimitMax" placeholder="0 (ignoré)" />
                                        </div>
                                        <div class="col-sm-3">
                                            <span class="help-block" style="margin:4px 0 0;font-size:11px;">{{Modèles compatibles}}</span>
                                        </div>
                                    </div>
                                    <hr style="margin:10px 0;" />
                                    <div class="form-group">
                                        <label class="col-sm-5 control-label">{{Température climatisation (°C)}}</label>
                                        <div class="col-sm-3">
                                            <input type="number" step="0.5" min="16" max="26" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="cfgClimateTemp" placeholder="21" />
                                        </div>
                                        <div class="col-sm-4">
                                            <button type="button" class="btn btn-sm btn-info bt_renaultev_apply_ctrl" data-target="climate"><i class="fas fa-fan"></i> {{Lancer Clim}}</button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Bloc Programmation de charge (Jeedom) -->
                        <div class="col-md-6">
                            <div class="panel panel-default">
                                <div class="panel-heading">
                                    <h3 class="panel-title"><i class="fas fa-calendar-alt"></i> {{Programmation de charge (Jeedom)}}</h3>
                                </div>
                                <div class="panel-body">
                                    <div class="help-block" style="margin-top:0;margin-bottom:10px;font-size:11px;">
                                        {{Indépendant de l'application MyRenault : Jeedom lance automatiquement la charge à l'heure de début (si le véhicule est branché) et l'arrête à l'heure de fin. Pensez à sauvegarder l'équipement.}}
                                    </div>
                                    <div class="form-group">
                                        <label class="col-sm-3 control-label">{{Plage 1}}</label>
                                        <div class="col-sm-9" style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                                            <label class="checkbox-inline" style="margin:0;padding-top:0;"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="cfgJeedomSched1Enabled" /> {{Actif}}</label>
                                            <span>{{Début}}</span>
                                            <input type="time" class="eqLogicAttr form-control input-sm" data-l1key="configuration" data-l2key="cfgJeedomSched1Start" style="width:105px;" />
                                            <span>{{Fin}}</span>
                                            <input type="time" class="eqLogicAttr form-control input-sm" data-l1key="configuration" data-l2key="cfgJeedomSched1End" style="width:105px;" />
                                        </div>
                                    </div>
                                    <div class="form-group">
                                        <label class="col-sm-3 control-label">{{Plage 2}}</label>
                                        <div class="col-sm-9" style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                                            <label class="checkbox-inline" style="margin:0;padding-top:0;"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="cfgJeedomSched2Enabled" /> {{Actif}}</label>
                                            <span>{{Début}}</span>
                                            <input type="time" class="eqLogicAttr form-control input-sm" data-l1key="configuration" data-l2key="cfgJeedomSched2Start" style="width:105px;" />
                                            <span>{{Fin}}</span>
                                            <input type="time" class="eqLogicAttr form-control input-sm" data-l1key="configuration" data-l2key="cfgJeedomSched2End" style="width:105px;" />
                                        </div>
                                    </div>
                                    <hr style="margin:10px 0;" />
                                    <div class="form-group">
                                        <label class="col-sm-5 control-label">{{Arrêt auto au SoC (%)}}</label>
                                        <div class="col-sm-3">
                                            <input type="number" min="0" max="99" step="5" class="eqLogicAttr form-control input-sm" data-l1key="configuration" data-l2key="cfgJeedomSocStopLimit" placeholder="0" />
                                        </div>
                                        <div class="col-sm-4">
                                            <span class="help-block" style="margin:2px 0 0;font-size:11px;">{{0 = désactivé (ex. 80 pour Zoé)}}</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="row">
                        <!-- Bloc Suivi Assurance petit rouleur -->
                        <div class="col-md-6">
                            <div class="panel panel-info">
                                <div class="panel-heading">
                                    <h3 class="panel-title"><i class="fas fa-shield-alt"></i> {{Suivi Assurance petit rouleur}}</h3>
                                </div>
                                <div class="panel-body">
                                    <div class="form-group">
                                        <label class="col-sm-5 control-label">{{Activer le suivi kilométrique}}</label>
                                        <div class="col-sm-4">
                                            <input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="insEnabled" />
                                        </div>
                                    </div>
                                    <div class="form-group">
                                        <label class="col-sm-5 control-label">{{Date anniversaire contrat}}</label>
                                        <div class="col-sm-5">
                                            <input type="date" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="insAnniversaryDate" />
                                        </div>
                                    </div>
                                    <div class="form-group">
                                        <label class="col-sm-5 control-label">{{Km de départ}}</label>
                                        <div class="col-sm-7" style="display:flex;gap:6px;align-items:center;">
                                            <input type="number" min="0" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="insStartKm" placeholder="Ex: 22000" style="max-width:130px;" />
                                            <button type="button" class="btn btn-default btn-sm" id="bt_renaultev_load_odo" title="{{Charger le kilométrage actuel du véhicule}}"><i class="fas fa-tachometer-alt"></i> {{Km actuel}}</button>
                                        </div>
                                    </div>
                                    <div class="form-group">
                                        <label class="col-sm-5 control-label">{{Forfait annuel (km)}}</label>
                                        <div class="col-sm-4"><input type="number" min="100" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="insAnnualMaxKm" placeholder="Ex: 8000" /></div>
                                    </div>
                                    <div class="form-group">
                                        <label class="col-sm-5 control-label">{{Seuil d'alerte (+ %)}}</label>
                                        <div class="col-sm-3"><input type="number" min="1" max="100" step="0.5" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="insAlertThresholdPct" placeholder="10" /></div>
                                        <span class="help-block col-sm-4" style="margin:2px 0 0;font-size:11px;">{{Déclenche `insAlert = 1` en cas de rythme trop élevé ou dépassement du forfait.}}</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </form>
            </div>

            <!-- Onglet Commandes -->
            <div role="tabpanel" class="tab-pane" id="commandtab">
                <a class="btn btn-default btn-sm pull-right cmdAction" data-action="add" style="margin-top:5px;"><i class="fas fa-plus-circle"></i> {{Ajouter une commande}}</a>
                <br><br>
                <div class="table-responsive">
                    <table id="table_cmd" class="table table-bordered table-condensed">
                        <thead>
                            <tr>
                                <th class="hidden-xs" style="width:60px;">ID</th>
                                <th style="min-width:200px;">{{Nom}}</th>
                                <th>{{Type}}</th>
                                <th>{{LogicalId}}</th>
                                <th>{{Paramètres}}</th>
                                <th style="min-width:220px;">{{Options}}</th>
                                <th>{{État}}</th>
                                <th style="width:150px;">{{Actions}}</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>

            <!-- Onglet Mode live -->
            <div role="tabpanel" class="tab-pane" style="padding:1em;" id="livetab">
                <p><i class="fas fa-info-circle"></i> {{Le mode live accélère le rafraîchissement quand le véhicule roule ou charge (à déclencher via scénario ou raccourci téléphone).}}</p>
                <p><strong>{{URL démarrage}} :</strong> <code><?php echo htmlspecialchars($baseUrl); ?>/plugins/renaultev/core/api/renaultev.php?apikey=<?php echo htmlspecialchars($apiKey); ?>&amp;vin=<span class="renaultev_live_vin">VIN</span>&amp;action=liveStart</code></p>
                <p><strong>{{URL arrêt}} :</strong> <code><?php echo htmlspecialchars($baseUrl); ?>/plugins/renaultev/core/api/renaultev.php?apikey=<?php echo htmlspecialchars($apiKey); ?>&amp;vin=<span class="renaultev_live_vin">VIN</span>&amp;action=liveStop</code></p>
            </div>
        </div>
    </div>
</div>

<?php include_file('desktop', 'renaultev', 'js', 'renaultev'); ?>
<?php include_file('core', 'plugin.template', 'js'); ?>
