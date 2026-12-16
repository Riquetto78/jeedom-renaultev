#!/bin/bash
set -e

BASE_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
VENV_DIR="${BASE_DIR}/venv"

echo "************************************************************"
echo "    Post-installation Renault EV : création du venv Python  "
echo "************************************************************"

if [ ! -d "${VENV_DIR}" ]; then
  python3 -m venv "${VENV_DIR}"
fi

"${VENV_DIR}/bin/python3" -m pip install --upgrade pip wheel
"${VENV_DIR}/bin/python3" -m pip install --upgrade -r "${BASE_DIR}/requirements.txt"
chown -R www-data:www-data "${VENV_DIR}"

echo "************************************************************"
echo "    Environnement Python Renault EV prêt                    "
echo "************************************************************"
