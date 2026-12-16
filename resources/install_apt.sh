#!/bin/bash
set -e

PROGRESS_FILE="/tmp/jeedom_renaultev_dependancy"
if [ ! -z "$1" ]; then
  PROGRESS_FILE="$1"
fi

BASE_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
VENV_DIR="${BASE_DIR}/venv"

echo 0 > "${PROGRESS_FILE}"
echo "************************************************************"
echo "    Installation des dépendances Renault EV (venv Python)   "
echo "************************************************************"

echo 10 > "${PROGRESS_FILE}"
sudo apt-get update -y
sudo apt-get install -y python3 python3-venv python3-pip python3-dev

echo 40 > "${PROGRESS_FILE}"
if [ ! -d "${VENV_DIR}" ]; then
  python3 -m venv "${VENV_DIR}"
fi

echo 60 > "${PROGRESS_FILE}"
"${VENV_DIR}/bin/python3" -m pip install --upgrade pip wheel

echo 80 > "${PROGRESS_FILE}"
"${VENV_DIR}/bin/python3" -m pip install --upgrade -r "${BASE_DIR}/requirements.txt"

echo 100 > "${PROGRESS_FILE}"
echo "************************************************************"
echo "    Installation terminée avec succès                       "
echo "************************************************************"
rm -f "${PROGRESS_FILE}"
