# Renault EV — Plugin Jeedom pour Renault, Dacia & Mobilize

[![ko-fi](https://ko-fi.com/img/githubbutton_sm.svg)](https://ko-fi.com/riquet78)

Plugin Jeedom **100 % Python 3 (`aiohttp`) + PHP 8** basé sur [`renault-api`](https://github.com/hacf-fr/renault-api) (authentification Gigya + API Kamereon), couvrant l'ensemble des véhicules électriques et hybrides rechargeables compatibles MyRenault / MyDacia (**Zoé Phase 1 & Phase 2**, **Mégane E-Tech**, **Scénic E-Tech**, **R5 E-Tech**, **Twingo E-Tech**, **Kangoo E-Tech**, **Dacia Spring**, etc.).

## Fonctionnalités principales

- **Multi-modèles & tolérant** : détection automatique des endpoints supportés par chaque véhicule.
- **Sécurité & fiabilité** : aucun mot de passe en ligne de commande ni dans les logs (config `0600` supprimée au démarrage, `X-API-Key`), renouvellement JWT sans reconnexions excessives et backoff automatique de 30 min sur erreur Gigya `403042`/`403120`.
- **Télémétrie** : batterie HV (`%`, `kWh` et `°C` si supportés), état branché / en charge, puissance instantanée (`kW`), durée restante, mode de charge, plannings véhicule, limites SoC natives (modèles compatibles), odomètre (`km`), autonomie électrique (`km`), climatisation, verrouillage (si supporté), GPS protégé contre `(0, 0)`.
- **Contrôle & Programmation de charge Jeedom** :
  - Démarrer / arrêter la charge avec **stratégie d'arrêt configurable** (`auto` avec fallback `schedule_mode` pour Zoé).
  - **2 plages horaires indépendantes gérées par Jeedom** + **seuil d'arrêt automatique au SoC (%)** optionnel.
  - Climatisation à température choisie (`startClimateTemp` slider `16–26 °C` + sélecteur directement au-dessus du bouton **Clim** sur le widget).
- **Suivi Assurance petit rouleur** : période annuelle calculée automatiquement depuis la date anniversaire, bouton **Km actuel**, alertes `insAlert` / `insAlertMessage` et badge dédié sur le widget (0 appel API).
- **Widgets Dashboard & Mobile responsives** : choix des tuiles affichées avec masquage automatique des données non remontées, prochain créneau à côté du badge **Différé**, planning complet au survol, date de mise à jour en heure locale (`JJ/MM/AAAA HH:MM`), images débranchée / branchée personnalisables.
- **Mode live** : accélération du rafraîchissement via URL API (`liveStart` / `liveStop`).
- **Cohabitation** : port démon par défaut **`8096`** (compatible en parallèle de `khgev` sur `8095`).

## Documentation

- [Documentation française](docs/fr_FR/index.md) · [Changelog FR](docs/fr_FR/changelog.md)
- [English documentation](docs/en_US/index.md) · [Changelog EN](docs/en_US/changelog.md)

## Soutenir le développement

Ce plugin est gratuit et open-source. Si vous l'appréciez et souhaitez soutenir sa maintenance : [M'offrir un café sur Ko-fi](https://ko-fi.com/riquet78).

## Licence

Publié sous **GPLv3**.
