#!/bin/bash
# Випуск нової версії теми: tools/release.sh 1.0.1 "Що нового"
# Генерує шаблони (tools/gen.py), збирає releases/novatech-<версія>.ocmod.zip з src/upload і оновлює latest.json
set -e
cd "$(dirname "$0")/.."
VER="$1"; NOTES="$2"
[ -z "$VER" ] && { echo "Вкажіть версію: tools/release.sh 1.0.1 \"Що нового\""; exit 1; }
ZIP="releases/novatech-$VER.ocmod.zip"
[ -e "$ZIP" ] && { echo "Версія $VER вже випущена — візьміть новий номер"; exit 1; }
[ -n "$OC_DEFAULT_TEMPLATES" ] && python3 tools/gen.py "$OC_DEFAULT_TEMPLATES"
echo "$VER" > src/upload/catalog/view/theme/novatech/VERSION
find src/upload -name '*.php' -exec php -l {} \; | grep -v "No syntax errors" && { echo "Помилка PHP"; exit 1; } || true
(cd src && zip -qrX "../$ZIP" upload)
SHA=$(sha256sum "$ZIP" | cut -d' ' -f1)
python3 - "$VER" "$NOTES" "$ZIP" "$SHA" > latest.json <<'PY'
import json, sys, datetime
v, notes, z, sha = sys.argv[1:5]
print(json.dumps({"version": v, "date": datetime.date.today().isoformat(), "notes": notes, "zip": z, "sha256": sha}, ensure_ascii=False, indent=2))
PY
echo "Готово: $ZIP ($SHA). Далі: git add -A && git commit -m \"Release $VER\" && git push"
