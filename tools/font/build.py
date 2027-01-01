# SPDX-License-Identifier: AGPL-3.0-or-later
"""Rebuild public/assets/vendor/geileplakate-sans.woff2 from Nimbus Sans Bold."""
import os
import subprocess
import sys
import tempfile

from fontTools.subset import Options, Subsetter, parse_unicodes
from fontTools.ttLib import TTFont

HERE = os.path.dirname(os.path.abspath(__file__))
OUT = os.path.join(HERE, "..", "..", "public", "assets", "vendor", "geileplakate-sans.woff2")
# Latin with accents, punctuation, euro and two arrows.
CHARACTERS = "0020-007E,00A0-017F,2013,2014,2018-201A,201C-201E,2022,2026,2039,203A,20AC,2190,2192"

with tempfile.TemporaryDirectory() as work:
    full = os.path.join(work, "GeilePlakateSans")
    subprocess.run([sys.executable, os.path.join(HERE, "make.py"), os.path.join(HERE, "NimbusSans-Bold.otf"), full], check=True)
    font = TTFont(full + ".otf")
    options = Options()
    options.layout_features = ["kern"]
    options.name_IDs = ["*"]
    options.name_languages = ["*"]
    options.notdef_outline = True
    subsetter = Subsetter(options)
    subsetter.populate(unicodes=parse_unicodes(CHARACTERS))
    subsetter.subset(font)
    font.flavor = "woff2"
    font.save(OUT)
print("written", os.path.normpath(OUT))
