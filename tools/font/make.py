# SPDX-License-Identifier: AGPL-3.0-or-later
"""Derive a heavier, narrower, softer display face from URW Nimbus Sans Bold.

Steps per glyph: squeeze horizontally, grow the outline (round join),
shrink it back a little (rounds inner corners too), tighten spacing.
Nothing is taken from any other font.
"""
import sys, json
import pathops, os
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from wobble import wobble
from fontTools.ttLib import TTFont
from fontTools.pens.transformPen import TransformPen
from fontTools.pens.t2CharStringPen import T2CharStringPen
from fontTools.pens.boundsPen import BoundsPen
from fontTools.pens.recordingPen import RecordingPen
from fontTools.subset import Subsetter, Options

SRC, OUT = sys.argv[1], sys.argv[2]
P = json.loads(sys.argv[3]) if len(sys.argv) > 3 else {}
SX = P.get("sx", 0.83)        # horizontal squeeze
SY = P.get("sy", 0.93)         # overall vertical scale
GROW = P.get("grow", 16)      # final outward growth (font units, em 1000)
ROUND = P.get("round", 16)    # extra radius for inner corners
TRACK = P.get("track", -50)   # added to every advance width
NAME = P.get("name", "GeilePlakate Sans")
PSNAME = NAME.replace(" ", "") + "-Regular"

f = TTFont(SRC)
cff = f["CFF "].cff
top = cff.topDictIndex[0]
cs = top.CharStrings
gs = f.getGlyphSet()
hmtx = f["hmtx"]


def stroke(path, width):
    s = pathops.Path(path)  # copy
    s.stroke(width, pathops.LineCap.ROUND_CAP, pathops.LineJoin.ROUND_JOIN, 4)
    s.convertConicsToQuads(0.25)
    return s


MINGAP = P.get("mingap", 50)  # smallest gap kept between separate parts (i-dot, accents)
MOVED = []
FAILED = []
EFIX = []
DBG = []


APERTURE = P.get("aperture", 5)  # keep narrow openings (e, s, a) open; radius of their rounded ends


def dilate(p, d):
    return pathops.op(p, stroke(p, 2 * d), pathops.PathOp.UNION, fix_winding=True)


def _aperture(p, out, m):
    # background that plain growth (without corner rounding) leaves open, opened by
    # APERTURE: slits like the eye of e stay open, corner wedges still get rounded
    x0, y0, x1, y1 = p.bounds
    rect = pathops.Path(); pen = rect.getPen()
    pen.moveTo((x0 - m, y0 - m)); pen.lineTo((x0 - m, y1 + m)); pen.lineTo((x1 + m, y1 + m)); pen.lineTo((x1 + m, y0 - m)); pen.closePath()
    core = pathops.op(rect, dilate(p, GROW + APERTURE), pathops.PathOp.DIFFERENCE, fix_winding=True)
    if not len(core):
        return out
    keep = dilate(core, APERTURE)
    keep.simplify(fix_winding=True)
    return pathops.op(out, keep, pathops.PathOp.DIFFERENCE, fix_winding=True)


YR = P.get("yratio", 1.0)  # vertical growth relative to horizontal (<1 keeps slits like e open)


def morph(p):
    if YR != 1.0:
        q = morph_iso(p.transform(1, 0, 0, 1 / YR, 0, 0))
        return q.transform(1, 0, 0, YR, 0, 0)
    return morph_iso(p)


def morph_iso(p):
    D = GROW + ROUND
    grown = dilate(p, D)
    if not ROUND:
        return grown
    out = pathops.op(grown, stroke(grown, 2 * ROUND), pathops.PathOp.DIFFERENCE, fix_winding=True)
    if APERTURE:
        global CUR
        base_area = abs(out.area)
        for margin in (200, 317, 450):
            try:
                cand = _aperture(p, out, margin)
            except pathops.PathOpsError:
                continue
            # boolean ops sometimes go wrong: accept only a small loss of area
            loss = (base_area - abs(cand.area)) / base_area if base_area else 0
            if -0.001 <= loss < 0.03:
                return cand
            DBG.append((margin, round(loss, 4), round(base_area)))
        FAILED.append(1)
    return out


def parts(p):
    """Split a path into parts: each outer contour with the holes inside it."""
    cs = []
    for c in p.contours:
        q = pathops.Path(); c.draw(q.getPen()); cs.append(q)
    outers = [q for q in cs if q.clockwise == cs[0].clockwise] if cs else []
    # outer = contour not inside any other contour's bounds
    def inside(a, b):
        ax0, ay0, ax1, ay1 = a.bounds; bx0, by0, bx1, by1 = b.bounds
        return a is not b and ax0 >= bx0 and ay0 >= by0 and ax1 <= bx1 and ay1 <= by1
    outers = [q for q in cs if not any(inside(q, o) for o in cs)]
    groups = []
    for o in outers:
        g = pathops.Path(); o.draw(g.getPen())
        for h in cs:
            if h not in outers and inside(h, o):
                h.draw(g.getPen())
        groups.append(g)
    return groups


def touches(a, b):
    try:
        return _touches(a, b)
    except pathops.PathOpsError:
        # fall back to the bounding boxes
        ax0, ay0, ax1, ay1 = a.bounds; bx0, by0, bx1, by1 = b.bounds
        return not (bx0 > ax1 + MINGAP or bx1 < ax0 - MINGAP or by0 > ay1 + MINGAP or by1 < ay0 - MINGAP)


def _touches(a, b):
    a2 = pathops.op(a, stroke(a, 2 * MINGAP), pathops.PathOp.UNION, fix_winding=True)
    r = pathops.op(a2, b, pathops.PathOp.INTERSECTION, fix_winding=True)
    return len(r) > 0


def soften(p):
    groups = parts(p)
    if len(groups) == 1:
        return morph(p), 0
    done = []
    moved = 0
    for g in sorted(groups, key=lambda q: q.bounds[1]):
        m = morph(g)
        x0, y0, x1, y1 = m.bounds
        shift = 0
        for o in done:
            ox0, oy0, ox1, oy1 = o.bounds
            # only lift a part that sits on top of another (i-dot, accent, colon)
            if g.bounds[1] >= o.bounds[1] + 0.5 * (ox1 and (oy1 - oy0)) and min(x1, ox1) > max(x0, ox0):
                m0, s0 = m, shift
                while touches(o, m) and shift < s0 + 48:
                    m = m.transform(1, 0, 0, 1, 0, 6); shift += 6
                if touches(o, m):  # not a dot/accent case (e.g. per-mille): leave as it was
                    m, shift = m0, s0
        moved = max(moved, shift)
        done.append(m)
    out = done[0]
    for m in done[1:]:
        out = pathops.op(out, m, pathops.PathOp.UNION, fix_winding=True)
    return out, moved


ECUT = P.get("ecut", 60)  # lower the end of the e terminal so its mouth stays open (font units)


def open_e(name, p):
    """Nimbus e: terminal ends in a flat cut at y=152, 74 units under the bar.
    Thickening nearly closes that slit, so the e reads as cut off. Angle the cut
    down towards the end (finds every e, also in accented e, ae, oe)."""
    if not ECUT:
        return p
    rec = RecordingPen(); gs[name].draw(rec)
    prev = None; hits = []
    for op, args in rec.value:
        if op == "lineTo" and prev and abs(prev[1] - 152) < 1 and abs(args[0][1] - 152) < 1 and abs((prev[0] - args[0][0]) - 138) < 1:
            hits.append(prev[0])
        if args:
            prev = args[-1]
    for ax in hits:
        w = pathops.Path(); pen = w.getPen()
        pen.moveTo((ax - 138, 152.5)); pen.lineTo((ax + 40, 152.5)); pen.lineTo((ax + 40, 152 - ECUT - 20)); pen.closePath()
        # the cut runs from the inner end of the terminal down to ECUT below its outer end
        w = pathops.Path(); pen = w.getPen()
        pen.moveTo((ax - 138, 152.5)); pen.lineTo((ax + 40, 152.5)); pen.lineTo((ax + 40, 152.5 - ECUT * 178 / 138)); pen.closePath()
        p = pathops.op(p, w, pathops.PathOp.DIFFERENCE, fix_winding=True)
    if hits:
        EFIX.append(name)
    return p


xmin_all = ymin_all = 10**9
xmax_all = ymax_all = -10**9
for name in f.getGlyphOrder():
    adv, lsb = hmtx[name]
    p = pathops.Path()
    gs[name].draw(pathops.PathPen(p, gs))
    p.simplify(fix_winding=True)
    p = open_e(name, p)
    p = p.transform(SX, 0, 0, SY, 0, 0)
    p.simplify(fix_winding=True)
    if len(p):
        p, moved = soften(p)
        p = wobble(p, P.get("rough", 8), P.get("wave", 90))
        if moved:
            MOVED.append((name, moved))
    newadv = max(0, round(adv * SX + TRACK)) if adv else 0
    if name in ("space", "uni00A0", "nbspace", "nonbreakingspace"):
        newadv = P.get("space", 260)  # word space stays open
    pen = T2CharStringPen(newadv, None, roundTolerance=0.5)
    p.draw(pen)
    c = pen.getCharString(private=cs[name].private, globalSubrs=cs[name].globalSubrs)
    cs[name] = c
    bp = BoundsPen(None)
    p.draw(bp)
    if bp.bounds:
        x0, y0, x1, y1 = bp.bounds
        hmtx[name] = (newadv, round(x0))
        xmin_all, ymin_all = min(xmin_all, x0), min(ymin_all, y0)
        xmax_all, ymax_all = max(xmax_all, x1), max(ymax_all, y1)
    else:
        hmtx[name] = (newadv, 0)

# drop hints that no longer fit the outlines
for pd in [top.Private]:
    for k in ("BlueValues", "OtherBlues", "FamilyBlues", "FamilyOtherBlues", "StemSnapH", "StemSnapV", "StdHW", "StdVW"):
        if hasattr(pd, k):
            delattr(pd, k)
            pd.rawDict.pop(k, None)
top.FontBBox = [round(xmin_all), round(ymin_all), round(xmax_all), round(ymax_all)]

# kerning: scale horizontal values with the squeeze
def scale_vr(vr):
    if vr is not None and getattr(vr, "XAdvance", None):
        vr.XAdvance = round(vr.XAdvance * SX)

for lk in f["GPOS"].table.LookupList.Lookup:
    for st in lk.SubTable:
        st = getattr(st, "ExtSubTable", st)
        if getattr(st, "Format", None) == 1 and hasattr(st, "PairSet"):
            for ps in st.PairSet:
                for r in ps.PairValueRecord:
                    scale_vr(r.Value1); scale_vr(r.Value2)
        elif hasattr(st, "Class1Record"):
            for c1 in st.Class1Record:
                for c2 in c1.Class2Record:
                    scale_vr(c2.Value1); scale_vr(c2.Value2)

# names: new family name, licence and notices kept
name = f["name"]
cr = ("Copyright 2014 by (URW)++ Design & Development (Nimbus Sans). "
      "Modified 2026 by the geileplakate.berlin project: outlines squeezed, "
      "thickened and rounded, spacing tightened.")
lic = ("This font is a modified version of URW Nimbus Sans Bold (URW base35 fonts). "
       "Distributed under the GNU Affero General Public License version 3, with the "
       "following exemption: As a special exception, permission is granted to include "
       "these font programs in a Postscript or PDF file that consists of a document that "
       "contains text to be displayed or printed using this font, regardless of the "
       "conditions or license applying to the document itself.")
for rec in list(name.names):
    if rec.nameID in (1, 2, 3, 4, 6, 16, 17, 21, 22):
        name.removeNames(nameID=rec.nameID)
for nid, val in {0: cr, 1: NAME, 2: "Regular", 3: f"1.004;GPB;{PSNAME}", 4: NAME, 5: "Version 1.004",
                 6: PSNAME, 13: lic, 14: "https://www.gnu.org/licenses/agpl-3.0.html"}.items():
    name.setName(val, nid, 3, 1, 0x409)
    name.setName(val, nid, 1, 0, 0)
top.FullName = NAME; top.FamilyName = NAME; top.Weight = "Regular"
top.Notice = cr
cff.fontNames = [PSNAME]
os2 = f["OS/2"]
os2.usWeightClass = 400
os2.fsSelection = (os2.fsSelection & ~0b100001) | 0b1000000  # REGULAR, not bold
f["head"].macStyle = 0
os2.achVendID = "NONE"
os2.fsType = 0  # may be embedded and installed, as the licence allows
widths = [hmtx[g][0] for g in f.getGlyphOrder() if hmtx[g][0]]
os2.xAvgCharWidth = round(sum(widths) / len(widths))
f["hhea"].advanceWidthMax = max(widths)

# keep only kerning (same as the prototype's Nimbus: no liga, so "No" stays "No")
opts = Options()
opts.layout_features = ["kern"]
opts.name_IDs = ["*"]; opts.name_languages = ["*"]; opts.notdef_outline = True
opts.glyph_names = True; opts.legacy_kern = True
sub = Subsetter(opts)
sub.populate(unicodes=f.getBestCmap().keys())
sub.subset(f)
f.save(OUT + ".otf")
print("ok", OUT, "aperture skipped:", len(FAILED), "e opened:", EFIX)
