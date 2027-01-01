# SPDX-License-Identifier: AGPL-3.0-or-later
"""Slightly irregular, ink-bled edges: push the outline in/out by smooth noise."""
import math, pathops
from fontTools.pens.recordingPen import RecordingPen

def _h(i, j, seed):
    n = (i * 374761393 + j * 668265263 + seed * 2147483647) & 0xFFFFFFFF
    n = ((n ^ (n >> 13)) * 1274126177) & 0xFFFFFFFF
    return ((n ^ (n >> 16)) & 0xFFFF) / 32767.5 - 1.0

def noise(x, y, seed=1):
    xi, yi = math.floor(x), math.floor(y); xf, yf = x - xi, y - yi
    u, v = xf * xf * (3 - 2 * xf), yf * yf * (3 - 2 * yf)
    a = _h(xi, yi, seed) + u * (_h(xi + 1, yi, seed) - _h(xi, yi, seed))
    b = _h(xi, yi + 1, seed) + u * (_h(xi + 1, yi + 1, seed) - _h(xi, yi + 1, seed))
    return a + v * (b - a)

def _pt(seg, t):
    if len(seg) == 2:
        (x0, y0), (x1, y1) = seg; return (x0 + (x1 - x0) * t, y0 + (y1 - y0) * t)
    if len(seg) == 3:
        (x0, y0), (x1, y1), (x2, y2) = seg; m = 1 - t
        return (m*m*x0 + 2*m*t*x1 + t*t*x2, m*m*y0 + 2*m*t*y1 + t*t*y2)
    (x0, y0), (x1, y1), (x2, y2), (x3, y3) = seg; m = 1 - t
    return (m**3*x0 + 3*m*m*t*x1 + 3*m*t*t*x2 + t**3*x3, m**3*y0 + 3*m*m*t*y1 + 3*m*t*t*y2 + t**3*y3)

def contours(path):
    rec = RecordingPen(); path.draw(rec)
    out, cur, start = [], [], None
    for op, args in rec.value:
        if op == "moveTo":
            start = args[0]; cur = [start]
        elif op in ("lineTo", "qCurveTo", "curveTo"):
            seg = [cur[-1]] + list(args) if op != "qCurveTo" or len(args) == 2 else None
            if seg is None:  # implied on-curve quads
                pts = [cur[-1]] + list(args)
                for k in range(1, len(pts) - 1):
                    p0 = pts[k - 1] if k == 1 else ((pts[k-1][0]+pts[k][0])/2, (pts[k-1][1]+pts[k][1])/2)
                    p2 = pts[k + 1] if k == len(pts) - 2 else ((pts[k][0]+pts[k+1][0])/2, (pts[k][1]+pts[k+1][1])/2)
                    cur += _flat([p0, pts[k], p2])
                continue
            cur += _flat(seg)
        elif op in ("closePath", "endPath"):
            if cur and start and cur[-1] != start: cur += _flat([cur[-1], start])
            if len(cur) > 3: out.append(cur[:-1])
            cur = []
    return out

def _flat(seg, step=4.0):
    L = sum(math.dist(seg[i], seg[i+1]) for i in range(len(seg) - 1))
    n = max(1, int(L / step))
    return [_pt(seg, k / n) for k in range(1, n + 1)]

def resample(pts, step):
    L = [0.0]
    for i in range(len(pts)):
        L.append(L[-1] + math.dist(pts[i], pts[(i + 1) % len(pts)]))
    total = L[-1]; n = max(8, int(total / step)); out = []; j = 0
    for k in range(n):
        s = total * k / n
        while L[j + 1] < s: j += 1
        a, b = pts[j], pts[(j + 1) % len(pts)]; seg = L[j + 1] - L[j] or 1
        t = (s - L[j]) / seg
        out.append((a[0] + (b[0]-a[0]) * t, a[1] + (b[1]-a[1]) * t))
    return out

def wobble(path, amp, wave=90.0, step=14.0, seed=7):
    """amp: max push in font units; wave: feature size of the irregularity."""
    if amp <= 0 or not len(path):
        return path
    res = pathops.Path(); pen = res.getPen()
    for c in contours(path):
        pts = resample(c, step / 2)
        n = len(pts); moved = []
        for i in range(n):
            (xa, ya), (xb, yb) = pts[i - 1], pts[(i + 1) % n]
            tx, ty = xb - xa, yb - ya; l = math.hypot(tx, ty) or 1
            nx, ny = ty / l, -tx / l
            x, y = pts[i]
            d = amp * (0.75 * noise(x / wave, y / wave, seed) + 0.25 * noise(x / (wave / 3), y / (wave / 3), seed + 5))
            moved.append((x + nx * d, y + ny * d))
        ctrl = moved[::2]
        # smooth closed quadratic spline through midpoints (TrueType style, all off-curve)
        pen.qCurveTo(*ctrl, None)
        pen.closePath()
    res.simplify(fix_winding=True)
    return res
