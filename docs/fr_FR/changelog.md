# Changelog — Renault EV (`renaultev`)

## v1.0.1 (2026-12-31)
- Widget Dashboard : affichage de l'écart kilométrique à date par rapport au rythme théorique du forfait directement dans le badge **Assurance** (`Assur. ±X% (±Y km)`).
- Images véhicule : ajout d'un cache-busting automatique (`?v=<filemtime>`) sur les images débranchée et branchée pour rafraîchir immédiatement le cache navigateur lors d'un remplacement d'image sous le même nom.

## v1.0.0 (2026-12-16)
- Première version complète du plugin générique **Renault EV** (Renault, Dacia, Mobilize) basé sur Python 3 (`renault-api` + `aiohttp`) et PHP 8.
- Démon Python isolé (`venv` via `packages.json` `post-install`, port par défaut `8096`), configuration sécurisée (`0600` supprimée au démarrage, `X-API-Key`) et protection anti-verrouillage Gigya (backoff 30 min sur `403042`/`403120`).
- Détection dynamique des endpoints par modèle (Zoé Phase 1 & Phase 2, Mégane/Scénic/R5/Twingo/Kangoo E-Tech, Dacia Spring, etc.).
- Onglet **Contrôle & Charge** à 3 panneaux :
  - **Charge & Climatisation** : mode immédiat/différé, stratégie d'arrêt configurable (`auto` avec fallback `schedule_mode` pour Zoé, `native_only`, `schedule_only`), limite SoC native (modèles compatibles), température clim.
  - **Programmation de charge (Jeedom)** : 2 plages horaires indépendantes + seuil d'arrêt automatique au SoC (%).
  - **Suivi Assurance petit rouleur** : calcul annuel automatique par date anniversaire, bouton **Km actuel**, alertes `insAlert` / `insAlertMessage` et badge dédié sur le widget.
- Commande slider `startClimateTemp` (`16–26 °C`) et sélecteur de température intégré au-dessus du bouton **Clim** sur le widget.
- Widgets Dashboard & Mobile Jeedom v4 responsives : choix des tuiles affichées + masquage automatique des données non remontées, prochain créneau horaire à côté du badge **Différé**, planning hebdomadaire complet au survol de **Différé**, date de mise à jour formatée en heure locale (`JJ/MM/AAAA HH:MM`), téléversement d'images personnalisées (débranchée / branchée).
- Mode live via URL API (`liveStart` / `liveStop`).
