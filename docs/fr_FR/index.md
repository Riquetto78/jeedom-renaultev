# Documentation — Plugin Jeedom **Renault EV** (`renaultev`)

Le plugin **Renault EV** permet de superviser et piloter les véhicules électriques et hybrides rechargeables **Renault**, **Dacia** et **Mobilize** dans Jeedom (v4.4 / v4.6+) via l'API officielle utilisée par MyRenault / MyDacia (**Gigya + Kamereon**, propulsé par [`renault-api`](https://github.com/hacf-fr/renault-api)).

Compatible avec les modèles supportés par l'API Renault : **Zoé (Phase 1 & Phase 2)**, **Mégane E-Tech**, **Scénic E-Tech**, **R5 E-Tech**, **Twingo E-Tech**, **Kangoo E-Tech**, **Dacia Spring**, hybrides E-Tech, etc. Le plugin détecte automatiquement les endpoints supportés par chaque véhicule.

---

## 1. Prérequis

- **Jeedom 4.4+** sous Debian 11 (Bullseye) ou Debian 12 (Bookworm).
- Un compte **MyRenault** ou **MyDacia** actif avec le véhicule associé.
- Un **abonnement de services connectés actif** (ex. *Pack EV Remote Control* / services à distance) pour la lecture de la télémétrie et les commandes à distance.

---

## 2. Installation & Configuration du plugin

1. Installer le plugin depuis le **Market Jeedom**.
2. Lancer **Installation des dépendances** (crée un environnement virtuel Python isolé dans `resources/venv` avec `renault-api` et `aiohttp`, sans impacter le système).
3. Dans la configuration du plugin (**Plugins → Communication → Renault EV**) :
   - **Pays / Locale MyRenault** : `France (fr_FR)` par défaut (ou Belgique, Suisse, Luxembourg, Royaume-Uni, Allemagne, Espagne, Italie, etc.).
   - **Email du compte MyRenault / MyDacia** et **Mot de passe**.
   - **ID Compte Kamereon (optionnel)** : laisser vide pour la détection automatique (rempli automatiquement lors du test de connexion).
   - Cliquer sur **Tester la connexion** pour valider l'accès et afficher le nombre de véhicules détectés, puis **Sauvegarder**.
   - **Port du démon Python** : `8096` par défaut (plage `1024–65535`, permet la cohabitation directe avec `khgev` sur `8095`).
4. Démarrer le démon **Local**.

> **Protection anti-verrouillage Gigya** : le plugin s'appuie sur le renouvellement automatique du jeton JWT Kamereon (sans multiplier les appels `accounts.login`) et active automatiquement une pause sécurité de **30 minutes** en cas d'erreur Gigya `403042` / `403120` afin d'éviter tout verrouillage temporaire du compte.

---

## 3. Configuration d'un véhicule & Onglets

Dans **Plugins → Communication → Renault EV**, ajouter un équipement puis le configurer via ses **4 onglets** :

### Onglet « Équipement »
- **Véhicule (VIN)** : sélectionner le véhicule remonté par le compte MyRenault / MyDacia.
- **Image (débranchée) & Image (branchée)** : choisir une image existante ou cliquer sur **Téléverser** (`.png`, `.jpg`, `.webp`, `.svg`, redimensionnement automatique max `640 px`). Par défaut, l'image branchée bascule automatiquement sur `*_branchee.*` si elle existe.
- **Tuiles affichées sur le widget** : cocher/décocher les petites tuiles métriques à afficher (*Autonomie EV*, *Odomètre*, *Mode de charge*, *Climatisation*, *Temp. batterie*, *Puissance charge*, *Durée restante*, *Limite SoC max*, *Temp. extérieure*). Toute tuile dont la donnée n'est pas remontée par le véhicule est **automatiquement masquée**.
- **Fréquence d'actualisation** (`15` min par défaut) : fréquence de lecture des serveurs Kamereon (`0` pour manuel uniquement).
- **Fréquence mode live** (`3` min par défaut) : fréquence active uniquement lorsque le mode live est déclenché.

### Onglet « Contrôle & Charge » (3 panneaux)
- **Charge & Climatisation** :
  - **Mode de charge véhicule** : *Charge immédiate (`always_charging`)* ou *Charge différée / programmée (`schedule_mode`)* + bouton **Appliquer charge**.
  - **Stratégie d'arrêt de charge** :
    - `Auto` *(recommandé Zoé)* : tente l'arrêt/pause natif, puis bascule automatiquement en `schedule_mode` si l'API le refuse.
    - `Arrêt/pause natif uniquement` *(Mégane / R5 / Scénic E-Tech)*.
    - `Bascule en mode différé uniquement`.
  - **Limite SoC max véhicule (%)** : limite native pour les modèles compatibles (`0` = ignoré sur Zoé).
  - **Température climatisation (°C)** : consigne par défaut (`16–26 °C`) + bouton **Lancer Clim**.
- **Programmation de charge (Jeedom)** :
  - **Plage 1 & Plage 2** : indépendantes de l'application MyRenault, Jeedom lance automatiquement la charge à l'heure de début (si le véhicule est branché) et l'arrête à l'heure de fin.
  - **Arrêt auto au SoC (%)** (`0` = désactivé) : utile pour les modèles sans plafond SoC natif (comme la Zoé), Jeedom stoppe automatiquement la charge dès que le pourcentage configuré (ex. `80 %`) est atteint.
- **Suivi Assurance petit rouleur** :
  - Activation, **Date anniversaire contrat** *(période annuelle en cours calculée automatiquement)*, **Km de départ** (avec bouton **Km actuel** pour charger l'odomètre en un clic), **Forfait annuel (km)** et **Seuil d'alerte (+ %)**.
  - Calculé 100 % localement à chaque mise à jour de l'odomètre (**0 appel API**).

### Onglet « Commandes »
Liste complète des commandes *info* et *action* créées dynamiquement selon les données remontées par le véhicule.

### Onglet « Mode live »
Fournit les URLs HTTP (`liveStart` / `liveStop`) à appeler depuis un scénario ou un raccourci smartphone pour accélérer temporairement les remontées pendant un trajet ou une recharge.

---

## 4. Widget Dashboard & Mobile

- **Layout responsive** : la largeur des tuiles et le pied de widget s'adaptent dynamiquement à la taille donnée à la fenêtre dans le Dashboard Jeedom.
- **Barre de badges** :
  - État **Verrouillée / Ouverte** *(si supporté par le véhicule)*, **Branchée / En charge**.
  - Badge **Immédiat / Différé** : en mode **Différé**, le **prochain créneau horaire** s'affiche à côté du badge et **l'intégralité du planning hebdomadaire** (`Jour : HH:MM - HH:MM`) apparaît au survol de la souris.
  - Badge **Assurance** (`Assur. ±X% (±Y km)`) collé au bord droit (écart à date par rapport au rythme théorique du forfait annuel, vert si conforme, bordeaux en alerte), avec détail complet au survol.
- **Visuel & Batterie** : bascule automatique d'image débranchée/branchée, barre de charge HV animée pendant la recharge, puissance et heure estimée de fin.
- **Actions rapides** : rafraîchir, sélecteur de température (`16–26 °C`) juste au-dessus du bouton **Clim**, arrêt clim, démarrer/arrêter la charge, mode **Immédiat** / **Différé**.
- **Pied de widget** : lien **Position** (OpenStreetMap) et date de dernière mise à jour en heure locale (`JJ/MM/AAAA HH:MM`).

---

## 5. Référence des commandes Jeedom

### Batterie & Charge
| LogicalId | Nom Jeedom | Type / Unité | Description |
| :--- | :--- | :---: | :--- |
| `batteryChargeHV` | batterie HV | `numeric` (%) | Niveau de charge de la batterie haute tension (SoC). |
| `batteryRemainKwh` | énergie batterie restante | `numeric` (kWh) | Énergie disponible restante *(si remontée par le modèle)*. |
| `batteryCapacityKwh` | capacité batterie | `numeric` (kWh) | Capacité batterie *(si remontée par le modèle)*. |
| `batteryTemp` | température batterie | `numeric` (°C) | Température batterie *(si remontée, ex. Zoé Ph1)*. |
| `charging` | en charge | `binary` | `1` si une recharge est en cours. |
| `pluged` | branchée | `binary` | `1` si un câble de charge est branché. |
| `realTimePowerKw` | puissance charge | `numeric` (kW) | Puissance instantanée de charge (normalisée en kW). |
| `lastAcChargePowerKw` | puissance dernière charge AC | `numeric` (kW) | Dernière puissance AC (≤ 22,5 kW) mémorisée. |
| `estimatedCurrentChargeDuration` | durée charge restante | `numeric` (min) | Temps restant estimé jusqu'à fin de charge. |
| `chargeMode` | mode de charge | `string` | Mode actif (`always_charging` / `schedule_mode` / `scheduled`). |
| `chargeSchedules` | plannings véhicule | `string` | Plannings actifs formatés (`Jour : HH:MM - HH:MM`, 1 créneau par ligne). |
| `chargeLimitMin` / `chargeLimitMax` | limite charge min / max | `numeric` (%) | Limites SoC natives *(modèles compatibles : Mégane/R5/Scénic E-Tech)*. |

### Conduite, Climatisation, Position & Suivi Assurance
| LogicalId | Nom Jeedom | Type / Unité | Description |
| :--- | :--- | :---: | :--- |
| `odometer` | odomètre | `numeric` (km) | Kilométrage total du véhicule. |
| `rangeEV` | autonomie électrique | `numeric` (km) | Autonomie électrique estimée. |
| `rangeFuel` | autonomie carburant | `numeric` (km) | Autonomie carburant *(hybrides rechargeables uniquement)*. |
| `climateActive` | climatisation active | `binary` | `1` si le pré-conditionnement est actif. |
| `climateSetpoint` | consigne température clim | `numeric` (°C) | Dernière température cible enregistrée (`16–26 °C`). |
| `externalTemperature` / `internalTemperature` | temp. extérieure / intérieure | `numeric` (°C) | Températures *(si remontées par le modèle)*. |
| `locked` | verrouillée | `binary` | État de verrouillage *(si supporté par le modèle)*. |
| `lat` / `long` | latitude / longitude | `numeric` | Dernière position GPS valide (filtrage de `0, 0`). |
| `lastCommunication` | dernière mise à jour véhicule | `string` | Horodatage de la dernière remontée véhicule. |
| `liveModeEnabled` | mode live actif | `binary` | État du mode live. |
| `insUsedKm` / `insExpectedKm` | Assurance km parcourus / théorique | `numeric` (km) | Km réalisés sur l'année en cours vs rythme théorique. |
| `insDeltaKm` / `insDeltaPct` | Assurance écart km / % | `numeric` | Écart par rapport au rythme annuel du forfait. |
| `insProjectedKm` / `insRemainingKm` / `insRemainingDays` | Assurance projection / restants | `numeric` | Projection de fin d'année, km et jours restants avant date anniversaire. |
| `insAlert` / `insAlertMessage` | Assurance alerte / message | `binary` / `string` | `1` si dépassement du seuil ou du forfait + message prêt pour scénario. |

### Actions disponibles
| LogicalId | Nom Jeedom | Type | Description |
| :--- | :--- | :---: | :--- |
| `refresh` | rafraîchir | `other` | Force une synchronisation immédiate auprès de Kamereon. |
| `startCharging` | démarrer la charge | `other` | Passe en charge immédiate (si besoin) et lance la recharge. |
| `stopCharging` | arrêter la charge | `other` | Stoppe la charge selon la stratégie configurée (`auto`, `native_only`, `schedule_only`). |
| `setChargeModeAlways` | mode charge immédiate | `other` | Active le mode `always_charging`. |
| `setChargeModeSchedule` | mode charge différée | `other` | Active le mode `schedule_mode`. |
| `setChargeLimitMax` | définir limite charge max | `slider` (%) | Modifie la limite SoC max native *(modèles compatibles)*. |
| `startClimate` | démarrer la climatisation | `other` | Lance la climatisation à la température configurée. |
| `startClimateTemp` | démarrer clim avec température | `slider` (°C) | Mémorise la température (`16–26 °C`) et lance la climatisation. |
| `stopClimate` | arrêter la climatisation | `other` | Coupe la climatisation à distance. |
| `liveStart` / `liveStop` | activer / désactiver mode live | `other` | Active ou coupe l'actualisation rapide. |

---

## 6. Particularités connues de l'API Renault

- **SoH batterie** : l'API cloud Renault (Kamereon) ne remonte pas le SoH (*State of Health*).
- **Zoé Phase 2 (ZE50)** : Renault ne remonte ni la température batterie, ni la température extérieure, ni le verrouillage, ni les limites SoC natives. Les tuiles correspondantes sont automatiquement masquées, et le **seuil d'arrêt SoC Jeedom** + la stratégie **`auto`** compensent l'absence d'arrêt direct et de limite native.
- **Horaires de planning EasyLink** : la Zoé envoie les créneaux avec un suffixe `Z` alors qu'ils sont déjà en heure locale véhicule ; le plugin les affiche directement à l'heure locale exacte.

---

## À propos du développement

Le code de ce plugin est généré par IA sous la supervision de l'auteur.

## Soutenir le développement

Ce plugin est gratuit et open-source. Si vous l'appréciez et souhaitez soutenir sa maintenance et ses évolutions :

[![ko-fi](https://ko-fi.com/img/githubbutton_sm.svg)](https://ko-fi.com/riquet78)
