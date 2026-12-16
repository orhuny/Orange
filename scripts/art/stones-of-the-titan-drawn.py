"""The Titan in motion, frame by frame (docs/art/stones-of-the-titan-frame-prompts.md).

    python -I scripts/art/stones-of-the-titan-drawn.py [--scale 0.8] [--crf 35] [--parts] [--keep] [clip ...]

Reads each pose's picture, storage/app/art/stones-of-the-titan/video-in/titan-{pose}.png (his
still on green, scripts/art/stones-of-the-titan-video-frames.py), the drawings made from it,
frames/titan-{pose}-{n}.png, and his still itself (round1/char-titan-{pose}.png). Writes
public/images/stones-of-the-titan/clips/titan-{clip}.webm (VP9 with transparency) and clips.json
there, which the theme hands to the cosmos kit (slot-kit-cosmos.js, "His clips"). With no names it
does every clip whose drawings are in. --parts also writes video-out/titan-{pose}-parts.png: what
was lifted off and where the smoke and the cloth move. --keep keeps drawn/titan-{clip}.mkv, the
frames before the page's look is drawn in (FFV1, lossless).

His still is the bottom layer, so his glow and the haze of his mane stay as in the game. Over it,
like Tutti Frutti's girls (tutti-frutti-drawn.py, whose line-up, cut and key this uses):
- drawings that change his light or his face dissolve in and out by a timing sheet (SHEETS): the
  cracks swell hotter as he breathes in (1) and sink to embers as he breathes out (2), with a
  flicker; his eyes flare (3); the sceptre's star pulses (4); he glares (5) and snarls (6); his
  mane drifts (11);
- what floats moves on its own: drawing 7 takes the stones off his palm and drawing 8 the
  shards off his halo, so the still minus those is each object, lifted off. The stones circle
  his palm on the ring of light they trail, each one on the ring's ellipse, nearer and larger at
  the front, tumbling; the ring brightens behind each stone and dims where it set out from, and
  where a stone hid the ring it is filled in from around the gap. The shards drift on the halo's
  ring, bob and turn, over what drawing 8 shows behind them (in the still's own haze);
- smoke and cloth: drawings 9 and 10 paint his mane and his cloak red, which shows where they
  are. The mane flows like smoke (waves running outward from his face), the cloak billows
  (waves running down to the hem), and stars in them twinkle. Both stay pinned where they meet
  the rest of him, and the parts near his face and shoulders move least;
- he breathes: his chest and shoulders rise while his legs stay planted.
Every motion repeats every P seconds and every clip lasts a whole number of them, so each clip
starts and ends on his still and any clip can follow any other without a jolt.

The page shows his still through a CSS filter: more contrast, light and colour, then a gold rim
light, a dark halo and a shadow (stones-of-the-titan/style.blade.php). A filter on a playing video
would be redrawn with every frame, too much for a kiosk, so the clip carries that look itself
(GRADE, SHADOWS). Pillow, and ffmpeg (on the PATH, or FFMPEG=path/to/ffmpeg).
"""

import importlib.util
import json
import math
import random
import subprocess
import sys
from pathlib import Path

from PIL import Image, ImageChops, ImageDraw, ImageFilter, ImageMath, ImageStat

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE))
from artlib import dusted, resized  # noqa: E402


def _load(name, file):
    spec = importlib.util.spec_from_file_location(name, HERE / file)
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return module


drawn = _load('drawn', 'tutti-frutti-drawn.py')  # the line-up, the cut, the timing helpers
video = drawn.video  # the key and the encoder's helpers
pictures = _load('titan_pictures', 'stones-of-the-titan-video-frames.py')

REPO = HERE.parents[1]
ART = REPO / 'storage' / 'app' / 'art' / 'stones-of-the-titan'
PICTURES = ART / 'video-in'
DRAWINGS = ART / 'frames'
DRAWN = ART / 'drawn'
CHECKS = ART / 'video-out'
PUBLIC = REPO / 'public' / 'images' / 'stones-of-the-titan'
CLIPS_OUT = PUBLIC / 'clips'

W, H = pictures.SIZE
FPS = drawn.FPS
F = 1 / FPS
P = 3.0  # s: every motion repeats in this, and every clip lasts a whole number of them
OMEGA = 2 * math.pi / P
CRF = 35
DRIFT = drawn.DRIFT

# The still's look on the page (stones-of-the-titan/style.blade.php, .throne .host-body .pose):
# contrast, brightness and saturation, then drop-shadows (dx, dy, blur radius in CSS px, colour).
GRADE = (1.28, 1.18, 1.22)
SHADOWS = [(0, 0, 1.5, (255, 246, 215, 1.0)), (0, 0, 3, (255, 205, 110, .95)), (0, 0, 22, (4, 2, 10, .9)), (0, 16, 20, (0, 0, 0, .6))]
CSS_PX = 1.0  # clip px per CSS px: the clip is shown at about its own size on a 1080p screen
PAD = 52  # clip px of room around him for the shadows

LIFTS = {7: 'stones', 8: 'shards'}  # drawings that take a floating thing off him
STENCILS = {9: 'mane', 10: 'cloak'}  # drawings that paint a part of him red, to show where it is


def fire(breath=P):
    """The cracks' light with his breath: hotter (drawing 1) as he breathes in, embers (2) as he
    breathes out, with a flicker. Every term is still at each whole P."""
    rng = random.Random(7)
    flicker = [(m, rng.uniform(0, 2 * math.pi)) for m in (4, 7, 11)]

    def heat(t):
        v = math.sin(2 * math.pi * t / breath)
        return v + 0.16 * sum(math.sin(2 * math.pi * m * t / P + p) - math.sin(p) for m, p in flicker) / len(flicker)

    return [(1, lambda t: 0.9 * min(1.0, max(0.0, heat(t)))), (2, lambda t: 0.85 * min(1.0, max(0.0, -heat(t))))]


def pulse(n, every, peak):
    """Drawing `n` swelling to `peak` and back every `every` s (a whole fraction of P)."""
    return (n, lambda t: peak * ((1 - math.cos(2 * math.pi * t / every)) / 2) ** 1.5)


def swell(n, secs, peak):
    """Drawing `n` swelling to `peak` halfway through the clip and back."""
    return (n, lambda t: peak * (1 - math.cos(2 * math.pi * t / secs)) / 2)


# Timing sheets, by clip: `tracks` are laid over his picture in order, each (drawing, keys) as in
# tutti-frutti-drawn.py (keys: (seconds, opacity), eased) or (drawing, opacity at t).
# `breath`: how far his chest and shoulders rise (a share of his height); a breath takes P.
SHEETS = {
    'idle': {
        'secs': 6.0,
        'breath': 0.006,
        'tracks': [
            *fire(),
            swell(11, 6.0, 0.8),  # his mane drifts in its current, and back
            pulse(4, P / 2, 0.85),  # the sceptre's star beats
            (3, [(0.7, 0), (1.2, 1), (1.9, 1), (2.6, 0)]),  # his eyes flare
            *drawn.steps((2.9, 5), (3.7, 6), (4.8, 5), (5.25, None), blend=4),  # a glare, a snarl, and it fades
        ],
    },
}


def level(keys, t):
    return keys(t) if callable(keys) else drawn.level(keys, t)


# ---- Masks and small maths ----------------------------------------------------------------------

def solid(mask, above):
    return mask.point(lambda v: 255 if v > above else 0)


def grown(mask, px):
    """`mask` (0/255) grown by about `px` (a blur, then anything it reached)."""
    return mask.filter(ImageFilter.GaussianBlur(px / 2.2)).point(lambda v: 255 if v > 6 else 0) if px > 0 else mask


def stencil(im):
    """Where a stencil drawing is flat red."""
    r, g, b = im.split()
    return ImageChops.subtract(r, ImageChops.lighter(g, b)).point(lambda v: 255 if v > 110 else 0).filter(ImageFilter.MedianFilter(5))


def pieces(mask, smallest):
    """The separate pieces of a 0/255 mask (at least `smallest` px each), largest first."""
    box = mask.getbbox()
    if not box:
        return []
    m = mask.crop(box).point(lambda v: 1 if v else 0)
    px, n = m.load(), 1
    for y in range(m.height):
        for x in range(m.width):
            if px[x, y] == 1:
                n += 1
                ImageDraw.floodfill(m, (x, y), n)
    hist = m.histogram()
    out = []
    for i in range(2, n + 1):
        if hist[i] >= smallest:
            piece = Image.new('L', mask.size)
            piece.paste(m.point(lambda v, i=i: 255 if v == i else 0), box[:2])
            out.append((hist[i], piece))
    return [p for _, p in sorted(out, key=lambda c: -c[0])]


def filled(layer, holes):
    """`layer` (RGBa) with `holes` (L: 255 where it is unknown) filled smoothly from around them: at
    each of a few sizes, the blur of what is known divided by how much of the blur was known, the
    finest wherever enough of it was."""
    known = ImageChops.invert(solid(holes, 8))
    bands = [ImageChops.multiply(c, known) for c in layer.split()]  # what is known, as light (premultiplied)
    fill = None
    for r in (32, 16, 8, 4):
        k = known.filter(ImageFilter.GaussianBlur(r))
        kf = k.convert('F')
        est = Image.merge('RGBa', [ImageMath.lambda_eval(lambda a: a['c'] * 255.0 / a['max'](a['k'], 1.0),
                                                         c=b.filter(ImageFilter.GaussianBlur(r)).convert('F'), k=kf).convert('L')
                                   for b in bands])
        fill = est if fill is None else Image.composite(est, fill, k.point(lambda v: min(255, v * 4)))
    return Image.composite(fill, layer, holes)


def despilled(im):
    """`im` (RGBa) with no green left over the colours beside it: what was keyed off green keeps none."""
    r, g, b, a = im.convert('RGBA').split()
    out = Image.merge('RGBA', (r, ImageChops.darker(g, ImageChops.lighter(r, b)), b, a))
    return out.convert('RGBa')


def centre(mask):
    """The centre of a mask's weight."""
    box = mask.getbbox()
    m = mask.crop(box)
    total = sx = sy = 0
    for y in range(0, m.height, 2):
        for x in range(0, m.width, 2):
            v = m.getpixel((x, y))
            total, sx, sy = total + v, sx + v * x, sy + v * y
    return box[0] + sx / total, box[1] + sy / total


def solve(a, b):
    """a x = b, by Gaussian elimination (a small square system)."""
    n = len(b)
    m = [row[:] + [b[i]] for i, row in enumerate(a)]
    for c in range(n):
        p = max(range(c, n), key=lambda r: abs(m[r][c]))
        m[c], m[p] = m[p], m[c]
        for r in range(n):
            if r != c:
                f = m[r][c] / m[c][c]
                m[r] = [x - f * y for x, y in zip(m[r], m[c])]
    return [m[i][n] / m[i][i] for i in range(n)]


class Ellipse:
    """An ellipse fitted to points: (p - c)^T Q (p - c) = 1. turn(phi) turns a point about it by
    `phi` (radians), along the ellipse through that point, as a ring seen at a slant turns."""

    def __init__(self, points):
        mx, my = sum(x for x, _ in points) / len(points), sum(y for _, y in points) / len(points)
        rows = [((x - mx) ** 2, (x - mx) * (y - my), (y - my) ** 2, x - mx, y - my) for x, y in points]
        A, B, C, D, E = solve([[sum(r[i] * r[j] for r in rows) for j in range(5)] for i in range(5)], [sum(r[i] for r in rows) for i in range(5)])
        det = 4 * A * C - B * B
        if det <= 0:
            raise ValueError('the points do not lie on an ellipse')
        x0, y0 = (B * E - 2 * C * D) / det, (B * D - 2 * A * E) / det
        k = 1 - (A * x0 * x0 + B * x0 * y0 + C * y0 * y0 + D * x0 + E * y0)
        self.c = (mx + x0, my + y0)
        q = [[A / k, B / 2 / k], [B / 2 / k, C / k]]
        s = math.sqrt(q[0][0] * q[1][1] - q[0][1] ** 2)
        t = math.sqrt(q[0][0] + q[1][1] + 2 * s)
        self.root = [[(q[0][0] + s) / t, q[0][1] / t], [q[1][0] / t, (q[1][1] + s) / t]]  # Q^(1/2)
        d = self.root[0][0] * self.root[1][1] - self.root[0][1] * self.root[1][0]
        self.unroot = [[self.root[1][1] / d, -self.root[0][1] / d], [-self.root[1][0] / d, self.root[0][0] / d]]
        # its half-height: how far the front of it lies below the centre
        self.half_h = math.sqrt(q[0][0] / (q[0][0] * q[1][1] - q[0][1] ** 2))

    def matrix(self, phi):
        c, s = math.cos(phi), math.sin(phi)
        r, u = self.root, self.unroot
        rr = [[c * r[0][0] - s * r[1][0], c * r[0][1] - s * r[1][1]], [s * r[0][0] + c * r[1][0], s * r[0][1] + c * r[1][1]]]
        return [[u[0][0] * rr[0][0] + u[0][1] * rr[1][0], u[0][0] * rr[0][1] + u[0][1] * rr[1][1]],
                [u[1][0] * rr[0][0] + u[1][1] * rr[1][0], u[1][0] * rr[0][1] + u[1][1] * rr[1][1]]]

    def turn(self, p, phi):
        m, (cx, cy) = self.matrix(phi), self.c
        dx, dy = p[0] - cx, p[1] - cy
        return cx + m[0][0] * dx + m[0][1] * dy, cy + m[1][0] * dx + m[1][1] * dy

    def angle(self, p):
        """Where `p` lies around the ellipse (radians, in its circle's frame)."""
        dx, dy = p[0] - self.c[0], p[1] - self.c[1]
        return math.atan2(self.root[1][0] * dx + self.root[1][1] * dy, self.root[0][0] * dx + self.root[0][1] * dy)


def wobble(rng, amp):
    """amp * (sin(OMEGA t + p) - sin(p)) for a random phase p: still at each whole P."""
    p = rng.uniform(0, 2 * math.pi)
    return lambda t: amp * (math.sin(OMEGA * t + p) - math.sin(p))


# ---- What floats: the stones and the shards ------------------------------------------------------

class Sprite:
    """A floating thing lifted off the still: its pixels, where it was, and how it moves."""

    def __init__(self, layer, mask, at):
        box = mask.getbbox()
        pad = 6
        self.box = (max(0, box[0] - pad), max(0, box[1] - pad), min(W, box[2] + pad), min(H, box[3] + pad))
        self.im = Image.composite(layer, Image.new('RGBa', layer.size), mask).crop(self.box).convert('RGBA')
        self.at = at  # its centre on the still

    def drawn_on(self, frame, to, scale=1.0, spin=0.0):
        """Laid over `frame` (RGBA), its centre moved to `to`, scaled and turned (degrees)."""
        ox, oy = self.at[0] - self.box[0], self.at[1] - self.box[1]
        if (to, scale, spin) == (self.at, 1.0, 0.0):
            frame.alpha_composite(self.im, self.box[:2])
            return
        c, s = math.cos(math.radians(spin)) / scale, math.sin(math.radians(spin)) / scale
        m = 2 * max(self.im.size)
        x0, y0 = math.floor(to[0]) - m // 2, math.floor(to[1]) - m // 2
        tx, ty = to[0] - x0, to[1] - y0  # its new centre in the tile
        tile = self.im.transform((m, m), Image.AFFINE, (c, s, ox - c * tx - s * ty, -s, c, oy + s * tx - c * ty), resample=Image.BICUBIC)
        if x0 < 0 or y0 < 0:  # alpha_composite takes no place left of or above the frame
            tile = tile.crop((max(0, -x0), max(0, -y0), m, m))
            x0, y0 = max(0, x0), max(0, y0)
        frame.alpha_composite(tile, (x0, y0))


class Stones:
    """The stones above his palm, lifted off with drawing 7: they circle on the ring of light they trail."""

    SEED, SMALLEST = 13, 400  # px: an opening this wide leaves the stones and drops their trails

    def __init__(self, her, hard):
        lifted = Image.composite(her, Image.new('RGBa', her.size), grown(hard, 2).filter(ImageFilter.GaussianBlur(1)))
        alpha = lifted.getchannel(3)
        dense = solid(alpha, 140)
        seeds = pieces(dense.filter(ImageFilter.MinFilter(self.SEED)).filter(ImageFilter.MaxFilter(self.SEED)), self.SMALLEST)
        self.stones = []
        union = Image.new('L', her.size)
        for seed in seeds:
            mask = ImageChops.darker(grown(seed, 7), solid(alpha, 40))
            mask = grown(mask, 2).filter(ImageFilter.GaussianBlur(1.2))
            union = ImageChops.lighter(union, mask)
            self.stones.append(Sprite(lifted, mask, centre(seed)))
        ring = Image.composite(Image.new('RGBa', her.size), lifted, union)
        # Only the ring's light: what is left of a stone's dark edge would be carried into the gaps.
        light = solid(ring.convert('RGBA').convert('RGB').convert('L'), 120).filter(ImageFilter.GaussianBlur(1))
        ring = Image.composite(ring, Image.new('RGBa', her.size), light)
        self.ellipse = Ellipse(self._points(ring))
        self.ring = self._filled(ring, union)
        self.box = self._reach(lifted)
        # The ring's angle at each pixel (0-255 for a full turn), for its light running behind the stones.
        e = self.ellipse
        self.angles = Image.new('L', (self.box[2] - self.box[0], self.box[3] - self.box[1]))
        self.angles.putdata([round((e.angle((x, y)) % (2 * math.pi)) / (2 * math.pi) * 256) % 256
                             for y in range(self.box[1], self.box[3]) for x in range(self.box[0], self.box[2])])
        rng = random.Random(77)
        self.spins = [wobble(rng, 24) for _ in self.stones]
        self.starts = [e.angle(s.at) for s in self.stones]
        self.glow0 = self._glow(0.0)

    @staticmethod
    def _points(ring):
        a = ring.getchannel(3)
        box = a.getbbox()
        crop = a.crop(box)
        return [(box[0] + x, box[1] + y) for y in range(0, crop.height, 2) for x in range(0, crop.width, 2) if crop.getpixel((x, y)) > 120]

    def _filled(self, ring, holes):
        """The ring with what the stones hid filled in smoothly from around it (filled() over its box):
        the haze closes over the gap and a stretch of the ring's light runs softly across it."""
        box = self._reach(ring)
        out = ring.copy()
        out.paste(filled(ring.crop(box), holes.crop(box)), box[:2])
        return out

    def _reach(self, lifted):
        """The box the stones and the ring can reach as they circle."""
        box = lifted.getchannel(3).getbbox()
        pad = 40
        return (max(0, box[0] - pad), max(0, box[1] - pad), min(W, box[2] + pad), min(H, box[3] + pad))

    def _glow(self, t):
        """How the ring's light runs behind each stone at `t`: a bright stretch just behind it."""
        total = None
        for start in self.starts:
            at = start + OMEGA * t
            lut = []
            for v in range(256):
                d = (v / 256 * 2 * math.pi - at + 0.45) % (2 * math.pi)  # 0.45 rad behind the stone
                d = min(d, 2 * math.pi - d)
                lut.append(round(255 * max(0.0, math.cos(min(d, math.pi / 2))) ** 6))
            g = self.angles.point(lut)
            total = g if total is None else ImageChops.add(total, g)
        return total

    def drawn_on(self, frame, t):
        """The ring and the stones over `frame` (RGBA) at `t`."""
        b = self.box
        ring = self.ring.crop(b)
        if t:
            glow = ImageChops.subtract(self._glow(t), self.glow0)  # brighter behind the stones now
            dim = ImageChops.subtract(self.glow0, self._glow(t))  # dimmer where they were
            keep = ImageChops.invert(dim.point(lambda v: round(v * 0.75)))
            more = glow.point(lambda v: round(v * 0.9))
            bands = [ImageChops.add(ImageChops.multiply(c, keep), ImageChops.multiply(ImageChops.multiply(c, keep), more)) for c in ring.split()]
            ring = Image.merge('RGBa', bands)
        region = frame.crop(b)
        region.alpha_composite(ring.convert('RGBA'))
        frame.paste(region, b[:2])
        e = self.ellipse
        order = []
        for stone, start, spin in zip(self.stones, self.starts, self.spins):
            to = e.turn(stone.at, OMEGA * t)
            depth = (to[1] - stone.at[1]) / max(e.half_h, 1)  # lower on the ring is nearer
            order.append((to[1], stone, to, 1 + 0.12 * depth, spin(t)))
        for _, stone, to, scale, spin in sorted(order, key=lambda o: o[0]):  # the far ones first
            stone.drawn_on(frame, to, scale, spin)


class Shards:
    """The shards on his halo, lifted off with drawing 8: they drift along the ring, bob and turn.
    Each is where drawing 8 differs from the picture by far (STRONG): the ring beside a shard,
    which the drawing redraws only a little, stays on the ring."""

    STRONG = 40

    def __init__(self, her, hard, changed):
        lifted = Image.composite(her, Image.new('RGBa', her.size), grown(hard, 2).filter(ImageFilter.GaussianBlur(1)))
        core = solid(changed, self.STRONG).filter(ImageFilter.MedianFilter(3))
        self.shards = []
        self.union = Image.new('L', her.size)  # where they were: drawing 8 shows what lies behind them there
        for piece in pieces(core.filter(ImageFilter.MinFilter(3)).filter(ImageFilter.MaxFilter(3)), 150):
            mask = ImageChops.darker(grown(piece, 5), solid(lifted.getchannel(3), 0)).filter(ImageFilter.GaussianBlur(1.5))
            self.union = ImageChops.lighter(self.union, mask)
            self.shards.append(Sprite(lifted, mask, centre(piece)))
        self.ellipse = Ellipse([s.at for s in self.shards]) if len(self.shards) >= 5 else None
        rng = random.Random(88)
        self.moves = [(wobble(rng, 0.05), wobble(rng, 5.0), wobble(rng, 9.0)) for _ in self.shards]

    def behind(self, still, drawing):
        """What lies behind the shards (RGBa): the halo's haze filled in from around them (keyed off
        green, the drawing's haze comes out patchy), then the drawing's ring and mane over it."""
        box = self.union.getbbox()
        box = (max(0, box[0] - 80), max(0, box[1] - 80), min(W, box[2] + 80), min(H, box[3] + 80))
        haze = filled(still.crop(box), self.union.crop(box)).convert('RGBA')
        haze.alpha_composite(despilled(drawing).crop(box).convert('RGBA'))
        out = Image.new('RGBa', still.size)
        out.paste(haze.convert('RGBa'), box[:2])
        return out

    def drawn_on(self, frame, t):
        for shard, (along, bob, spin) in zip(self.shards, self.moves):
            x, y = self.ellipse.turn(shard.at, along(t)) if self.ellipse else shard.at
            shard.drawn_on(frame, (x, y + bob(t)), 1.0, spin(t))


# ---- Smoke and cloth ----------------------------------------------------------------------------

class Flow:
    """A part of the frame that flows: each vertex of a fine mesh over it moves by its weight (0-1,
    from a quarter-size L image) times a field (x, y, t) -> (dx, dy) px; no weight, no motion."""

    def __init__(self, weight, cell, field):
        self.field = field
        big = weight.resize((W, H), Image.BILINEAR)
        box = big.point(lambda v: 255 if v > 3 else 0).getbbox()
        x0, y0 = max(0, box[0] - cell), max(0, box[1] - cell)
        x1, y1 = min(W, box[2] + cell), min(H, box[3] + cell)
        xs = list(range(x0, x1, cell)) + [x1]
        ys = list(range(y0, y1, cell)) + [y1]
        self.box = (x0, y0, x1, y1)
        self.w = {(x, y): big.getpixel((min(x, W - 1), min(y, H - 1))) / 255 for y in ys for x in xs}
        self.cells = [(a, b, c, d) for b, d in zip(ys, ys[1:]) for a, c in zip(xs, xs[1:])
                      if any(self.w[p] > 0.004 for p in ((a, b), (a, d), (c, b), (c, d)))]
        self.mask = Image.new('L', (x1 - x0, y1 - y0))
        draw = ImageDraw.Draw(self.mask)
        for a, b, c, d in self.cells:
            draw.rectangle((a - x0, b - y0, c - x0 - 1, d - y0 - 1), fill=255)

    def apply(self, frame, t):
        x0, y0 = self.box[:2]
        src = {}
        for (x, y), w in self.w.items():
            if w > 0.004:
                dx, dy = self.field(x, y, t)
                src[x, y] = (x - x0 - w * dx, y - y0 - w * dy)  # the content at p moves by w * (dx, dy)
            else:
                src[x, y] = (x - x0, y - y0)
        crop = frame.crop(self.box)
        mesh = [((a - x0, b - y0, c - x0, d - y0), (*src[a, b], *src[a, d], *src[c, d], *src[c, b])) for a, b, c, d in self.cells]
        frame.paste(crop.transform(crop.size, Image.MESH, mesh, resample=Image.BICUBIC), self.box[:2], self.mask)


def smoke(head):
    """The mane's field: waves running outward from his face, swaying the strands across and along."""
    hx, hy = head
    k1, k2 = 2 * math.pi / 170, 2 * math.pi / 115

    def field(x, y, t):
        r = math.hypot(x - hx, y - hy)
        th = math.atan2(y - hy, x - hx)
        p1, p2 = k1 * r + 3 * th, k2 * r + 2 * th + 1.3
        across = 6.5 * (math.sin(p1 - OMEGA * t) - math.sin(p1))
        along = 3.5 * (math.sin(p2 - 2 * OMEGA * t) - math.sin(p2))
        c, s = math.cos(th), math.sin(th)
        return along * c - across * s, along * s + across * c

    return field


def cloth(top, hem):
    """The cloak's field: waves running down to the hem, swinging it most at the bottom."""
    k, kx = 2 * math.pi / 430, 2 * math.pi / 650

    def field(x, y, t):
        v = min(1.0, max(0.0, (y - top) / (hem - top)))
        ramp = v * v * (3 - 2 * v)
        p1, p2 = k * y + kx * x, 1.9 * k * y - 1.4 * kx * x + 2.1
        dx = 8.5 * (math.sin(p1 - OMEGA * t) - math.sin(p1)) + 3.0 * (math.sin(p2 - 2 * OMEGA * t) - math.sin(p2))
        dy = 2.5 * (math.cos(p1 - OMEGA * t) - math.cos(p1))
        return ramp * dx, ramp * dy

    return field


def flow_weight(part, figure, keep_still, face=None, reach=(0, 1)):
    """Where a part (mane or cloak) may move, at a quarter size: the part and a margin around it
    (its edge moves too), none on or right next to the rest of him (`figure` minus the part, minus
    `keep_still`), least near `face` (a point) or high up (`reach`: the rows from which it moves)."""
    q = lambda m: m.reduce(4)  # noqa: E731
    part, figure, keep_still = q(part), q(figure), q(keep_still)
    rest = ImageChops.subtract(ImageChops.subtract(figure, part), keep_still)
    near = grown(part, 7).filter(ImageFilter.GaussianBlur(2.5))
    pinned = grown(solid(rest, 100), 6).filter(ImageFilter.GaussianBlur(1.5))
    w = ImageChops.multiply(near, ImageChops.invert(pinned))
    ramp = Image.new('L', w.size)
    hx, hy = (face[0] / 4, face[1] / 4) if face else (0, 0)
    top, hem = reach[0] / 4, reach[1] / 4
    data = []
    for y in range(w.height):
        for x in range(w.width):
            if face:
                v = min(1.0, max(0.0, (math.hypot(x - hx, y - hy) - 18) / 40))
            else:
                v = min(1.0, max(0.0, (y - top) / max(hem - top, 1)))
            data.append(round(255 * (0.15 + 0.85 * v * v * (3 - 2 * v))))
    ramp.putdata(data)
    return ImageChops.multiply(w, ramp)


# ---- Stars twinkling in the mane and the cloak ----------------------------------------------------

class Twinkles:
    """The brightest small stars in the mane and the cloak: each flares once every P, at its own moment."""

    def __init__(self, her, parts, rng):
        rgb = her.convert('RGBA')
        lum = rgb.convert('L')
        peak = ImageChops.subtract(lum, lum.filter(ImageFilter.GaussianBlur(3)))
        self.stars = []
        for part, count, colour in parts:
            inside = ImageChops.darker(part.filter(ImageFilter.MinFilter(9)), solid(rgb.getchannel(3), 200))
            cand = ImageChops.darker(ImageChops.darker(solid(peak, 40), solid(lum, 140)), inside)
            box = cand.getbbox()
            if not box:
                continue
            c, p, l_ = (im.crop(box).tobytes() for im in (cand, peak, lum))
            w = box[2] - box[0]
            found = sorted(((p[i] + l_[i] / 4, box[0] + i % w, box[1] + i // w) for i in range(len(c)) if c[i]), reverse=True)
            kept = []
            for _, x, y in found:
                if all((x - a) ** 2 + (y - b) ** 2 > 22 ** 2 for a, b in kept):
                    kept.append((x, y))
                if len(kept) == count:
                    break
            for x, y in kept:
                size = rng.choice((6, 7, 8, 10))
                self.stars.append(((x, y), self.glint(size, colour), rng.uniform(0.35, P - 0.35), rng.uniform(0.22, 0.4), rng.uniform(0.55, 1.0)))

    @staticmethod
    def glint(r, colour):
        """A four-pointed glint of radius `r`, premultiplied."""
        s = 4
        n = (2 * r + 1) * s
        a = Image.new('L', (n, n))
        d = ImageDraw.Draw(a)
        c = n / 2
        d.polygon([(c, 0), (c + s * 0.9, c), (c, n), (c - s * 0.9, c)], fill=200)
        d.polygon([(0, c), (c, c - s * 0.9), (n, c), (c, c + s * 0.9)], fill=200)
        d.ellipse((c - r * s * 0.35, c - r * s * 0.35, c + r * s * 0.35, c + r * s * 0.35), fill=255)
        a = a.filter(ImageFilter.GaussianBlur(s * 0.8)).resize((2 * r + 1, 2 * r + 1), Image.LANCZOS)
        return Image.merge('RGBa', [a.point(lambda v, k=k: round(v * k / 255)) for k in colour] + [a])

    def add_to(self, frame, t):
        """The stars flaring at `t`, added onto `frame` (RGBa) as light."""
        u = t % P
        for (x, y), glint, at, half, peak in self.stars:
            d = abs(u - at)
            if d >= half:
                continue
            k = peak * math.cos(d / half * math.pi / 2) ** 2
            r = glint.width // 2
            box = (x - r, y - r, x + r + 1, y + r + 1)
            lit = Image.merge('RGBa', [b.point(lambda v: round(v * k)) for b in glint.split()])
            frame.paste(ImageChops.add(frame.crop(box), lit), box[:2])


# ---- The page's look ------------------------------------------------------------------------------

def _grade_lut():
    c, b, _ = GRADE
    return [round(255 * min(1.0, max(0.0, min(1.0, max(0.0, (v / 255 - 0.5) * c + 0.5)) * b))) for v in range(256)] * 3


def _saturate():
    s = GRADE[2]
    return (0.213 + 0.787 * s, 0.715 - 0.715 * s, 0.072 - 0.072 * s, 0,
            0.213 - 0.213 * s, 0.715 + 0.285 * s, 0.072 - 0.072 * s, 0,
            0.213 - 0.213 * s, 0.715 - 0.715 * s, 0.072 + 0.928 * s, 0)


LUT, SATURATE = _grade_lut(), _saturate()


def baked(im):
    """`im` (RGBA, clip px) as the page shows the still: its CSS filter drawn in."""
    out = im.convert('RGB').point(LUT).convert('RGB', SATURATE)
    out.putalpha(im.getchannel(3))
    for dx, dy, r, (cr, cg, cb, ca) in SHADOWS:
        a = out.getchannel(3)
        if r:
            a = a.filter(ImageFilter.GaussianBlur(r / 2 * CSS_PX))
        if dx or dy:
            moved = Image.new('L', a.size)
            moved.paste(a, (round(dx * CSS_PX), round(dy * CSS_PX)))
            a = moved
        shadow = Image.new('RGBA', out.size, (cr, cg, cb, 0))
        shadow.putalpha(a.point(lambda v, ca=ca: round(v * ca)))
        out = Image.alpha_composite(shadow, out)
    return out


# ---- A pose ---------------------------------------------------------------------------------------

class Pose:
    """A pose's picture, still and drawings, and everything lifted off or found in them."""

    def __init__(self, pose, needs, parts_sheet=False):
        self.pose = pose
        picture = Image.open(PICTURES / f'titan-{pose}.png').convert('RGB')
        still = dusted(Image.open(ART / 'round1' / f'char-titan-{pose}.png'))
        self.still = still
        self.c = W / still.width  # canvas px per still px
        self.top = H - pictures.BOTTOM - round(still.height * self.c)
        base = Image.new('RGBA', (W, H))
        base.paste(resized(still, (W, round(still.height * self.c))), (0, self.top))
        self.her = base.convert('RGBa')
        figure = solid(base.getchannel(3), 24)
        self.box = figure.filter(ImageFilter.MinFilter(5)).getbbox()
        bg = video.backdrop(picture, self.box[1])

        paths = {int(p.stem.rsplit('-', 1)[1]): p for p in DRAWINGS.glob(f'titan-{pose}-*.png') if p.stem.rsplit('-', 1)[1].isdigit()}
        missing = sorted(set(needs) - set(paths))
        if missing:
            raise FileNotFoundError(f'titan-{pose}: no drawing {", ".join(map(str, missing))}')
        self.cels, self.masks, self.changed, faults = {}, {}, {}, []
        area = (self.box[2] - self.box[0]) * (self.box[3] - self.box[1])
        for n in sorted(needs):
            im, (s, d) = drawn.aligned(Image.open(paths[n]).convert('RGB'), picture, self.box, bg)
            if n in STENCILS:
                self.masks[STENCILS[n]] = ImageChops.darker(stencil(im), figure)
                print(f'  {paths[n].name}: the {STENCILS[n]}, {ImageStat.Stat(self.masks[STENCILS[n]]).sum[0] / 255 / area:.1%} of his box')
                continue
            changed, near, hard, soft = drawn.cut(im, picture)
            rest = ImageChops.multiply(changed.crop(self.box), ImageChops.invert(near).crop(self.box).point(lambda v: 255 if v == 255 else 0))
            n_rest = ImageStat.Stat(ImageChops.invert(near).crop(self.box).point(lambda v: 1 if v == 255 else 0)).sum[0]
            drift = ImageStat.Stat(rest).sum[0] / max(n_rest, 1)
            share = ImageStat.Stat(hard.crop(self.box)).sum[0] / 255 / area
            fit = '' if (s, d) == (1.0, (0, 0)) else f', lined up (scale {s:.4f}, shift {d[0]:+.1f} {d[1]:+.1f} px)'
            print(f'  {paths[n].name}: {share:.1%} of his box changed, drift {drift:.2f}{fit}')
            if drift > DRIFT:
                faults.append(f'{paths[n].name}: the rest of him drifts {drift:.1f} levels from the picture: redraw it as an edit')
            self.cels[n] = [im, video.matte(im, bg, 'green').convert('RGBa'), hard, soft]
            if n in LIFTS:
                self.changed[n] = changed
        for f in faults:
            print(f'  ! {f}')

        # His still with the floating things taken off, for good: the stones' whole patch from
        # drawing 7 (the ring and the haze there are drawn back over it from the still, see Stones),
        # but only the shards themselves from drawing 8, so the halo's haze around them stays the
        # still's own (keyed off the green, a soft haze comes out patchy and lime).
        self.stones = Stones(self.her, self.cels[7][2]) if 7 in self.cels else None
        self.shards = Shards(self.her, self.cels[8][2], self.changed[8]) if 8 in self.cels else None
        rest = self.her
        lifted = Image.new('L', (W, H))
        for n in LIFTS:
            if n in self.cels:
                _, cel, hard, soft = self.cels[n]
                rest = Image.composite(cel, rest, soft) if n == 7 else Image.composite(self.shards.behind(rest, cel), rest, self.shards.union)
                lifted = ImageChops.lighter(lifted, grown(hard, drawn.GROW + drawn.FEATHER + 2))
        self.rest = rest
        # The other drawings keep off what floats: they would paint it back where it was.
        for n, cel in self.cels.items():
            if n not in LIFTS:
                cel[3] = ImageChops.darker(cel[3], ImageChops.invert(lifted))
                cel.append(cel[3].getbbox())

        meta = json.loads((PUBLIC / 'art.json').read_text())['host'][pose]
        sx0, sy0, sx1, sy1 = still.getchannel(3).getbbox()
        self.at = lambda name: (meta[name]['x'] * (sx1 - sx0) * self.c + sx0 * self.c, meta[name]['y'] * (sy1 - sy0) * self.c + sy0 * self.c + self.top)
        self.flows = []
        if 'mane' in self.masks:
            head = self.at('head')
            self.mane = flow_weight(self.masks['mane'], figure, lifted, face=head)
            self.flows.append(Flow(self.mane, 12, smoke(head)))
        if 'cloak' in self.masks:
            cbox = self.masks['cloak'].getbbox()
            self.cloak = flow_weight(self.masks['cloak'], figure, lifted, reach=(cbox[1] + 60, cbox[3]))
            self.flows.append(Flow(self.cloak, 14, cloth(cbox[1] + 60, cbox[3])))
        twinkling = [(self.masks[p], k, colour) for p, k, colour in (('mane', 22, (255, 240, 205)), ('cloak', 40, (215, 228, 255))) if p in self.masks]
        self.twinkles = Twinkles(self.her, twinkling, random.Random(5))
        if parts_sheet:
            self.parts_sheet()

    def frame(self, sheet, t, amp, breath):
        """His frame at `t` s on the canvas (RGBa)."""
        frame = self.rest.copy()
        for n, keys in sheet['tracks']:
            v = level(keys, t)
            if n in self.cels and v > 0.002:
                _, cel, _, soft, box = self.cels[n]
                if not box:
                    continue
                mask = soft.crop(box)
                frame.paste(Image.composite(cel.crop(box), frame.crop(box), mask if v >= 0.998 else mask.point(lambda p, v=v: round(p * v))), box[:2])
        self.twinkles.add_to(frame, t)
        for flow in self.flows:
            flow.apply(frame, t)
        frame = frame.convert('RGBA')
        if self.stones:
            self.stones.drawn_on(frame, t)
        if self.shards:
            self.shards.drawn_on(frame, t)
        lift = amp * (self.box[3] - self.box[1]) * (1 - math.cos(2 * math.pi * t / breath)) / 2
        if lift:
            soles = ((self.box[0] + self.box[2]) / 2, self.box[3])
            frame = drawn.warped(frame.convert('RGBa'), drawn.body(soles, self.box[3] - self.box[1], lift, 0), (0, 0, 0, 0)).convert('RGBA')
        return frame

    def parts_sheet(self):
        """video-out/titan-{pose}-parts.png: the stones (and the ring filled), the shards, where the smoke and the cloth move, and the stars."""
        tiles = []
        on = lambda im: Image.alpha_composite(Image.new('RGBA', im.size, (40, 40, 48, 255)), im)  # noqa: E731
        if self.stones:
            b = self.stones.box
            ring = on(self.stones.ring.crop(b).convert('RGBA'))
            stones = Image.new('RGBA', (W, H))
            for s in self.stones.stones:
                s.drawn_on(stones, s.at)
            tiles += [ring, on(stones.crop(b))]
        if self.shards:
            sh = Image.new('RGBA', (W, H))
            for s in self.shards.shards:
                s.drawn_on(sh, s.at)
            b = sh.getbbox()
            tiles.append(on(sh.crop(b)))
        look = on(self.her.convert('RGBA'))
        for name in ('mane', 'cloak'):
            if hasattr(self, name):
                w = getattr(self, name).resize((W, H))
                tint = Image.new('RGBA', (W, H), (255, 60, 40, 0))
                tint.putalpha(w.point(lambda v: round(v * 0.8)))
                look = Image.alpha_composite(look, tint)
        d = ImageDraw.Draw(look)
        for (x, y), *_ in self.twinkles.stars:
            d.ellipse((x - 6, y - 6, x + 6, y + 6), outline=(80, 255, 255, 255), width=2)
        tiles.append(look.crop(self.box))
        h = 520
        tiles = [t.resize((max(1, round(t.width * h / t.height)), h), Image.LANCZOS) for t in tiles]
        sheet = Image.new('RGB', (sum(t.width + 10 for t in tiles), h), (20, 20, 24))
        x = 0
        for t in tiles:
            sheet.paste(t.convert('RGB'), (x, 0))
            x += t.width + 10
        CHECKS.mkdir(parents=True, exist_ok=True)
        sheet.save(CHECKS / f'titan-{self.pose}-parts.png')


def render(pose, clip, sheet, scale, crf, keep):
    """One clip -> clips/titan-{clip}.webm; returns its clips.json entry."""
    name = f'titan-{clip}'
    secs = sheet['secs']
    if abs(secs / P - round(secs / P)) > 1e-6:
        raise ValueError(f'{name}: {secs} s is not a whole number of {P} s')
    breath, amp = P, sheet.get('breath', 0)
    served = Image.open(PUBLIC / 'host' / f'titan-{pose.pose}.webp')
    sx0, sy0, sx1, sy1 = pose.still.getchannel(3).getbbox()
    q = served.height / (sy1 - sy0)  # served px per still px
    k = q * scale / pose.c  # clip px per canvas px
    room = 70  # canvas px above and below him for what rises, floats and billows
    crop = (0, max(0, pose.box[1] - room), W, min(H, pose.box[3] + room // 3))
    cw, ch = round((crop[2] - crop[0]) * k), round((crop[3] - crop[1]) * k)
    ow, oh = (cw + 2 * PAD + 1) // 2 * 2, (ch + 2 * PAD + 1) // 2 * 2
    kx, ky = cw / (crop[2] - crop[0]), ch / (crop[3] - crop[1])

    CLIPS_OUT.mkdir(parents=True, exist_ok=True)
    tmp = CLIPS_OUT / f'{name}.tmp.webm'
    enc = subprocess.Popen([video.tool('ffmpeg'), '-v', 'error', '-y', '-f', 'rawvideo', '-pix_fmt', 'rgba', '-s', f'{ow}x{oh}', '-r', str(FPS),
                            '-i', '-', '-vf', 'scale=out_color_matrix=bt709:out_range=tv,format=yuva420p',
                            '-c:v', 'libvpx-vp9', '-b:v', '0', '-crf', str(crf), '-row-mt', '1', '-deadline', 'good', '-cpu-used', '2',
                            '-colorspace', 'bt709', '-color_primaries', 'bt709', '-color_trc', 'bt709', '-color_range', 'tv',
                            '-an', '-f', 'webm', str(tmp)], stdin=subprocess.PIPE)
    lossless = None
    if keep:
        DRAWN.mkdir(parents=True, exist_ok=True)
        lossless = subprocess.Popen([video.tool('ffmpeg'), '-v', 'error', '-y', '-f', 'rawvideo', '-pix_fmt', 'rgba', '-s', f'{W}x{H}', '-r', str(FPS),
                                     '-i', '-', '-c:v', 'ffv1', '-level', '3', '-pix_fmt', 'bgra', str(DRAWN / f'{name}.mkv')], stdin=subprocess.PIPE)
    count = round(secs * FPS)
    picks = {round(t * count) for t in (0, 0.125, 0.25, 0.375, 0.5)} | {count - 1}
    kept, reach, first, last = [], None, None, None
    for i in range(count):
        t = i * F
        frame = pose.frame(sheet, t, amp, breath)
        if lossless:
            lossless.stdin.write(frame.tobytes())
        box = frame.getchannel(3).point(lambda v: 255 if v > 8 else 0).getbbox()
        reach = box if reach is None else (min(reach[0], box[0]), min(reach[1], box[1]), max(reach[2], box[2]), max(reach[3], box[3]))
        out = Image.new('RGBA', (ow, oh))
        out.paste(resized(frame.crop(crop), (cw, ch)), (PAD, PAD))
        out = baked(out)
        enc.stdin.write(video.bled(out).tobytes())
        if i == 0:
            first = frame
        last = frame
        if i in picks:
            kept.append(out)
        if i % 24 == 0:
            print(f'  {name}: {t:.0f} s', end='\r', flush=True)
    enc.stdin.close()
    if lossless:
        lossless.stdin.close()
        lossless.wait()
    if enc.wait():
        sys.exit(f'{name}: ffmpeg failed to encode')
    if reach[1] <= crop[1] + 1 or reach[3] >= crop[3] - 1:
        print(f'  ! {name}: he reaches past the clip\'s box ({reach} beyond {crop}): give it more room')
    d_start = video.difference(first.crop(pose.box), pose.her.convert('RGBA').crop(pose.box))
    d_loop = video.difference(first.crop(pose.box), last.crop(pose.box))

    # The check sheet: the still as the page shows it, then frames of the clip, on a checkerboard.
    still = Image.new('RGBA', (ow, oh))
    still.paste(resized(pose.her.convert('RGBA').crop(crop), (cw, ch)), (PAD, PAD))
    tiles = [baked(still)] + kept
    h = 760
    tiles = [resized(t, (round(t.width * h / t.height), h)) for t in tiles]
    sheet_im = video.checker((sum(t.width for t in tiles) + 12 * len(tiles), h))
    x = 0
    for tile in tiles:
        sheet_im.alpha_composite(tile, (x, 0))
        x += tile.width + 12
    CHECKS.mkdir(parents=True, exist_ok=True)
    sheet_im.convert('RGB').save(CHECKS / f'{name}-check.png')

    size = tmp.stat().st_size
    tmp.replace(CLIPS_OUT / f'{name}.webm')
    print(f'{name}: {count} frames ({secs:g} s), {ow}x{oh}, {size / 1024:.0f} KB; first frame against the still {d_start:.2f}, '
          f'last against first {d_loop:.2f}')
    # Its box on the still (in fractions of the still's own box, which the page lays out).
    to_still = lambda x, y: (x / pose.c, (y - pose.top) / pose.c)  # noqa: E731
    (bx0, by0), (bx1, by1) = to_still(crop[0] - PAD / kx, crop[1] - PAD / ky), to_still(crop[0] + (ow - PAD) / kx, crop[1] + (oh - PAD) / ky)
    return {'src': f'clips/{name}.webm', 'x': round((bx0 - sx0) / (sx1 - sx0), 4), 'y': round((by0 - sy0) / (sy1 - sy0), 4),
            'w': round((bx1 - bx0) / (sx1 - sx0), 4), 'h': round((by1 - by0) / (sy1 - sy0), 4), 'secs': round(count / FPS, 3), 'loop': True}


def main():
    args = sys.argv[1:]
    value = lambda flag, default: type(default)(args[args.index(flag) + 1]) if flag in args else default  # noqa: E731
    scale, crf = value('--scale', 0.8), value('--crf', CRF)
    options = {args[i + 1] for i, a in enumerate(args) if a in ('--scale', '--crf') and i + 1 < len(args)}
    wanted = [a for a in args if not a.startswith('--') and a not in options] or list(SHEETS)
    index_path = CLIPS_OUT / 'clips.json'
    index = json.loads(index_path.read_text()) if index_path.exists() else {}
    by_pose = {}
    for clip in wanted:
        if clip not in SHEETS:
            sys.exit(f'{clip}: no timing sheet (one of {", ".join(SHEETS)})')
        by_pose.setdefault(clip.split('-')[0], []).append(clip)
    for pose_name, clips in by_pose.items():
        needs = {n for c in clips for n, _ in SHEETS[c]['tracks']} | set(LIFTS) | set(STENCILS)
        try:
            pose = Pose(pose_name, needs, '--parts' in args)
        except FileNotFoundError as e:
            print(e)
            continue
        for clip in clips:
            index[clip] = render(pose, clip, SHEETS[clip], scale, crf, '--keep' in args)
    index = {c: index[c] for c in sorted(index, key=lambda c: (c.split('-')[0], c != c.split('-')[0], c)) if (PUBLIC / index[c]['src']).exists()}
    CLIPS_OUT.mkdir(parents=True, exist_ok=True)
    index_path.write_text(json.dumps(index, indent=1) + '\n', newline='\n')
    print(f'{len(index)} clips in {index_path.relative_to(REPO)}')


if __name__ == '__main__':
    main()
