"""Regenerar con python scripts/iconos.py y fonttools[woff] al añadir iconos.

El build normal de Vite utiliza el subconjunto ya generado. Se conservan las
ligaduras y los ejes variables de Material Symbols Rounded (Apache 2.0).
"""

import re
from pathlib import Path

from fontTools import subset
from fontTools.ttLib import TTFont

root = Path(__file__).resolve().parents[1]
source = root / "node_modules/material-symbols/material-symbols-rounded.woff2"
output = root / "resources/fonts/material-symbols-rounded.woff2"

aliases = dict(re.findall(
    r"'(\w+)' => '(\w+)'", (root / "app/Support/Iconos.php").read_text("utf-8")
))
# Nombres dinámicos de asistencia y notificaciones.
names = {"devices", "login", "info", *aliases.values()}
for view in [root / "config/navegacion.php", *(root / "resources/views").rglob("*.blade.php")]:
    for icon in re.findall(r"""(?:<x-ui\.icon\s+name="|icono="|'icono' => ')(\w+)""", view.read_text("utf-8")):
        names.add(aliases.get(icon, icon))

font = TTFont(source, recalcTimestamp=False)
chars = {glyph: chr(code) for code, glyph in font.getBestCmap().items() if code < 128}
found = set()
for lookup in font["GSUB"].table.LookupList.Lookup:
    for table in lookup.SubTable:
        ligatures = getattr(getattr(table, "ExtSubTable", table), "ligatures", {})
        for start, rules in ligatures.items():
            keep = []
            for rule in rules:
                name = "".join(chars.get(glyph, "?") for glyph in [start, *rule.Component])
                if name in names:
                    keep.append(rule)
                    found.add(name)
            ligatures[start] = keep

if names - found:
    raise ValueError(f"Iconos sin ligadura: {sorted(names - found)}")

subsetter = subset.Subsetter()
subsetter.populate(text="".join(sorted(names)))
subsetter.subset(font)
output.parent.mkdir(exist_ok=True)
font.save(output)
print(f"{len(names)} iconos, {output.stat().st_size} bytes")
