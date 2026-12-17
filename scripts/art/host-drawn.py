"""Poseidon and the Queen Bee in motion, frame by frame (docs/art/trident-of-poseidon-frame-prompts.md,
docs/art/sugar-orchard-frame-prompts.md).

    python -I scripts/art/host-drawn.py poseidon|queen [--scale 0.8] [--crf 35] [--parts] [--keep] [clip ...]

Reads the host's idle picture, storage/app/art/{game}/video-in/{host}-idle.png (the still on its
key colour, scripts/art/host-video-frames.py), the drawings made from it, frames/{host}-idle-{n}.png,
and the still itself (the transparent picture the game's still is cut from). Writes
public/images/{game}/clips/{host}-{clip}.webm (VP9 with transparency) and clips.json there, which
the theme hands to the page (public/js/orange/host-clips.js). With no clip names it does every
clip of the host. --parts also writes video-out/{host}-idle-parts.png: what was lifted off, where
the water, hair and cloth move, the glints and the points found. --keep keeps
drawn/{host}-{clip}.mkv, the frames before the page's look is drawn in (FFV1, lossless).

It works as the Titan's combiner does (stones-of-the-titan-drawn.py, whose helpers it uses): the
still is the bottom layer, drawings dissolve or cut in over it by a timing sheet (SHEETS), stencil
drawings show where a part is so it can flow (Flow), and drawings that take a thing away lift it
off so it can move on its own. For Poseidon:
- his markings breathe with him (1, 2), his eyes (3) and the trident's prongs (4) glow, a stern
  look (5) warms into a smile (6), the water (10) and his hair (11) shift;
- the water he rises from churns and its foam glints (7), his hair drifts as in a current (8),
  his cloak billows (9), and bubbles rise from the water;
- his gestures (idle-glance, -strike, -sphere, -laugh, -surge) cut in drawings 12-19, with a ring
  of water from the trident's strike and a sphere of water (lifted out of drawing 16) that gathers
  over his palm, turns and bursts into droplets that become bubbles;
- his win (the page's 'point') is idle's figure too: drawings 20-22 close his hand into a point at
  the reels and turn his head to them (point-enter), he holds it (point) and lets it go
  (point-leave); it makes his pointing still for the page as well (made_still()).
For the Queen:
- she opens her eyes from the still's wink (1), blinks (2, 3), smiles (4) and beckons (8);
- her antennae, lifted off with drawing 5, swing from their roots; her curls sway (6) and a sheen
  of light runs across her satin gown (7);
- her gestures (idle-glance, -giggle, -kiss, -airkiss, -tilt) cut in drawings 9-15, with a heart
  of honey-gold sparkles floating off her palm after her blown kiss. Each clip ends on her wink.
Every motion repeats every P seconds and every clip lasts a whole number of them (a way into or
out of a pose excepted), so any clip can follow any other without a jolt.

The page shows the still with a soft drop shadow (resources/views/games/slot.blade.php,
.host-body .pose), cut a set distance below the face and fading out at the bottom (the art build
scripts, HOSTS[..]['shown']): the clip is cut and faded the same way and carries the shadow
itself, since a filter on a playing video would be redrawn with each of its frames. Pillow, and
ffmpeg (on the PATH, or FFMPEG=path/to/ffmpeg).
"""

import importlib.util
import json
import math
import random
import subprocess
import sys
from pathlib import Path

from PIL import Image, ImageChops, ImageDraw, ImageFilter, ImageStat

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE))
from artlib import dusted, resized  # noqa: E402


def _load(name, file):
    spec = importlib.util.spec_from_file_location(name, HERE / file)
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return module


titan = _load('titan_drawn', 'stones-of-the-titan-drawn.py')  # the helpers: masks, flows, sprites, glints, lights
drawn = titan.drawn  # the line-up, the cut, the timing helpers
video = drawn.video  # the key and the encoder's helpers
pictures = _load('host_pictures', 'host-video-frames.py')

REPO = HERE.parents[1]
W, H = pictures.SIZE
FPS = drawn.FPS
F = 1 / FPS
P = titan.P  # s: every motion repeats in this, and every clip lasts a whole number of them
OMEGA = titan.OMEGA
CRF = 35
PAD = 28  # clip px of room around the figure for its shadow
SIDE = 40  # canvas px of room beside the figure, for what floats and flows
CSS_PX = 1.0  # clip px per CSS px: the clip is shown at about its own size on a 1080p screen
SHADOW = (0, 8, 14, (30, 10, 0, .45))  # the page's drop-shadow on the still: dx, dy, blur (CSS px), colour

level, ease, held, swell = titan.level, titan.ease, titan.held, titan.swell
solid, grown, centre, pieces = titan.solid, titan.grown, titan.centre, titan.pieces


# ---- Effects drawn over a frame (RGBA, before the breath), each fx(pose, frame, t) -> frame ----------

def ring(at, t0, colour, secs=0.7, reach=210, squash=0.5):
    """A ring of light running out from a point of the figure, as a wave from a blow."""
    def fx(pose, frame, t):
        u = (t - t0) / secs
        if not 0 < u < 1:
            return frame
        x, y = pose.points[at]
        rx = 20 + reach * (1 - (1 - u) ** 2.2)
        ry = rx * squash
        k = (1 - u) ** 1.4
        a = Image.new('L', frame.size)
        d = ImageDraw.Draw(a)
        w = round(6 + 9 * u)
        d.ellipse((x - rx, y - ry, x + rx, y + ry), outline=255, width=w)
        d.ellipse((x - rx * 0.62, y - ry * 0.62, x + rx * 0.62, y + ry * 0.62), outline=110, width=max(2, w // 2))
        a = a.filter(ImageFilter.GaussianBlur(3 + 4 * u)).point(lambda v: round(v * k))
        light = Image.new('RGBA', frame.size, (*colour, 0))
        light.putalpha(a)
        return Image.alpha_composite(frame, light)
    return fx


def haze(keys, colour, strength=0.55):
    """A soft glow around the whole figure, under it, at the opacity `keys` give (a drawing's own
    glow keys off the backdrop badly, so it is drawn here)."""
    def fx(pose, frame, t):
        v = level(keys, t)
        if v < 0.002:
            return frame
        if not hasattr(pose, 'halo'):
            pose.halo = pose.her.getchannel(3).filter(ImageFilter.GaussianBlur(16))
        glow = Image.new('RGBA', frame.size, colour)
        glow.putalpha(pose.halo.point(lambda p: round(p * strength * v)))
        return Image.alpha_composite(glow, frame)
    return fx


def heart(at, t0, secs, colour=(255, 214, 120)):
    """A little heart of sparkles floating up off a point of the figure from t0 over `secs`,
    growing, each sparkle twinkling, the whole fading in and out."""
    rng = random.Random(21)
    n = 18
    sparks = []
    for i in range(n):
        th = 2 * math.pi * i / n
        hx = 16 * math.sin(th) ** 3
        hy = -(13 * math.cos(th) - 5 * math.cos(2 * th) - 2 * math.cos(3 * th) - math.cos(4 * th))
        sparks.append((hx / 17, hy / 17, titan.Twinkles.glint(rng.choice((9, 10, 12, 13)), colour), rng.uniform(0, 2 * math.pi)))
    core = titan.Twinkles.glint(18, (255, 240, 200))

    def fx(pose, frame, t):
        u = (t - t0) / secs
        if not 0 < u < 1:
            return frame
        x0, y0 = pose.points[at]
        x, y = x0 - 30 * ease(u), y0 - 40 - 150 * ease(u)
        size = 48 + 40 * ease(u)
        fade = min(ease(u / 0.18), ease((1 - u) / 0.35))
        out = frame.convert('RGBa')
        for hx, hy, glint, phase in sparks:
            k = min(1.0, fade * (0.8 + 0.35 * math.sin(2 * math.pi * 3 * u * secs + phase)))
            r = glint.width // 2
            px, py = round(x + hx * size), round(y + hy * size)
            box = (px - r, py - r, px + r + 1, py + r + 1)
            lit = Image.merge('RGBa', [b.point(lambda v, k=k: round(v * k)) for b in glint.split()])
            out.paste(ImageChops.add(out.crop(box), lit), box[:2])
        k = fade
        r = core.width // 2
        box = (round(x) - r, round(y + size * 0.1) - r, round(x) + r + 1, round(y + size * 0.1) + r + 1)
        out.paste(ImageChops.add(out.crop(box), Image.merge('RGBa', [b.point(lambda v: round(v * k)) for b in core.split()])), box[:2])
        return out.convert('RGBA')
    return fx


# ---- What floats and flows ------------------------------------------------------------------------

def churn(top, bottom):
    """The sea's field: waves running sideways round the water he rises from, more the lower."""
    k, ky = 2 * math.pi / 380, 2 * math.pi / 520

    def field(x, y, t):
        v = min(1.0, max(0.0, (y - top) / max(bottom - top, 1)))
        ramp = 0.35 + 0.65 * v * v * (3 - 2 * v)
        p1, p2 = k * x + ky * y, 1.7 * k * x - 1.3 * ky * y + 1.9
        dx = 7.5 * (math.sin(p1 - OMEGA * t) - math.sin(p1)) + 3.0 * (math.sin(p2 - 2 * OMEGA * t) - math.sin(p2))
        dy = 3.0 * (math.cos(p1 - OMEGA * t) - math.cos(p1))
        return ramp * dx, ramp * dy

    return field


def curls(head):
    """Her hair's field: soft waves running down her curls, swaying them a little."""
    hx, hy = head
    k, kx = 2 * math.pi / 260, 2 * math.pi / 900

    def field(x, y, t):
        p1, p2 = k * (y - hy) + kx * (x - hx), 1.6 * k * (y - hy) - kx * (x - hx) + 1.2
        dx = 4.0 * (math.sin(p1 - OMEGA * t) - math.sin(p1)) + 1.5 * (math.sin(p2 - 2 * OMEGA * t) - math.sin(p2))
        dy = 1.6 * (math.cos(p1 - OMEGA * t) - math.cos(p1))
        return dx, dy

    return field


def bubble(r):
    """A bubble of radius `r`: a thin light rim, a faint inside and a glint at its top left (RGBA)."""
    s = 4
    n = (2 * r + 3) * s
    a = Image.new('L', (n, n))
    d = ImageDraw.Draw(a)
    c, R = n / 2, r * s
    d.ellipse((c - R, c - R, c + R, c + R), fill=40, outline=190, width=max(s, round(R * 0.22)))
    g = R * 0.3
    d.ellipse((c - R * 0.45 - g, c - R * 0.45 - g, c - R * 0.45 + g, c - R * 0.45 + g), fill=235)
    a = a.filter(ImageFilter.GaussianBlur(s * 0.4)).resize((2 * r + 3, 2 * r + 3), Image.LANCZOS)
    im = Image.new('RGBA', a.size, (215, 250, 255, 0))
    im.putalpha(a)
    return im


class Bubbles:
    """Bubbles rising from the water's top, each once every P at its own moment, wobbling as they
    go (the same in every clip, so one clip follows another with no jump)."""

    def __init__(self, water, top_band=70, count=16):
        box = water.getbbox()
        rows = water.crop((box[0], box[1], box[2], box[1] + top_band))
        cols = [x for x in range(rows.width) if rows.crop((x, 0, x + 1, rows.height)).getbbox()]
        rng = random.Random(31)
        self.bubbles = []
        for _ in range(count):
            x = box[0] + rng.choice(cols)
            y = box[1] + rng.uniform(10, top_band + 30)
            self.bubbles.append((x, y, bubble(rng.choice((3, 4, 4, 5, 6, 7))), rng.uniform(0, P), rng.uniform(1.0, 2.2),
                                 rng.uniform(70, 150), rng.uniform(2.0, 3.5), rng.uniform(0, 2 * math.pi)))

    def drawn_on(self, frame, t):
        for x, y, im, start, life, speed, wob, phase in self.bubbles:
            age = (t - start) % P
            if age >= life:
                continue
            k = min(1.0, age / 0.25, (life - age) / 0.35)
            px = x + 4 * math.sin(2 * math.pi * wob * age + phase)
            py = y - speed * age
            tile = im if k > 0.998 else Image.merge('RGBA', (*im.split()[:3], im.getchannel(3).point(lambda v, k=k: round(v * k))))
            frame.alpha_composite(tile, (round(px - im.width / 2), round(py - im.height / 2)))


class Sphere:
    """The sphere of sea water drawing 16 adds over his palm, lifted out of it: it gathers out of
    nothing, turns and bobs, and bursts into droplets that become bubbles and rise."""

    T_IN, T_FULL, T_BURST, T_END = 0.25, 0.85, 1.95, 2.85

    def __init__(self, cel, changed):
        core = solid(changed, 40).filter(ImageFilter.MedianFilter(3))
        part = pieces(core.filter(ImageFilter.MaxFilter(9)).filter(ImageFilter.MinFilter(9)), 300)[0]
        mask = ImageChops.darker(grown(part, 4), solid(cel.getchannel(3), 0)).filter(ImageFilter.GaussianBlur(1.2))
        self.sprite = titan.Sprite(cel, mask, centre(part))
        self.at = self.sprite.at
        box = part.getbbox()
        self.r = (box[2] - box[0] + box[3] - box[1]) / 4
        rng = random.Random(41)
        self.drops = [(rng.uniform(0, 2 * math.pi), rng.uniform(0.7, 1.25), bubble(rng.choice((3, 4, 5))), rng.uniform(40, 90)) for _ in range(14)]

    def drawn_on(self, frame, t):
        x, y = self.at
        if self.T_IN < t < self.T_BURST + 0.14:
            grow = ease((t - self.T_IN) / (self.T_FULL - self.T_IN))
            if t < self.T_BURST:
                scale, k = 0.15 + 0.85 * grow, grow
            else:  # it swells and is gone in a few frames
                u = (t - self.T_BURST) / 0.14
                scale, k = 1 + 0.4 * u, 1 - u
            bob = 5 * math.sin(2 * math.pi * 1.4 * (t - self.T_IN)) * grow
            self.sprite.drawn_on(frame, (x, y - 10 * grow + bob), scale, 160 * (t - self.T_IN), k)
        u = t - self.T_BURST
        if 0 < u < self.T_END - self.T_BURST:
            for angle, speed, im, rise in self.drops:
                out = self.r * (0.6 + 1.9 * speed * (1 - math.exp(-u / 0.18)))
                px, py = x + out * math.cos(angle), y + out * math.sin(angle) * 0.8 - rise * u * u
                k = min(1.0, (self.T_END - self.T_BURST - u) / 0.3)
                if u < 0.25:  # a bright droplet first
                    frame = titan.disc(frame, px, py, 6, k * (1 - u / 0.25), (190, 250, 255))
                tile = Image.merge('RGBA', (*im.split()[:3], im.getchannel(3).point(lambda v, k=k * min(1.0, u / 0.15): round(v * k))))
                frame.alpha_composite(tile, (round(px - im.width / 2), round(py - im.height / 2)))
        return frame


class Antennae:
    """Her antennae, lifted off with drawing 5: each swings a little from its root (where it meets
    her tiara), the two out of step."""

    def __init__(self, her, hard, changed):
        lifted = Image.composite(her, Image.new('RGBa', her.size), grown(hard, 2).filter(ImageFilter.GaussianBlur(1)))
        core = solid(changed, 40).filter(ImageFilter.MedianFilter(3))
        rng = random.Random(51)
        self.items = []
        for piece in pieces(core.filter(ImageFilter.MinFilter(3)).filter(ImageFilter.MaxFilter(3)), 150):
            b = piece.getbbox()
            rx, ry = centre(piece.crop((b[0], b[3] - 14, b[2], b[3])))
            root = (b[0] + rx, b[3] - 14 + ry)
            mask = ImageChops.darker(grown(piece, 5), solid(lifted.getchannel(3), 0)).filter(ImageFilter.GaussianBlur(1.5))
            self.items.append((titan.Sprite(lifted, mask, root), titan.wobble(rng, 4.5), titan.wobble(rng, 1.5)))

    def drawn_on(self, frame, t, opacity=1.0):
        for sprite, swing, flick in self.items:
            # Twice as fast for the flick: still at each whole P (wobble() is), since 2 OMEGA t is too.
            sprite.drawn_on(frame, sprite.at, 1.0, swing(t) + flick(2 * t), opacity)


class Sheen:
    """A soft band of light running across her satin gown (shown by a stencil), lighting its own colours."""

    def __init__(self, her, mask):
        self.box = mask.getbbox()
        b = self.box
        self.mask = mask.crop(b).filter(ImageFilter.GaussianBlur(3))
        self.layer = her.crop(b)
        w, h = b[2] - b[0], b[3] - b[1]
        axis = Image.new('L', (w // 4, h // 4))
        axis.putdata([min(255, max(0, round(255 * ((x * 4) / w * 0.55 + (y * 4) / h * 0.45)))) for y in range(h // 4) for x in range(w // 4)])
        self.axis = axis.resize((w, h), Image.BILINEAR)  # 0 at the top left, 255 at the bottom right

    def apply(self, frame, t, t0, secs):
        u = (t - t0) / secs
        if not 0 < u < 1:
            return
        k = math.sin(math.pi * u) ** 2
        s = 1.2 - 1.4 * u  # where the band is along the axis: it runs from the bottom right up to the top left
        lut = [round(255 * 0.55 * k * max(0.0, 1 - abs(v / 255 - s) / 0.12) ** 1.6) for v in range(256)]
        band = ImageChops.multiply(self.axis.point(lut), self.mask)
        light = Image.merge('RGBa', [ImageChops.multiply(c, band) for c in self.layer.split()])
        b = self.box
        frame.paste(ImageChops.add(frame.crop(b), light), b[:2])


# ---- Timing sheets ---------------------------------------------------------------------------------
# By clip, as in stones-of-the-titan-drawn.py (see SHEETS there): `tracks` laid over the still in
# order, each (drawing, keys) or (drawing, opacity at t); `breath`, `lift`, `tilt`, `fx`, `once`,
# `start` as there; `room`: canvas px above the still for what rises, `wide`: more at the sides. Besides:
# - hold: drawings that move a part of the figure (a head turned, a hand moved): the hair, water and
#   cloth stay still under them, which would bend them;
# - unlift: drawings that carry the lifted antennae themselves (a head tilted): the antennae go while
#   they show;
# - sphere: the sea sphere gathers, turns and bursts (Sphere); sheen: (start, seconds) of a sheen
#   running across her gown.

def tides():
    """His markings with his breath: brighter (1) as he breathes in, dimmer (2) as he breathes out,
    with a ripple; still at each whole P."""
    def flow(t):
        v = math.sin(OMEGA * t)
        return v + 0.12 * (math.sin(3 * OMEGA * t + 0.7) - math.sin(0.7))
    return [(1, lambda t: 0.8 * min(1.0, max(0.0, flow(t)))), (2, lambda t: 0.7 * min(1.0, max(0.0, -flow(t))))]


SEA_LIGHT = (175, 255, 245)  # the aqua-white of his power
MARKS = tides()
PRONGS = [(3.3, 0), (3.7, 0.9), (4.2, 0.9), (4.8, 0)]
POINTED = {12, 20, 21, 22}  # his win: his hand and his head move
POSEIDON = {
    'idle': {
        'secs': 6.0,
        'breath': 0.006,
        'tracks': [
            *MARKS,
            swell(10, 6.0, 0.65),  # the water turns on, and back
            swell(11, 6.0, 0.8),  # his hair drifts in the current, and back
            (3, [(0.7, 0), (1.2, 1), (1.9, 1), (2.5, 0)]),  # his eyes glow
            (4, PRONGS),  # the prongs shine
            *drawn.steps((2.6, 5), (3.6, 6), (5.1, None), blend=5),  # a stern look warms into a smile, and fades
        ],
        'fx': [titan.shine('prongs', SEA_LIGHT, 70, [(t, v * 0.7) for t, v in PRONGS])],
    },
    # His gestures: the page slips one in now and then after an idle loop (host-clips.js).
    'idle-glance': {  # he turns his head to the reels, looks, turns back and smiles
        'secs': 3.0,
        'breath': 0.006,
        'hold': {12, 13},
        # His head cuts from drawing to drawing: even one frame of a dissolve shows two heads.
        'tracks': [*MARKS, *drawn.steps((0.3, 12), (0.6, 13), (1.65, 12), (1.95, None), blend=1), *drawn.steps((2.05, 6), (2.6, None), blend=4)],
    },
    'idle-strike': {  # he lifts his trident and drives it down: his markings and the prongs flare, a ring of water bursts out
        'secs': 3.0,
        'breath': 0.006,
        'hold': {14, 15},
        'lift': lambda t: -0.004 * math.exp(-(t - 1.3) / 0.12) * math.cos(2 * math.pi * 6 * (t - 1.3)) * ease((3.0 - t) / 0.5) if t > 1.3 else 0.0,
        'tracks': [
            *MARKS,
            *drawn.steps((0.25, 14), (0.55, 15), (1.25, None), blend=1),  # cuts: a trident in two places would show twice
            (1, [(1.25, 0), (1.33, 1), (1.7, 1), (2.4, 0)]),
            (4, [(1.25, 0), (1.33, 1), (1.6, 1), (2.3, 0)]),
        ],
        'fx': [ring('prongs', 1.3, SEA_LIGHT), ring('prongs', 1.42, (120, 225, 255), secs=0.8, reach=150, squash=0.45),
               titan.shine('prongs', SEA_LIGHT, 70, [(1.25, 0), (1.33, 1.8), (1.7, 0.8), (2.3, 0)])],
    },
    'idle-sphere': {  # a sphere of water gathers over his palm, turns, and bursts into droplets that become bubbles
        'secs': 3.0,
        'breath': 0.006,
        'sphere': True,
        'wide': 40,  # its droplets fly out past his palm
        'tracks': [*MARKS, (3, [(0.5, 0), (0.9, 0.8), (1.8, 0.8), (2.3, 0)])],
        'fx': [titan.shine('palm', SEA_LIGHT, 60, [(0.25, 0), (0.85, 0.5), (1.9, 0.6), (1.97, 1.4), (2.3, 0)])],
    },
    'idle-laugh': {  # a smile grows into a hearty laugh, his shoulders shaking, and it fades
        'secs': 3.0,
        'breath': 0.006,
        'hold': {17},
        'lift': lambda t: -0.0022 * held(t, 0.85, 2.15, 0.15, 0.3) * (1 - math.cos(2 * math.pi * 6 * (t - 0.85))) / 2,
        'tracks': [*MARKS, (6, [(0.2, 0), (0.45, 1), (2.05, 1), (2.5, 0)]), *drawn.steps((0.8, 17), (2.0, None), blend=1)],  # his head goes back: a cut
    },
    'idle-surge': {  # the sea rises around him and his power blazes, then it ebbs away
        'secs': 3.0,
        'breath': 0.006,
        'lift': lambda t: 0.003 * held(t, 0.3, 2.6, 0.5, 0.6),
        'tracks': [
            *MARKS,
            (19, [(0.4, 0), (0.9, 1), (1.9, 1), (2.6, 0)]),
            (18, [(0.2, 0), (0.7, 1), (2.1, 1), (2.75, 0)]),
        ],
        'fx': [haze([(0.4, 0), (0.9, 1), (1.9, 1), (2.6, 0)], (120, 240, 255))],
    },
    # His win (the page's 'point'): idle's figure, his hand closing into a point at the reels and
    # his head turning to them; the rest of him moves as in idle.
    'point': {  # he holds it, proud
        'secs': P,
        'breath': 0.006,
        'hold': POINTED,
        'tracks': [*MARKS, (21, lambda t: 1.0), (22, lambda t: 1.0)],
    },
    'point-enter': {  # from idle's very figure: his hand closes (20) and points (21), cut, as his head turns (12, 22); his markings flare
        'secs': 16 * F,
        'start': -16 * F,
        'once': True,
        'breath': 0.006,
        'hold': POINTED,
        'tracks': [
            *MARKS,
            # Six frames as idle while his figure comes in (the page's crossfade), then the cuts: a
            # hand or a head in two places at once would show twice.
            *drawn.steps((-10 * F, 20), (-7 * F, 21), (1.0, None), blend=1),
            *drawn.steps((-10 * F, 12), (-7 * F, 22), (1.0, None), blend=1),
            (1, [(-9 * F, 0), (-6 * F, 0.9), (-F, 0.15)]),
        ],
    },
    'point-leave': {  # back to idle: his hand opens (20) as his head turns back (12)
        'secs': 14 * F,
        'start': -14 * F,  # it ends where idle's loop begins, which follows it
        'once': True,
        'breath': 0.006,
        'hold': POINTED,
        'tracks': [  # its first five frames are the point held: the page fades it in over his loop on them (host-clips.js leave())
            *MARKS,
            *drawn.steps((-15 * F, 21), (-9 * F, 20), (-6 * F, None), blend=1),
            *drawn.steps((-15 * F, 22), (-9 * F, 12), (-6 * F, None), blend=1),
        ],
    },
}


def opened(t0, t1):
    """Her eyes open from the still's wink at t0 (drawing 1) and wink again at t1, over two frames each."""
    return (1, [(t0, 0), (t0 + 2 * F, 1), (t1, 1), (t1 + 2 * F, 0)])


def blink(at):
    """A blink at `at` s: half closed (2) for a frame, shut (3) for three, half for two."""
    at = drawn.on_frame(at)
    return [(2, [(at, 0), (at, 1), (at + F, 1), (at + F, 0), (at + 4 * F, 0), (at + 4 * F, 1), (at + 6 * F, 1), (at + 6 * F, 0)]),
            (3, [(at + F, 0), (at + F, 1), (at + 4 * F, 1), (at + 4 * F, 0)])]


QUEEN = {
    'idle': {
        'secs': 6.0,
        'breath': 0.005,
        'sheen': (0.7, 1.7),
        'tracks': [
            opened(0.3, 5.45),  # she looks at the player, and ends on her wink
            *blink(2.1),
            *blink(4.6),
            (4, [(1.2, 0), (1.7, 1), (3.3, 1), (3.9, 0)]),  # her smile brightens, and fades
            *drawn.steps((3.5, 8), (3.75, None), (3.95, 8), (4.2, None), blend=1),  # she beckons, twice (cuts: fingers)
        ],
    },
    # Her gestures: the page slips one in now and then after an idle loop (host-clips.js).
    'idle-glance': {  # she looks over at the reels, back at the player, smiles and winks
        'secs': 3.0,
        'breath': 0.005,
        'tracks': [opened(0.25, 2.55), *drawn.steps((0.6, 9), (1.4, None), blend=3), (4, [(1.5, 0), (1.9, 1), (2.4, 1), (2.9, 0)])],
    },
    'idle-giggle': {  # she smiles and giggles in two bursts, her shoulders bouncing
        'secs': 3.0,
        'breath': 0.005,
        'lift': lambda t: 0.0024 * (held(t, 0.7, 1.3, 0.08, 0.15) + held(t, 1.5, 2.1, 0.08, 0.2)) * (1 - math.cos(2 * math.pi * 7 * (t - 0.7))) / 2,
        'sheen': (1.2, 1.4),
        'tracks': [
            opened(0.2, 2.55),
            (4, [(0.15, 0), (0.45, 1), (2.3, 1), (2.8, 0)]),
            *drawn.steps((0.7, 10), (1.25, None), (1.5, 10), (2.05, None), blend=2),
        ],
    },
    'idle-kiss': {  # her hand comes to her lips, she blows a kiss, and a heart of sparkles floats off her palm
        'secs': 3.0,
        'breath': 0.005,
        'hold': {12, 13},
        'tracks': [opened(0.2, 2.6), *drawn.steps((0.45, 12), (0.6, 13), (1.35, 12), (1.47, None), blend=1)],  # cuts: an arm in two places would show twice
        'fx': [heart('palm', 1.45, 1.4)],
    },
    'idle-airkiss': {  # she purses her lips for a second, then smiles
        'secs': 3.0,
        'breath': 0.005,
        'tracks': [opened(0.2, 2.55), *drawn.steps((0.6, 11), (1.6, None), blend=3), (4, [(1.7, 0), (2.0, 1), (2.4, 1), (2.85, 0)])],
    },
    'idle-tilt': {  # she tilts her head toward her hand, holds it with a smile, and comes back
        'secs': 3.0,
        'breath': 0.005,
        'hold': {14, 15},
        'unlift': {14, 15},
        'tracks': [opened(0.15, 2.55), *drawn.steps((0.35, 14), (0.55, 15), (1.85, 14), (2.05, None), blend=1)],  # cuts: a head in two places would show twice
    },
}

# What each host's drawings are for (as ROLES in stones-of-the-titan-drawn.py): stencils show a
# part (and how it moves), lifts take a thing off (to move on its own), adds bring a thing to lift
# out of the drawing, eyes is the drawing whose change is the eyes, points are places found from a
# drawing (drawing, how far a pixel changed to count), treat 'inside' keeps a drawing inside the
# figure's outline (a glow drawn around it keys off the backdrop badly; haze() and shine() draw it).
# shown: what the page shows of the still (the art build script's host_pose()): from its top down
# to `below` px under the line (raw px of the still), the last `fade` px fading out.
# made: a pose of the page made here from idle's still and drawings (made_still()), for the art build.
HOSTS = {
    'poseidon': {
        'game': 'trident-of-poseidon',
        'key': 'magenta',
        'still': ('round1', 'char-poseidon-idle'),
        'shown': {'line': 232, 'below': 780, 'fade': 170},  # process-trident-of-poseidon.py: HOST_POSES idle, HOST_BELOW_EYES, HOST_FADE
        'roles': {'stencils': {7: 'water', 8: 'hair', 9: 'cloak'}, 'adds': {16: 'sphere'}, 'eyes': 3,
                  'points': {'prongs': (4, 60), 'palm': (16, 40)}, 'treat': {4: 'inside', 19: 'inside'}},
        'sheets': POSEIDON,
        'made': {'point': (21, 22)},
    },
    'queen': {
        'game': 'sugar-orchard',
        'key': 'green',
        'still': ('round4', 'char-queen-idle'),
        'shown': {'line': 290, 'below': 584, 'fade': 120},  # process-sugar-orchard.py: HOST_POSES idle, HOST_BELOW_CHIN, HOST_FADE
        'roles': {'stencils': {6: 'hair', 7: 'gown'}, 'lifts': {5: 'antennae'}, 'eyes': 1, 'points': {'palm': (8, 30)}},
        'sheets': QUEEN,
        'made': {},
    },
}


def unspilled(cel, kind):
    """`cel` (RGBa, keyed) with none of the key's colour left where it is see-through (his spray,
    an edge): over magenta, no more red and blue than green allows; over green, no more green than
    red or blue. Solid pixels keep their colours exactly."""
    r, g, b, a = cel.convert('RGBA').split()
    if kind == 'magenta':
        extra = ImageChops.subtract(ImageChops.darker(r, b), g)
        r, b = ImageChops.subtract(r, extra), ImageChops.subtract(b, extra)
    else:
        g = ImageChops.darker(g, ImageChops.lighter(r, b))
    clean = Image.merge('RGBA', (r, g, b, a)).convert('RGBa')
    return Image.composite(clean, cel, a.point(lambda v: 255 if v < 235 else 0).filter(ImageFilter.GaussianBlur(1)))


def baked(im):
    """`im` (RGBA, clip px) with the page's shadow drawn under it."""
    dx, dy, r, (cr, cg, cb, ca) = SHADOW
    a = im.getchannel(3).filter(ImageFilter.GaussianBlur(r / 2 * CSS_PX))
    moved = Image.new('L', a.size)
    moved.paste(a, (round(dx * CSS_PX), round(dy * CSS_PX)))
    shadow = Image.new('RGBA', im.size, (cr, cg, cb, 0))
    shadow.putalpha(moved.point(lambda v: round(v * ca)))
    return Image.alpha_composite(shadow, im)


# ---- A host ----------------------------------------------------------------------------------------

class Pose:
    """A host's idle picture, still and drawings, and everything lifted off or found in them."""

    def __init__(self, host, needs, parts_sheet=False):
        h = HOSTS[host]
        self.host, self.h = host, h
        self.art = REPO / 'storage' / 'app' / 'art' / h['game']
        picture = Image.open(self.art / 'video-in' / f'{host}-idle.png').convert('RGB')
        still = dusted(Image.open(self.art / h['still'][0] / f'{h["still"][1]}.png'))
        self.raw = still
        s, x, y = pictures.place(host)
        # A point (x, y) of the still is at (left + c * x, top + c * y) on the canvas.
        self.c, self.left, self.top = s, x, y
        base = Image.new('RGBA', (W, H))
        base.paste(resized(still, (round(still.width * s), round(still.height * s))), (x, y))
        self.her = base.convert('RGBa')
        figure = solid(base.getchannel(3), 24)
        self.box = figure.filter(ImageFilter.MinFilter(5)).getbbox()
        sh = h['shown']
        sx0, sy0, sx1, sy1 = still.getchannel(3).getbbox()
        self.shown = (sx0, sy0, sx1, min(sy1, sh['line'] + sh['below']))  # of the still
        self.shown_bottom = y + self.shown[3] * s  # on the canvas
        bg = video.backdrop(picture, self.box[1])
        kind = h['key']

        roles = h['roles']
        stencils, lifts, adds, treat = (roles.get(k, {}) for k in ('stencils', 'lifts', 'adds', 'treat'))
        keep_changed = set(lifts) | set(adds) | {roles['eyes']} | {n for n, _ in roles.get('points', {}).values()}
        paths = {int(p.stem.rsplit('-', 1)[1]): p for p in (self.art / 'frames').glob(f'{host}-idle-*.png') if p.stem.rsplit('-', 1)[1].isdigit()}
        missing = sorted(set(needs) - set(paths))
        if missing:
            raise FileNotFoundError(f'{host}-idle: no drawing {", ".join(map(str, missing))}')
        self.cels, self.masks, self.changed, faults = {}, {}, {}, []
        area = (self.box[2] - self.box[0]) * (self.box[3] - self.box[1])
        inside = ImageChops.invert(grown(ImageChops.invert(solid(base.getchannel(3), 200)), 3)).filter(ImageFilter.GaussianBlur(1.5))
        for n in sorted(needs):
            im, (fs, fd) = drawn.aligned(Image.open(paths[n]).convert('RGB'), picture, self.box, bg)
            if n in stencils:
                self.masks[stencils[n]] = titan.big_pieces(ImageChops.darker(titan.stencil(im), figure))
                print(f'  {paths[n].name}: the {stencils[n]}, {ImageStat.Stat(self.masks[stencils[n]]).sum[0] / 255 / area:.1%} of the box')
                continue
            changed, near, hard, soft = drawn.cut(im, picture)
            rest = ImageChops.multiply(changed.crop(self.box), ImageChops.invert(near).crop(self.box).point(lambda v: 255 if v == 255 else 0))
            n_rest = ImageStat.Stat(ImageChops.invert(near).crop(self.box).point(lambda v: 1 if v == 255 else 0)).sum[0]
            drift = ImageStat.Stat(rest).sum[0] / max(n_rest, 1)
            share = ImageStat.Stat(hard.crop(self.box)).sum[0] / 255 / area
            fit = '' if (fs, fd) == (1.0, (0, 0)) else f', lined up (scale {fs:.4f}, shift {fd[0]:+.1f} {fd[1]:+.1f} px)'
            print(f'  {paths[n].name}: {share:.1%} of the box changed, drift {drift:.2f}{fit}')
            if drift > drawn.DRIFT:
                faults.append(f'{paths[n].name}: the rest drifts {drift:.1f} levels from the picture: redraw it as an edit')
            if n in keep_changed:
                self.changed[n] = changed
            cel = [im, unspilled(video.matte(im, bg, kind).convert('RGBa'), kind), hard, soft]
            if treat.get(n) == 'inside':
                cel[3] = ImageChops.darker(soft, inside)
            self.cels[n] = cel
        for f in faults:
            print(f'  ! {f}')

        self.points = {'eyes': centre(solid(self.changed[roles['eyes']], 60))} if roles['eyes'] in self.changed else {}
        for name, (n, how) in roles.get('points', {}).items():
            if n in self.changed:
                self.points[name] = centre(solid(self.changed[n], how))

        # The still with what floats taken off, for good (the antennae, with drawing 5).
        self.antennae = None
        rest = self.her
        lifted = Image.new('L', (W, H))
        for n, what in lifts.items():
            if n in self.cels and what == 'antennae':
                _, cel, hard, soft = self.cels.pop(n)
                self.antennae = Antennae(self.her, hard, self.changed[n])
                rest = Image.composite(cel, rest, soft)
                lifted = ImageChops.lighter(lifted, grown(hard, drawn.GROW + drawn.FEATHER + 2))
        self.rest = rest
        self.sphere = None
        for n, what in adds.items():
            if n in self.cels and what == 'sphere':
                self.sphere = Sphere(self.cels.pop(n)[1], self.changed[n])
        for cel in self.cels.values():
            cel[3] = ImageChops.darker(cel[3], ImageChops.invert(lifted))
            cel.append(cel[3].getbbox())
        self.lifted = lifted
        self.figure = figure

        self.flows = {}
        self.bubbles = Bubbles(self.masks['water']) if 'water' in self.masks else None
        self.sheen = Sheen(self.her, self.masks['gown']) if 'gown' in self.masks else None
        glinting = [(self.masks[p], k, colour) for p, k, colour in (('water', 28, (225, 255, 250)),) if p in self.masks]
        self.twinkles = titan.Twinkles(self.her, glinting, random.Random(5))
        print(f'  points: {", ".join(f"{k} ({x:.0f}, {y:.0f})" for k, (x, y) in self.points.items())}')
        for page, drawings in h['made'].items():
            self.made_still(page, drawings)
        if parts_sheet:
            self.parts_sheet()

    def flows_for(self, hold):
        """The water, hair and cloth flows, still under the drawings in `hold` (made once for each)."""
        key = tuple(sorted(n for n in hold if n in self.cels))
        if key in self.flows:
            return self.flows[key]
        still = self.lifted
        for n in key:
            still = ImageChops.lighter(still, grown(solid(self.cels[n][3], 8), 10))
        out = []
        head = self.points.get('eyes')
        if 'water' in self.masks:
            b = self.masks['water'].getbbox()
            out.append(titan.Flow(titan.flow_weight(self.masks['water'], self.figure, still, reach=(b[1], b[3])), 14, churn(b[1], b[3])))
        if 'hair' in self.masks:
            field = titan.smoke(head) if self.host == 'poseidon' else curls(head)
            out.append(titan.Flow(titan.flow_weight(self.masks['hair'], self.figure, still, face=head), 12, field))
        if 'cloak' in self.masks:
            b = self.masks['cloak'].getbbox()
            out.append(titan.Flow(titan.flow_weight(self.masks['cloak'], self.figure, still, reach=(b[1] + 60, b[3])), 14, titan.cloth(b[1] + 60, b[3])))
        self.flows[key] = out
        return out

    def made_still(self, page, drawings):
        """A still for the page, made/char-{host}-{page}.png: idle's still with `drawings` laid over
        it where they change it (made bigger to its size), so a pose the page crossfades to from
        idle is idle's very figure. The art build script uses it in place of a still of its own."""
        size = self.raw.size
        to_canvas = (self.c, 0, self.left, 0, self.c, self.top)
        out = self.raw.convert('RGBa')
        for n in drawings:
            _, cel, _, soft, _ = self.cels[n]
            out = Image.composite(cel.transform(size, Image.AFFINE, to_canvas, resample=Image.BICUBIC), out,
                                  soft.transform(size, Image.AFFINE, to_canvas, resample=Image.BICUBIC))
        made = self.art / 'made'
        made.mkdir(parents=True, exist_ok=True)
        dusted(out.convert('RGBA')).save(made / f'char-{self.host}-{page}.png')
        print(f'  {(made / f"char-{self.host}-{page}.png").relative_to(REPO)}: idle with {", ".join(map(str, drawings))}')

    def frame(self, sheet, t):
        """The frame at `t` s on the canvas (RGBA)."""
        frame = self.rest.copy()
        levels = {}
        for track in sheet['tracks']:
            n, v = track[0], level(track[1], t)
            levels[n] = max(levels.get(n, 0.0), v)
            if n not in self.cels or v <= 0.002:
                continue
            _, cel, _, soft, box = self.cels[n]
            if not box:
                continue
            mask = soft.crop(box)
            if v < 0.998:
                mask = mask.point(lambda p, v=v: round(p * v))
            frame.paste(Image.composite(cel.crop(box), frame.crop(box), mask), box[:2])
        self.twinkles.add_to(frame, t)
        for flow in self.flows_for(sheet.get('hold', ())):
            flow.apply(frame, t)
        if self.sheen and 'sheen' in sheet:
            self.sheen.apply(frame, t, *sheet['sheen'])
        frame = frame.convert('RGBA')
        if self.antennae:
            self.antennae.drawn_on(frame, t, 1 - max([levels.get(n, 0.0) for n in sheet.get('unlift', ())] + [0.0]))
        if self.bubbles:
            self.bubbles.drawn_on(frame, t)
        if self.sphere and sheet.get('sphere'):
            frame = self.sphere.drawn_on(frame, t)
        for fx in sheet.get('fx', []):
            frame = fx(self, frame, t)
        h = self.box[3] - self.box[1]
        lift = h * (sheet.get('breath', 0) * (1 - math.cos(OMEGA * t)) / 2 + sheet.get('lift', lambda _: 0.0)(t))
        tilt = sheet.get('tilt', lambda _: 0.0)(t)
        if abs(lift) > 0.01 or abs(tilt) > 0.001:
            soles = ((self.box[0] + self.box[2]) / 2, self.box[3])
            frame = drawn.warped(frame.convert('RGBa'), drawn.body(soles, h, lift, tilt), (0, 0, 0, 0)).convert('RGBA')
        return frame

    def parts_sheet(self):
        """video-out/{host}-idle-parts.png: what was lifted off or out, then where the water, hair
        and cloth move (red), the gown's sheen (blue), the glints and the points found."""
        tiles = []
        on = lambda im: Image.alpha_composite(Image.new('RGBA', im.size, (40, 40, 48, 255)), im)  # noqa: E731
        sprites = [s for s, *_ in self.antennae.items] if self.antennae else []
        if self.sphere:
            sprites.append(self.sphere.sprite)
        if sprites:
            sh = Image.new('RGBA', (W, H))
            for s in sprites:
                s.drawn_on(sh, s.at)
            tiles.append(on(sh.crop(sh.getbbox())))
        tiles.append(on(self.rest.convert('RGBA').crop(self.box)))
        look = on(self.her.convert('RGBA'))
        for flow in self.flows_for(()):
            tint = Image.new('RGBA', (W, H), (255, 60, 40, 0))
            weight = Image.new('L', (W, H))
            weight.paste(flow.mask, flow.box[:2])
            tint.putalpha(weight.point(lambda v: round(v * 0.45)))
            look = Image.alpha_composite(look, tint)
        if self.sheen:
            tint = Image.new('RGBA', (W, H), (60, 140, 255, 0))
            m = Image.new('L', (W, H))
            m.paste(self.sheen.mask, self.sheen.box[:2])
            tint.putalpha(m.point(lambda v: round(v * 0.5)))
            look = Image.alpha_composite(look, tint)
        d = ImageDraw.Draw(look)
        for (x, y), *_ in self.twinkles.stars:
            d.ellipse((x - 6, y - 6, x + 6, y + 6), outline=(80, 255, 255, 255), width=2)
        for x, y in self.points.values():
            d.line((x - 14, y, x + 14, y), fill=(255, 0, 255, 255), width=3)
            d.line((x, y - 14, x, y + 14), fill=(255, 0, 255, 255), width=3)
        d.line((0, self.shown_bottom, W, self.shown_bottom), fill=(255, 255, 0, 255), width=2)
        tiles.append(look.crop(self.box))
        hh = 640
        tiles = [t.resize((max(1, round(t.width * hh / t.height)), hh), Image.LANCZOS) for t in tiles]
        sheet = Image.new('RGB', (sum(t.width + 10 for t in tiles), hh), (20, 20, 24))
        x = 0
        for t in tiles:
            sheet.paste(t.convert('RGB'), (x, 0))
            x += t.width + 10
        (self.art / 'video-out').mkdir(parents=True, exist_ok=True)
        sheet.save(self.art / 'video-out' / f'{self.host}-idle-parts.png')


def page_pose(clip):
    return clip.split('-')[0]


def render(pose, clip, sheet, scale, crf, keep):
    """One clip -> clips/{host}-{clip}.webm; returns its clips.json entry."""
    host = pose.host
    name = f'{host}-{clip}'
    public = REPO / 'public' / 'images' / pose.h['game']
    clips_out = public / 'clips'
    secs, once, start = sheet['secs'], sheet.get('once', False), sheet.get('start', 0.0)
    if not once and abs(secs / P - round(secs / P)) > 1e-6:
        raise ValueError(f'{name}: {secs} s is not a whole number of {P} s')
    with Image.open(public / 'host' / f'{host}-{page_pose(clip)}.webp') as served:  # closed at once: the art build rewrites it
        served_w, served_h = served.size
    sx0, sy0, sx1, sy1 = pose.shown
    if abs(served_w / served_h - (sx1 - sx0) / (sy1 - sy0)) > 0.005:
        print(f'  ! host/{host}-{page_pose(clip)}.webp is not cut as the still here: run the art build with --only-host, then this again')
    q = served_h / (sy1 - sy0)  # served px per still px
    k = q * scale / pose.c  # clip px per canvas px
    # Canvas px above the figure for what rises and floats, and room for any drawing of the clip
    # that reaches past it (a trident raised); at the sides as far as it or a drawing reaches, and
    # SIDE more (and `wide` more for what flies out); at the bottom, where the page's still is cut.
    above, side = sheet.get('room', 70), SIDE + sheet.get('wide', 0)
    boxes = [pose.cels[track[0]][4] for track in sheet['tracks'] if track[0] in pose.cels and pose.cels[track[0]][4]]
    bottom = pose.shown_bottom
    crop = (max(0, min([pose.box[0]] + [b[0] for b in boxes]) - side), max(0, round(min([pose.top + sy0 * pose.c - above] + [b[1] - 30 for b in boxes]))),
            min(W, max([pose.box[2]] + [b[2] for b in boxes]) + side), round(bottom))
    cw, ch = round((crop[2] - crop[0]) * k), round((crop[3] - crop[1]) * k)
    ow, oh = (cw + 2 * PAD + 1) // 2 * 2, (ch + PAD + 1) // 2 * 2  # no room below: the page cuts him there
    kx, ky = cw / (crop[2] - crop[0]), ch / (crop[3] - crop[1])
    # The still's fade at the bottom, in clip px (the art build fades `fade` px of the still).
    fade = pose.h['shown']['fade'] * pose.c * ky
    ramp = Image.new('L', (1, oh), 255)
    top_fade = PAD + ch - fade
    for yy in range(oh):
        if yy >= top_fade:
            ramp.putpixel((0, yy), max(0, round(255 * (PAD + ch - 1 - yy) / max(PAD + ch - 1 - top_fade, 1))))
    ramp = ramp.resize((ow, oh))

    clips_out.mkdir(parents=True, exist_ok=True)
    tmp = clips_out / f'{name}.tmp.webm'
    enc = subprocess.Popen([video.tool('ffmpeg'), '-v', 'error', '-y', '-f', 'rawvideo', '-pix_fmt', 'rgba', '-s', f'{ow}x{oh}', '-r', str(FPS),
                            '-i', '-', '-vf', 'scale=out_color_matrix=bt709:out_range=tv,format=yuva420p',
                            '-c:v', 'libvpx-vp9', '-b:v', '0', '-crf', str(crf), '-row-mt', '1', '-deadline', 'good', '-cpu-used', '2',
                            '-colorspace', 'bt709', '-color_primaries', 'bt709', '-color_trc', 'bt709', '-color_range', 'tv',
                            '-an', '-f', 'webm', str(tmp)], stdin=subprocess.PIPE)
    lossless = None
    if keep:
        (pose.art / 'drawn').mkdir(parents=True, exist_ok=True)
        lossless = subprocess.Popen([video.tool('ffmpeg'), '-v', 'error', '-y', '-f', 'rawvideo', '-pix_fmt', 'rgba', '-s', f'{W}x{H}', '-r', str(FPS),
                                     '-i', '-', '-c:v', 'ffv1', '-level', '3', '-pix_fmt', 'bgra', str(pose.art / 'drawn' / f'{name}.mkv')], stdin=subprocess.PIPE)

    def clipped(frame):
        out = Image.new('RGBA', (ow, oh))
        out.paste(resized(frame.crop(crop), (cw, ch)), (PAD, PAD))
        out.putalpha(ImageChops.multiply(out.getchannel(3), ramp))
        return baked(out)

    count = round(secs * FPS)
    picks = {round(t * count) for t in (0, 0.125, 0.25, 0.375, 0.5, 0.625)} | {count - 1}
    kept, reach, first, last = [], None, None, None
    for i in range(count):
        t = start + i * F
        frame = pose.frame(sheet, t)
        if lossless:
            lossless.stdin.write(frame.tobytes())
        box = frame.getchannel(3).point(lambda v: 255 if v > 8 else 0).getbbox()
        reach = box if reach is None else (min(reach[0], box[0]), min(reach[1], box[1]), max(reach[2], box[2]), max(reach[3], box[3]))
        out = clipped(frame)
        enc.stdin.write(video.bled(out).tobytes())
        if i == 0:
            first = frame
        last = frame
        if i in picks:
            kept.append(out)
        if i % 24 == 0:
            print(f'  {name}: {i * F:.0f} s', end='\r', flush=True)
    enc.stdin.close()
    if lossless:
        lossless.stdin.close()
        lossless.wait()
    if enc.wait():
        sys.exit(f'{name}: ffmpeg failed to encode')
    if reach[1] <= crop[1] + 1 or (reach[0] <= crop[0] + 1 and crop[0] > 0) or (reach[2] >= crop[2] - 1 and crop[2] < W):
        print(f'  ! {name}: the figure reaches past the clip\'s box ({reach} beyond {crop}): give it more room')
    view = (pose.box[0], pose.box[1], pose.box[2], round(bottom))
    d_start = video.difference(first.crop(view), pose.her.convert('RGBA').crop(view))
    d_loop = video.difference(first.crop(view), last.crop(view))

    # The check sheet: the still as the page shows it, then frames of the clip, on a checkerboard.
    tiles = [clipped(pose.her.convert('RGBA'))] + kept
    hh = 760
    tiles = [resized(t, (round(t.width * hh / t.height), hh)) for t in tiles]
    sheet_im = video.checker((sum(t.width for t in tiles) + 12 * len(tiles), hh))
    x = 0
    for tile in tiles:
        sheet_im.alpha_composite(tile, (x, 0))
        x += tile.width + 12
    (pose.art / 'video-out').mkdir(parents=True, exist_ok=True)
    sheet_im.convert('RGB').save(pose.art / 'video-out' / f'{name}-check.png')

    size = tmp.stat().st_size
    tmp.replace(clips_out / f'{name}.webm')
    ends = f'last against the still {video.difference(last.crop(view), pose.her.convert("RGBA").crop(view)):.2f}' if once else f'last against first {d_loop:.2f}'
    print(f'{name}: {count} frames ({secs:g} s), {ow}x{oh}, {size / 1024:.0f} KB; first frame against the still {d_start:.2f}, {ends}')
    # Its box on the still (in fractions of the still's box as the page shows it).
    to_still = lambda x, y: ((x - pose.left) / pose.c, (y - pose.top) / pose.c)  # noqa: E731
    (bx0, by0), (bx1, by1) = to_still(crop[0] - PAD / kx, crop[1] - PAD / ky), to_still(crop[0] + (ow - PAD) / kx, crop[1] + (oh - PAD) / ky)
    return {'src': f'clips/{name}.webm', 'x': round((bx0 - sx0) / (sx1 - sx0), 4), 'y': round((by0 - sy0) / (sy1 - sy0), 4),
            'w': round((bx1 - bx0) / (sx1 - sx0), 4), 'h': round((by1 - by0) / (sy1 - sy0), 4), 'secs': round(count / FPS, 3), 'loop': not once}


def main():
    args = sys.argv[1:]
    value = lambda flag, default: type(default)(args[args.index(flag) + 1]) if flag in args else default  # noqa: E731
    scale, crf = value('--scale', 0.8), value('--crf', CRF)
    options = {args[i + 1] for i, a in enumerate(args) if a in ('--scale', '--crf') and i + 1 < len(args)}
    names = [a for a in args if not a.startswith('--') and a not in options]
    if not names or names[0] not in HOSTS:
        sys.exit(f'which host? {" or ".join(HOSTS)}')
    host, wanted = names[0], names[1:]
    sheets = HOSTS[host]['sheets']
    wanted = wanted or list(sheets)
    for clip in wanted:
        if clip not in sheets:
            sys.exit(f'{clip}: no timing sheet (one of {", ".join(sheets)})')
    roles = HOSTS[host]['roles']
    needs = ({track[0] for c in wanted for track in sheets[c]['tracks'] if isinstance(track[0], int)}
             | set(roles.get('stencils', {})) | set(roles.get('lifts', {})) | set(roles.get('adds', {})) | {roles['eyes']}
             | {n for n, _ in roles.get('points', {}).values()} | {n for d in HOSTS[host]['made'].values() for n in d})
    pose = Pose(host, needs, '--parts' in args)
    public = REPO / 'public' / 'images' / HOSTS[host]['game']
    index_path = public / 'clips' / 'clips.json'
    index = json.loads(index_path.read_text()) if index_path.exists() else {}
    for clip in wanted:
        index[clip] = render(pose, clip, sheets[clip], scale, crf, '--keep' in args)
    index = {c: index[c] for c in sorted(index, key=lambda c: (c.split('-')[0], c != c.split('-')[0], c)) if (public / index[c]['src']).exists()}
    index_path.parent.mkdir(parents=True, exist_ok=True)
    index_path.write_text(json.dumps(index, indent=1) + '\n', newline='\n')
    print(f'{len(index)} clips in {index_path.relative_to(REPO)}')


if __name__ == '__main__':
    main()
