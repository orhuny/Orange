"""The Titan in motion, frame by frame (docs/art/stones-of-the-titan-frame-prompts.md).

    python -I scripts/art/stones-of-the-titan-drawn.py [--scale 0.8] [--crf 35] [--parts] [--keep] [clip ...]

Reads each pose's picture, storage/app/art/stones-of-the-titan/video-in/titan-{pose}.png (his
still on green, scripts/art/stones-of-the-titan-video-frames.py), the drawings made from it,
frames/titan-{pose}-{n}.png, and his still itself (round1/char-titan-{pose}.png). Writes
public/images/stones-of-the-titan/clips/titan-{clip}.webm (VP9 with transparency) and clips.json
there, which the theme hands to the page (public/js/orange/host-clips.js). With no names it
does every clip whose drawings are in. --parts also writes video-out/titan-{pose}-parts.png: what
was lifted off and where the smoke and the cloth move. --keep keeps drawn/titan-{clip}.mkv, the
frames before the page's look is drawn in (FFV1, lossless).

His still is the bottom layer, so his glow and the haze of his mane stay as in the game. Over it,
like Tutti Frutti's girls (tutti-frutti-drawn.py, whose line-up, cut and key this uses):
- drawings that change his light dissolve in and out by a timing sheet (SHEETS): the cracks
  swell hotter as he breathes in (1) and sink to embers as he breathes out (2), with a flicker;
  the sceptre's star pulses (4); his mane drifts (11). His face stays as in his still (faceless
  in ROLES): the drawings that moved it (eyes, glare, snarl, glance, laugh) are left out;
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
His gestures (idle-crush, -strike, -rage) are idle clips too, over the same
light, smoke, cloth, stones and shards (IDLE), with drawings 14-21 cut in by a cartoon's timing
and effects drawn over him (glow, shockwave, heat_haze): the stones spiral into his fist and form
again, the sceptre is lifted and slammed down, his body jolting from his soles. His aim (the
page's command pose) is idle's figure too, on a smaller picture of it with room for his arm
(DRAWN_ON): drawings aim-1..4 raise the sceptre to aim its star at the stones (the head turn they
also drew is left out, head_turns in ROLES), idle's drawings
move the rest of him, and light runs up the shaft into the star, which flares and then beats
(runs_up, shine); it makes his still for the page as well (made_still). The other poses (crush,
roar, summon, waiting) loop the same way over their own drawings (ROLES says what each is for):
rock bursting from his fist (Fragments), the halo's shards sweeping to and fro, the eclipse
turning in its swirl with its corona brightening as drawing 10 shows it (Eclipse) and ribbons of
light spiralling up (Ribbons), fingers drumming on the sceptre. Places on him (his face, a fist, a
foot) are found from the drawings, not art.json, whose points are off by up to 130 px.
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
from PIL.PngImagePlugin import PngInfo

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
SIDE = 40  # canvas px of room beside him, for his smoke and the stones' ring

# A pose drawn on another's picture, made smaller on its own to give his arm room (video-in/
# titan-aim.png, stones-of-the-titan-video-frames.py on_aim()): its drawings change that picture,
# and the other pose's drawings, made smaller the same way, move the rest of him. In its tracks its
# own drawing n is AIM + n. The page shows it as another pose's figure (PAGE_POSE: his aim is how he
# takes 'command', so the clips are command, command-enter and command-leave), with a still made
# here (made_still(): the other's still at its own size, AIM_ROOM px wider at the left for the
# sceptre, under its drawing) for process-stones-of-the-titan.py, which places it on the other's.
DRAWN_ON = {'aim': 'idle'}
PAGE_POSE = {'aim': 'command'}
CLIP_POSE = {page: pose for pose, page in PAGE_POSE.items()}
AIM = 100
SWING = (5, 1, 6, 2, 7, 3, 8, 4)  # his aim's drawings from standing to aiming (5 to 8 are the steps between)
AIM_ROOM = 480  # still px
MADE = ART / 'made'
STAR_LIGHT = (255, 236, 190)  # the light of the sceptre's star

# What each pose's drawings are for, beyond a timing sheet's dissolves (the doc's tables):
# - lifts: drawings that take a floating thing off him, so it can move on its own;
# - stencils: drawings that paint a part of him red, to show where it is;
# - swirls: drawings that take a thing off him that then moves in place (summon's eclipse);
# - lights: drawings read only for how much brighter they make a part (summon's corona);
# - eyes: the drawing whose change is his eyes (the centre of his face);
# - points: places found from a drawing: (drawing, how far a pixel changed to count), or 'foot',
#   the lowest point of what it changed;
# - treat: how a drawing is taken: 'dim' (only as a dimmer light of the picture's own colours: the
#   tool tinted some ember drawings olive), 'light' (its light matched to the picture's around it:
#   a turned head came back duller), 'fill' (what floats, kept out of it, filled in from the
#   drawing around it), 'inside' (only inside his outline: a glow drawn around him keys off lime),
#   'clear' (a limb moved away: around what it took off him, the still's faint rim goes too);
# - hazy: drawings of his smoke and his head, laid over the haze around him in his still rather
#   than in place of it (keyed off the green, a drawing's haze comes out patchy, and would grey
#   it); not those that move a hand or the sceptre, which would leave its glow behind;
# - moves (a pose drawn on another's picture, DRAWN_ON): its own drawings, which move part of him;
#   the other's drawings are kept off all they change (they would paint the part back where it
#   was), and so are his smoke's and cloth's motion (they would bend it);
# - marks: places measured on its own drawings, on its picture (where no drawing changes only them);
# - still: the drawing his still for the page shows (made_still());
# - faceless: drawings kept off his eyes (where the eyes drawing changes them). His face stays as
#   in his still in every clip: the user didn't like it moving (2026-12-17), so no sheet lays the
#   eyes, glare, snarl, glance, laugh, grimace, roar-mouth or eyelid drawings any more;
# - head_turns: drawings that also turn his head a little (the aim's): all they change that joins
#   his face is dropped, so his head stays as in his still while his arm moves.
ROLES = {
    'idle': {'lifts': {7: 'stones', 8: 'shards'}, 'stencils': {9: 'mane', 10: 'cloak'}, 'eyes': 3,
             'points': {'grip': (15, 80), 'foot': (16, 'foot')}, 'treat': {12: 'light', 13: 'light', 20: 'fill', 21: 'inside'},
             'hazy': {11, 12, 13, 18, 19, 20}, 'faceless': {21}},
    # His aim: idle's figure with his arm raising the sceptre to aim its star at the stones
    # (frames/titan-aim-1..8, AIM + 1..8: 5 to 8 are the steps between still, 1, 2, 3 and 4); the
    # rest of him moves as in idle (its drawings).
    'aim': {'lifts': {7: 'stones', 8: 'shards'}, 'stencils': {9: 'mane', 10: 'cloak'}, 'eyes': 3,
            'moves': {AIM + n for n in range(1, 9)}, 'treat': {AIM + n: 'clear' for n in range(1, 9)},
            'marks': {'star': (105, 775), 'fist': (255, 920)}, 'still': AIM + 4, 'head_turns': {AIM + n for n in range(1, 9)}},
    'crush': {'lifts': {4: 'shards', 10: 'fragments'}, 'stencils': {5: 'mane', 6: 'cloak'}, 'eyes': 3, 'points': {'fist': (9, 40)},
              'treat': {8: 'fill', 9: 'fill'}, 'hazy': {7}},
    'roar': {'lifts': {4: 'shards'}, 'stencils': {5: 'mane', 6: 'cloak'}, 'eyes': 3, 'hazy': {7}},
    'summon': {'lifts': {4: 'shards'}, 'swirls': {8: 'eclipse'}, 'lights': {10: 'corona'}, 'stencils': {5: 'mane', 6: 'cloak', 9: 'ribbons'},
               'eyes': 3, 'treat': {2: 'dim'}, 'hazy': {7}},
    'waiting': {'lifts': {4: 'shards'}, 'stencils': {5: 'mane', 6: 'cloak'}, 'eyes': 3, 'treat': {2: 'dim'}, 'hazy': {7}},
}
STENCIL_PIECE = 600  # quarter px: a stencil's smaller pieces are hot cracks or the cage's glints read as red


def role_drawings(pose):
    r = ROLES[pose]
    found = {n for n, _ in r.get('points', {}).values()}
    return (set(r.get('lifts', {})) | set(r.get('stencils', {})) | set(r.get('swirls', {})) | set(r.get('lights', {})) | {r['eyes']} | found
            | set(r.get('moves', ())) | ({r['still']} if 'still' in r else set()))


def drawing_paths(pose):
    """A pose's drawings by number: frames/titan-{pose}-{n}.png; for a pose drawn on another's
    picture (DRAWN_ON), the other's by their numbers and its own as AIM + n."""
    def of(name, plus=0):
        return {plus + int(p.stem.rsplit('-', 1)[1]): p for p in DRAWINGS.glob(f'titan-{name}-*.png') if p.stem.rsplit('-', 1)[1].isdigit()}
    return {**of(DRAWN_ON[pose]), **of(pose, AIM)} if pose in DRAWN_ON else of(pose)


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


def ease(u):
    u = min(1.0, max(0.0, u))
    return u * u * (3 - 2 * u)


def held(t, t0, t1, rise, fall):
    """1 from t0 + rise to t1 - fall, easing in and out around that, 0 outside t0..t1."""
    return min(ease((t - t0) / rise), ease((t1 - t) / fall))


def flicker(n, peak, t0, t1, rate, phase):
    """Drawing `n` flickering up to `peak` between t0 and t1."""
    return (n, lambda t: peak * held(t, t0, t1, 0.2, 0.3) * max(0.0, math.sin(2 * math.pi * rate * t + phase)) ** 2)


# Effects drawn over his frame (RGBA, before his breath), each fx(pose, frame, t) -> frame.

def disc(frame, x, y, r, k, colour, squash=1.0):
    """`frame` with a soft round light over (x, y), about 1.4 r across, at strength k (0-1)."""
    size = (4 * r + 1, max(5, round((4 * r + 1) * squash)))  # room for the blur: none of it cut off
    a = Image.new('L', size)
    ImageDraw.Draw(a).ellipse((r * 1.3, size[1] * 0.325, size[0] - r * 1.3, size[1] * 0.675), fill=255)
    a = a.filter(ImageFilter.GaussianBlur(r * 0.32)).point(lambda v: round(v * k))
    light = Image.new('RGBA', size, colour)
    light.putalpha(a)
    layer = Image.new('RGBA', frame.size)
    layer.paste(light, (round(x - size[0] / 2), round(y - size[1] / 2)))
    return Image.alpha_composite(frame, layer)


def glow(at, colour, t0, rise, fall, radius, peak=1.0, squash=1.0):
    """A soft round light at a point of his (pose.points[at]) that flares at t0 and dies down."""
    def fx(pose, frame, t):
        u = t - t0
        if not -rise < u < fall:
            return frame
        k = peak * (ease((u + rise) / rise) if u < 0 else (1 - u / fall) ** 1.6)
        x, y = pose.points[at]
        return disc(frame, x, y, round(radius * (1 + 0.25 * max(0.0, u) / fall)), k, colour, squash)
    return fx


def shine(at, colour, radius, keys):
    """A soft round light at a point of his as strong as `keys` say at t (keys or a function of t,
    as a track's); past 1 it grows instead, as the square root (at 2, 1.41 times as wide)."""
    def fx(pose, frame, t):
        v = level(keys, t)
        if v < 0.002:
            return frame
        x, y = pose.points[at]
        return disc(frame, x, y, round(radius * max(1.0, v) ** 0.5), min(1.0, v), colour)
    return fx


def runs_up(path, t0, secs, colour, radius):
    """A spot of light running along a line through points of his (`path`, their names) from t0,
    over `secs`, gathering speed, a fading tail behind it; it sinks into the last point."""
    def fx(pose, frame, t):
        u = (t - t0) / secs
        if not 0 < u < 1.3:
            return frame
        points = [pose.points[p] for p in path]
        legs = [math.dist(a, b) for a, b in zip(points, points[1:])]

        def along(v):  # the point v (0-1) of the way along
            d = v * sum(legs)
            for (ax, ay), (bx, by), leg in zip(points, points[1:], legs):
                if d <= leg:
                    return ax + (bx - ax) * d / leg, ay + (by - ay) * d / leg
                d -= leg
            return points[-1]

        fade = min(1.0, (1.3 - u) / 0.3)
        for lag, size, k in ((0.24, 0.6, 0.3), (0.12, 0.8, 0.55), (0.0, 1.0, 1.0)):
            v = u - lag
            if v > 0:
                x, y = along(min(1.0, v) ** 2)
                frame = disc(frame, x, y, round(radius * size), k * fade, colour)
        return frame
    return fx


def shockwave(at, t0, secs=0.8, reach=330, squash=0.24):
    """A ring of light running out over the ground from a point of his, as from a blow."""
    def fx(pose, frame, t):
        u = (t - t0) / secs
        if not 0 < u < 1:
            return frame
        x, y = pose.points[at]
        rx = 24 + reach * (1 - (1 - u) ** 2.2)
        ry = rx * squash
        k = (1 - u) ** 1.4
        a = Image.new('L', frame.size)
        d = ImageDraw.Draw(a)
        w = round(7 + 10 * u)
        d.ellipse((x - rx, y - ry, x + rx, y + ry), outline=255, width=w)
        d.ellipse((x - rx * 0.6, y - ry * 0.6, x + rx * 0.6, y + ry * 0.6), outline=90, width=max(2, w // 2))
        a = a.filter(ImageFilter.GaussianBlur(3 + 4 * u))
        edge = Image.new('L', (60, 1))  # it fades out at the clip's left edge
        edge.putdata([round(255 * i / 59) for i in range(60)])
        fade = Image.new('L', frame.size, 255)
        fade.paste(edge.resize((60, frame.height)), (0, 0))
        a = ImageChops.multiply(a, fade).point(lambda v: round(v * k))
        light = Image.new('RGBA', frame.size, (255, 232, 170, 0))
        light.putalpha(a)
        return Image.alpha_composite(frame, light)
    return fx


def heat_haze(keys, colour=(255, 236, 190), strength=0.6):
    """A white-gold glow around his whole figure, under him, at the opacity `keys` give."""
    def fx(pose, frame, t):
        v = level(keys, t)
        if v < 0.002:
            return frame
        if not hasattr(pose, 'haze'):
            pose.haze = pose.her.getchannel(3).filter(ImageFilter.GaussianBlur(14))
        halo = Image.new('RGBA', frame.size, colour)
        halo.putalpha(pose.haze.point(lambda p: round(p * strength * v)))
        return Image.alpha_composite(halo, frame)
    return fx


def ring_back(keys):
    """His halo's ring drawn back over him (over a drawing that hid it), at the opacity `keys` give."""
    def fx(pose, frame, t):
        v = level(keys, t)
        if v < 0.002 or pose.shards is None:
            return frame
        ring = pose.shards.ring
        if v < 0.998:
            ring = Image.merge('RGBa', [c.point(lambda p: round(p * v)) for c in ring.split()])
        return Image.alpha_composite(frame, ring.convert('RGBA'))
    return fx


def spiral_in(t0, t1, back0, back1):
    """The stones spiralling down into his palm between t0 and t1, and back out between back0 and
    back1: (how far out, how big, how solid, how bright their ring is) at t."""
    def move(t):
        if t < back0:
            u = ease((t - t0) / (t1 - t0))
            return 1 - u, 1 - 0.7 * u, 1 - ease((t - (t1 - 0.25)) / 0.25), 1 - ease((t - t0) / ((t1 - t0) * 0.7))
        u = ease((t - back0) / (back1 - back0))
        return u, 0.3 + 0.7 * u, ease((t - back0) / 0.3), ease((t - back0 - 0.1) / (back1 - back0 - 0.1))
    return move


# Timing sheets, by clip: a pose's own loop ('roar') and, for idle, his gestures ('idle-crush'),
# which the game slips in now and then between idle loops (host-clips.js).
# `tracks` are laid over his picture in order, each (drawing, keys) as in tutti-frutti-drawn.py
# (keys: (seconds, opacity), eased) or (drawing, opacity at t).
# `breath`: how far his chest and shoulders rise (a share of his height); a breath takes P.
# `lift` and `tilt`: more rise (a share of his height) and a lean (degrees) at t, from his soles.
# `stones`: how the stones above his palm move (spiral_in()); `swing`: how far (radians) the halo's
# shards sweep to and fro along it; `fx`: effects over him; `room`: canvas px above and below him;
# `side`: canvas px beside him, left and right, for what flies out past the drawings (SIDE each).
# `once`: a clip played once, not looped (his way into a pose, `{pose}-enter`, and out of it,
# `{pose}-leave`), of any length; `start`: the time of its first frame (a way in runs up to 0, so its
# last frame is the one before his loop's first, and every motion it shares with the loop leads on
# into it).
# Every idle clip holds the same light, smoke, cloth, stones and shards in step (IDLE), so a
# gesture can follow his loop, and the loop a gesture, on any whole P.
IDLE = [*fire(), pulse(4, P / 2, 0.85)]
SHEETS = {
    'idle': {
        'secs': 6.0,
        'breath': 0.006,
        'tracks': [
            *IDLE,
            swell(11, 6.0, 0.8),  # his mane drifts in its current, and back
        ],
    },
    'idle-crush': {  # the stones spiral into his palm, he crushes them in a burst of light, and they form again
        'secs': 3.0,
        'breath': 0.006,
        'stones': spiral_in(0.15, 0.95, 2.15, 2.95),
        'tracks': [
            *IDLE,
            # Cuts, two frames each (a dissolve shows two hands): closing through 24, 14 and 25 to
            # the fist (15), and opening back the same way.
            *drawn.steps((17 * F, 24), (19 * F, 14), (21 * F, 25), (23 * F, 15),
                         (47 * F, 25), (49 * F, 14), (51 * F, 24), (53 * F, None), blend=1),
        ],
        'fx': [glow('grip', (255, 240, 200), 1.02, 0.06, 0.7, 120)],
    },
    'idle-strike': {  # he lifts his sceptre and slams it down: his cracks and the star flare, a shockwave runs out
        'secs': 3.0,
        'breath': 0.006,
        'lift': lambda t: -0.004 * math.exp(-(t - 1.3) / 0.12) * math.cos(2 * math.pi * 6 * (t - 1.3)) * ease((3.0 - t) / 0.5) if t > 1.3 else 0.0,
        'tracks': [
            *IDLE,
            # Cuts (a sceptre 230 px apart would cross-fade double): up through 22, 16 and 23 to 17,
            # two frames each; held; then slammed down through them a frame each into the impact.
            *drawn.steps((6 * F, 22), (8 * F, 16), (10 * F, 23), (12 * F, 17),
                         (27 * F, 23), (28 * F, 16), (29 * F, 22), (30 * F, None), blend=1),
            (1, [(1.25, 0), (1.33, 1), (1.7, 1), (2.4, 0)]),
            (4, [(1.25, 0), (1.33, 1), (1.6, 1), (2.3, 0)]),
        ],
        'fx': [shockwave('foot', 1.3), glow('foot', (255, 236, 180), 1.3, 0.05, 0.45, 90, squash=0.5)],
        'room': (240, 23),
        'side': (SIDE + 40, SIDE),  # the shockwave runs out past the sceptre's foot
    },
    'idle-rage': {  # his mane flares, his cracks blaze white, he trembles, and it ebbs away
        'secs': 3.0,
        'breath': 0.006,
        'tilt': lambda t: 0.22 * held(t, 0.7, 2.2, 0.2, 0.4) * math.sin(2 * math.pi * 9 * t),
        'lift': lambda t: 0.0012 * held(t, 0.7, 2.2, 0.2, 0.4) * math.sin(2 * math.pi * 13 * t),
        'tracks': [
            *IDLE,
            (20, [(0.15, 0), (0.75, 1), (2.0, 1), (2.75, 0)]),
            (21, [(0.35, 0), (0.85, 1), (1.95, 1), (2.6, 0)]),
        ],
        'fx': [heat_haze([(0.35, 0), (0.85, 1), (1.95, 1), (2.6, 0)]), ring_back([(0.15, 0), (0.75, 1), (2.0, 1), (2.75, 0)])],
        'room': (130, 30),
    },
    # His aim (the aim pose, shown as the page's 'command'): idle's figure, the rest of him moving
    # as in idle, his arm raising the sceptre to aim its star at the stones.
    'command': {  # he holds his aim, the star beating twice in each P
        'secs': P,
        'breath': 0.006,
        'tracks': [*fire(), (AIM + 4, lambda t: 1.0)],
        'fx': [shine('star', STAR_LIGHT, 44, lambda t: 0.6 + 0.3 * math.cos(2 * math.pi * t / (P / 2)))],
    },
    'command-enter': {  # from standing, idle's very figure: his arm sweeps the sceptre up (aim-5, 1, 6, 2, 7, 3, 8, 4), light runs up it and the star flares
        'secs': 35 * F,
        'start': -35 * F,
        'once': True,
        'breath': 0.006,
        'tracks': [
            *fire(),
            # Six frames as idle while his figure comes in (the page's crossfade), then the drawings
            # cut in, as a cartoon does, two frames each: a dissolve shows two sceptres at once, and
            # here every frame of the swing would be one.
            *drawn.steps(*[((-30 + 2 * i) * F, AIM + n) for i, n in enumerate(SWING)], (1.0, None), blend=1),
        ],
        # The flare settles to where his loop's beat begins (0.9, at its height).
        'fx': [runs_up(('fist', 'star'), -13 * F, 6 * F, STAR_LIGHT, 26),
               shine('star', STAR_LIGHT, 44, [(-9 * F, 0), (-6 * F, 1.7), (-F, 0.9)])],
    },
    'command-leave': {  # back to standing: his arm brings the sceptre down (aim-4, 8, 3, 7, 2, 6, 1, 5), and he is idle's figure again
        'secs': 27 * F,
        'start': -27 * F,  # it ends where idle's loop begins, which follows it
        'once': True,
        'breath': 0.006,
        'tracks': [  # its first five frames are his aim held: the page fades it in over his loop on them (host-clips.js leave())
            *fire(),
            # Cut, as on the way in, two frames each, then eight frames of idle's figure.
            *drawn.steps((-28 * F, AIM + 4), *[((-23 + 2 * i) * F, AIM + n) for i, n in enumerate(SWING[-2::-1])], (-9 * F, None), blend=1),
        ],
        'fx': [shine('star', STAR_LIGHT, 44, [(-27 * F, 0.7), (-23 * F, 0)])],  # gone before the star moves: it stays where he aimed
    },
    'crush': {  # the light in his fist throbs with his grip, and rock bursts out of it again and again
        'secs': 6.0,
        'breath': 0.006,
        'tracks': [
            *fire(),
            swell(7, 6.0, 0.8),
            (8, lambda t: 0.9 * max(0.0, math.sin(2 * math.pi * t / (P / 2)))),
            (9, lambda t: 0.8 * max(0.0, -math.sin(2 * math.pi * t / (P / 2)))),
        ],
        'room': (110, 23),  # the rock flies up past his head
        'side': (SIDE, SIDE + 60),  # and out past his fist, as far as the canvas
    },
    'roar': {  # he holds his roar, his cracks and the star blazing in waves, the halo's shards sweeping to and fro
        'secs': 6.0,
        'breath': 0.006,
        'swing': 0.2,
        'tracks': [
            (1, [(1.1, 0), (1.45, 0.95), (2.1, 0.95), (2.7, 0), (4.1, 0), (4.45, 0.95), (5.1, 0.95), (5.7, 0)]),
            (2, [(0.35, 0), (0.75, 0.6), (1.05, 0.6), (1.3, 0), (3.35, 0), (3.75, 0.6), (4.05, 0.6), (4.3, 0)]),
            (10, [(1.2, 0), (1.45, 1), (1.9, 1), (2.5, 0), (4.2, 0), (4.45, 1), (4.9, 1), (5.5, 0)]),
            swell(7, P, 0.9),
        ],
    },
    'summon': {  # the eclipse turns in its swirl and its corona pulses; the ribbons of starlight spiral up around him
        'secs': 6.0,
        'breath': 0.006,
        'tracks': [
            *fire(),
            swell(7, 6.0, 0.8),
            ('corona', lambda t: ((1 - math.cos(2 * math.pi * t / (P / 2))) / 2) ** 1.5),
        ],
    },
    'waiting': {  # his fingers drum on the sceptre, the star glows lazily
        'secs': 6.0,
        'breath': 0.005,
        'tracks': [
            *fire(),
            swell(7, 6.0, 0.8),
            swell(11, 6.0, 0.75),
            *drawn.steps(*[(0.5 + 0.14 * i, (8, None, 9, None)[i % 4]) for i in range(8)], (1.62, None), blend=1),
            *drawn.steps(*[(3.5 + 0.14 * i, (8, None, 9, None)[i % 4]) for i in range(8)], (4.62, None), blend=1),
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


def joined(mask, seed, steps=10, px=8):
    """What of `mask` (0/255) joins `seed`: grown out from it `px` at a time, only over `mask`, so
    it follows a patch to its edge but never jumps a gap wider than `px` to another."""
    got = ImageChops.darker(seed, mask)
    for _ in range(steps):
        got = ImageChops.darker(grown(got, px), mask)
    return got


def stencil(im):
    """Where a stencil drawing is flat red."""
    r, g, b = im.split()
    return ImageChops.subtract(r, ImageChops.lighter(g, b)).point(lambda v: 255 if v > 110 else 0).filter(ImageFilter.MedianFilter(5))


def big_pieces(mask):
    """A stencil's mask without its small pieces (STENCIL_PIECE): hot cracks and glints read as red."""
    keep = Image.new('L', (mask.width // 4, mask.height // 4))
    for p in pieces(solid(mask.reduce(4), 100), STENCIL_PIECE):
        keep = ImageChops.lighter(keep, p)
    return ImageChops.darker(mask, grown(keep.resize(mask.size, Image.NEAREST), 6))


def dimmed(im, picture, where):
    """A drawing that dims the picture, taken only as that: the picture's own colours, as much
    darker as the drawing is, inside `where` (the tool can tint what it dims)."""
    a, b = picture.convert('L').convert('F'), im.convert('L').convert('F')
    k = ImageMath.lambda_eval(lambda m: m['min']((m['b'] + 8.0) / (m['a'] + 8.0), 1.0) * 255.0, a=a, b=b).convert('L')
    out = Image.merge('RGB', [ImageChops.multiply(c, k) for c in picture.split()])
    return Image.composite(out, im, where)


def lit_like(im, picture, where, r=40):
    """A drawing whose light is matched to the picture's inside `where`: each colour scaled by how
    much brighter the picture is around it (blurred by `r`, the eyes left out)."""
    eyes = solid(ImageChops.lighter(picture.convert('L'), im.convert('L')), 200).filter(ImageFilter.MaxFilter(9))
    zone = ImageChops.subtract(ImageChops.invert(grown(ImageChops.invert(where), 8)), eyes)
    bands = []
    for pc, dc in zip(picture.split(), im.split()):
        num = ImageChops.multiply(pc, zone).filter(ImageFilter.GaussianBlur(r)).convert('F')
        den = ImageChops.multiply(dc, zone).filter(ImageFilter.GaussianBlur(r)).convert('F')
        bands.append(ImageMath.lambda_eval(lambda m: m['d'] * m['min'](m['max']((m['n'] + 0.5) / (m['e'] + 0.5), 0.8), 1.4),
                                           d=dc.convert('F'), n=num, e=den).convert('L'))
    return Image.composite(Image.merge('RGB', bands), im, where)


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

    def drawn_on(self, frame, to, scale=1.0, spin=0.0, opacity=1.0):
        """Laid over `frame` (RGBA), its centre moved to `to`, scaled, turned (degrees) and faded."""
        if opacity <= 0.002:
            return
        ox, oy = self.at[0] - self.box[0], self.at[1] - self.box[1]
        if (to, scale, spin, opacity) == (self.at, 1.0, 0.0, 1.0):
            frame.alpha_composite(self.im, self.box[:2])
            return
        c, s = math.cos(math.radians(spin)) / scale, math.sin(math.radians(spin)) / scale
        m = 2 * max(self.im.size)
        x0, y0 = math.floor(to[0]) - m // 2, math.floor(to[1]) - m // 2
        tx, ty = to[0] - x0, to[1] - y0  # its new centre in the tile
        tile = self.im.transform((m, m), Image.AFFINE, (c, s, ox - c * tx - s * ty, -s, c, oy + s * tx - c * ty), resample=Image.BICUBIC)
        if opacity < 0.998:
            tile.putalpha(tile.getchannel(3).point(lambda v: round(v * opacity)))
        if x0 < 0 or y0 < 0:  # alpha_composite takes no place left of or above the frame
            tile = tile.crop((max(0, -x0), max(0, -y0), m, m))
            x0, y0 = max(0, x0), max(0, y0)
        if x0 >= frame.width or y0 >= frame.height:
            return
        tile = tile.crop((0, 0, min(tile.width, frame.width - x0), min(tile.height, frame.height - y0)))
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

    def drawn_on(self, frame, t, move=None, target=None):
        """The ring and the stones over `frame` (RGBA) at `t`. `move` (see spiral_in()) draws them
        in toward `target` and out again."""
        out, size, opacity, lit = move(t) if move else (1.0, 1.0, 1.0, 1.0)
        b = self.box
        ring = self.ring.crop(b)
        if t:
            glow = ImageChops.subtract(self._glow(t), self.glow0)  # brighter behind the stones now
            dim = ImageChops.subtract(self.glow0, self._glow(t))  # dimmer where they were
            keep = ImageChops.invert(dim.point(lambda v: round(v * 0.75)))
            more = glow.point(lambda v: round(v * 0.9))
            bands = [ImageChops.add(ImageChops.multiply(c, keep), ImageChops.multiply(ImageChops.multiply(c, keep), more)) for c in ring.split()]
            ring = Image.merge('RGBa', bands)
        if lit < 0.998:
            ring = Image.merge('RGBa', [c.point(lambda v: round(v * lit)) for c in ring.split()])
        if lit > 0.002:
            region = frame.crop(b)
            region.alpha_composite(ring.convert('RGBA'))
            frame.paste(region, b[:2])
        e = self.ellipse
        order = []
        for stone, start, spin in zip(self.stones, self.starts, self.spins):
            to = e.turn(stone.at, OMEGA * t)
            depth = (to[1] - stone.at[1]) / max(e.half_h, 1)  # lower on the ring is nearer
            if out < 0.999:
                to = (target[0] + (to[0] - target[0]) * out, target[1] + (to[1] - target[1]) * out)
            order.append((to[1], stone, to, (1 + 0.12 * depth) * size, spin(t)))
        for _, stone, to, scale, spin in sorted(order, key=lambda o: o[0]):  # the far ones first
            stone.drawn_on(frame, to, scale, spin, opacity)


class Lifted:
    """Floating pieces lifted off with a drawing that takes them away: each is where the drawing
    differs from the picture by far (STRONG), so a glow it redraws only a little stays put."""

    STRONG = 40

    def __init__(self, her, hard, changed, smallest, keep=lambda piece: True):
        lifted = Image.composite(her, Image.new('RGBa', her.size), grown(hard, 2).filter(ImageFilter.GaussianBlur(1)))
        core = solid(changed, self.STRONG).filter(ImageFilter.MedianFilter(3))
        self.sprites = []
        self.union = Image.new('L', her.size)  # where they were: the drawing shows what lies behind them there
        for piece in pieces(core.filter(ImageFilter.MinFilter(3)).filter(ImageFilter.MaxFilter(3)), smallest):
            if not keep(piece):
                continue
            mask = ImageChops.darker(grown(piece, 5), solid(lifted.getchannel(3), 0)).filter(ImageFilter.GaussianBlur(1.5))
            self.union = ImageChops.lighter(self.union, mask)
            self.sprites.append(Sprite(lifted, mask, centre(piece)))

    def behind(self, still, drawing):
        """What lies behind the pieces (RGBa): the haze around them filled in from around them (keyed
        off green, the drawing's haze comes out patchy), then the drawing's own over it."""
        box = self.union.getbbox()
        box = (max(0, box[0] - 80), max(0, box[1] - 80), min(W, box[2] + 80), min(H, box[3] + 80))
        haze = filled(still.crop(box), self.union.crop(box)).convert('RGBA')
        haze.alpha_composite(despilled(drawing).crop(box).convert('RGBA'))
        out = Image.new('RGBa', still.size)
        out.paste(haze.convert('RGBa'), box[:2])
        return out


class Shards(Lifted):
    """The shards on his halo: they drift along the ring, bob and turn, and in a roar sweep along it."""

    def __init__(self, her, hard, changed):
        super().__init__(her, hard, changed, 150)
        self.shards = self.sprites
        self.ellipse = Ellipse([s.at for s in self.shards]) if len(self.shards) >= 5 else None
        rng = random.Random(88)
        self.moves = [(wobble(rng, 0.05), wobble(rng, 5.0), wobble(rng, 9.0)) for _ in self.shards]
        self.ring = None

    def find_ring(self, rest):
        """The halo's ring of light (RGBa), from `rest` (his still without the shards): the light
        along the ellipse through the shards."""
        if not self.ellipse:
            return
        box = self.union.getbbox()
        box = (max(0, box[0] - 60), max(0, box[1] - 60), min(W, box[2] + 60), min(H, box[3] + 60))
        r, (cx, cy) = self.ellipse.root, self.ellipse.c
        band = Image.new('L', (box[2] - box[0], box[3] - box[1]))
        band.putdata([255 if abs(math.hypot(r[0][0] * (x - cx) + r[0][1] * (y - cy), r[1][0] * (x - cx) + r[1][1] * (y - cy)) - 1) < 0.1 else 0
                      for y in range(box[1], box[3]) for x in range(box[0], box[2])])
        light = solid(rest.crop(box).convert('RGBA').convert('RGB').convert('L'), 110)
        mask = ImageChops.darker(band, light).filter(ImageFilter.GaussianBlur(1.2))
        self.ring = Image.new('RGBa', rest.size)
        self.ring.paste(Image.composite(rest.crop(box), Image.new('RGBa', mask.size), mask), box[:2])

    def drawn_on(self, frame, t, swing=0.0):
        """Over `frame` at `t`; `swing`: radians they sweep to and fro along the ring, twice every P,
        besides drifting."""
        e = self.ellipse
        for shard, (along, bob, spin) in zip(self.shards, self.moves):
            x, y = e.turn(shard.at, along(t) + swing * math.sin(2 * OMEGA * t)) if e else shard.at
            shard.drawn_on(frame, (x, y + bob(t)), 1.0, spin(t) * (1 + 3 * swing))


class Fragments(Lifted):
    """The rock bursting out of his fist (crush), lifted off with the drawing that takes it away:
    each piece flies out from the fist along the line it lies on, tumbling, fades, and bursts out
    again once every P, each at its own moment; at each whole P it is back where it was."""

    def __init__(self, her, hard, changed, fist):
        lum = her.convert('RGBA').convert('RGB').convert('L')
        rock = lambda piece: ImageStat.Stat(lum, piece).mean[0] < 150  # noqa: E731  (not the light around the fist)
        super().__init__(her, hard, changed, 60, rock)
        self.fist = fist
        rng = random.Random(99)
        self.moves = []
        for s in self.sprites:
            start = rng.uniform(0.3, 0.55)  # its place in the burst at each whole P
            self.moves.append((start, 0.75 / start, rng.uniform(-140, 140)))

    def drawn_on(self, frame, t):
        fx, fy = self.fist
        for piece, (start, span, turn) in zip(self.sprites, self.moves):
            ph = (t / P + start) % 1
            out = 1 + (ph - start) * span  # how far out, as a share of where it was: 0.25 at the fist's edge
            fade = min(1.0, ph / 0.12, (1 - ph) / 0.22)
            x, y = fx + (piece.at[0] - fx) * out, fy + (piece.at[1] - fy) * out
            piece.drawn_on(frame, (x, y), 0.55 + 0.45 * min(1.0, out), turn * (ph - start), fade)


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


def swirl(centre_, squash, still_r):
    """A swirl's field (seen at a slant: its height is `squash` of its width): waves running round
    its centre, sweeping it along itself, none within `still_r` (its disc)."""
    cx, cy = centre_

    def field(x, y, t):
        dx, dy = x - cx, (y - cy) / squash
        r = math.hypot(dx, dy)
        if r < 1:
            return 0.0, 0.0
        th = math.atan2(dy, dx)
        p = 2 * th - 2 * math.pi * r / 300
        a = 9.0 * min(1.0, max(0.0, (r - still_r) / 70))
        across = a * (math.sin(p + OMEGA * t) - math.sin(p))
        return -across * math.sin(th), across * math.cos(th) * squash

    return field


def rising(top, bottom):
    """The ribbons' field: waves running up them, swaying them across and lifting them a little."""
    k = 2 * math.pi / 260

    def field(x, y, t):
        v = min(1.0, max(0.0, (y - top) / max(bottom - top, 1)))
        p = k * y + 0.004 * x
        dx = 5.0 * (math.sin(p + 2 * OMEGA * t) - math.sin(p))
        dy = -2.5 * (math.cos(p + 2 * OMEGA * t) - math.cos(p))
        return dx * (0.5 + 0.5 * v), dy

    return field


class Eclipse:
    """Summon's eclipse, found with the drawing that takes it away: it stays where it is and swirls in
    place (its disc still), and its corona brightens as much as the drawing that brightens it (as a
    light: keyed off green, that drawing's glow comes out ringed in black)."""

    def __init__(self, her, changed, figure, brighter=None, picture=None):
        part = solid(changed, 40).filter(ImageFilter.MedianFilter(5))
        part = pieces(part.filter(ImageFilter.MaxFilter(9)).filter(ImageFilter.MinFilter(9)).reduce(4), 200)
        whole = Image.new('L', (W // 4, H // 4))
        for p in part:
            whole = ImageChops.lighter(whole, p)
        whole = whole.resize((W, H), Image.NEAREST)
        lum = her.convert('RGBA').convert('RGB').convert('L')
        disc = pieces(ImageChops.darker(solid(ImageChops.invert(lum), 215), whole).filter(ImageFilter.MinFilter(5)), 2000)
        self.disc = centre(disc[0]) if disc else centre(whole)
        r_disc = math.sqrt(ImageStat.Stat(disc[0]).sum[0] / 255 / math.pi) if disc else 40
        box = whole.getbbox()
        squash = (box[3] - box[1]) / max(box[2] - box[0], 1)
        self.part = whole
        self.flow = Flow(flow_weight(whole, figure, Image.new('L', (W, H)), reach=(0, 1)), 12, swirl(self.disc, squash, r_disc + 10))
        self.boost = None
        if brighter is not None:
            # How much brighter the drawing makes each pixel (the still's own light, times 1 to 2.6).
            a, b = picture.convert('L'), brighter.convert('L')
            gain = ImageMath.lambda_eval(lambda m: m['min'](m['max']((m['b'] + 8.0) / (m['a'] + 8.0) - 1.0, 0.0), 1.6) * 159.0,
                                         a=a.convert('F'), b=b.convert('F')).convert('L')
            self.boost = ImageChops.darker(gain.filter(ImageFilter.GaussianBlur(2)), whole.filter(ImageFilter.GaussianBlur(4)))
            self.box = self.boost.getbbox()

    def apply(self, frame, t, brighter):
        """The corona brightened by `brighter` (0-1), then the swirl, on `frame` (RGBa)."""
        if self.boost is not None and brighter > 0.002:
            b = self.box
            region = frame.crop(b)
            k = self.boost.crop(b).point(lambda v: round(v * brighter))  # 0-255: up to 1.6 times more light
            *rgb, a = region.split()
            more = [ImageChops.darker(ImageChops.add(c, ImageMath.lambda_eval(lambda m: m['c'] * m['k'] / 159.0, c=c.convert('F'), k=k.convert('F')).convert('L')), a)
                    for c in rgb]
            frame.paste(Image.merge('RGBa', (*more, a)), b[:2])
        self.flow.apply(frame, t)


class Ribbons:
    """Summon's ribbons of starlight (shown by a stencil): they sway, and light runs up them."""

    def __init__(self, her, mask):
        box = mask.getbbox()
        self.box = box
        soft = mask.filter(ImageFilter.GaussianBlur(2))
        self.layer = Image.composite(her, Image.new('RGBa', her.size), soft).crop(box)
        self.height = box[3] - box[1]
        weight = grown(mask, 6).filter(ImageFilter.GaussianBlur(4)).reduce(4).point(lambda v: round(v * 0.8))
        self.flow = Flow(weight, 10, rising(box[1], box[3]))
        rows = Image.new('L', (1, self.height))
        rows.putdata([round(255 * y / max(self.height - 1, 1)) for y in range(self.height)])
        self.rows = rows.resize((box[2] - box[0], self.height))  # 0 at the top, 255 at the bottom

    def apply(self, frame, t):
        self.flow.apply(frame, t)
        every = P / 2
        u = (t % every) / every
        k = math.sin(math.pi * u) ** 2  # each run of light swells and fades: none at a whole P
        if k < 0.01:
            return
        s = 1.15 - 1.3 * u  # where it is, from below the bottom (1) to above the top (0)
        lut = [round(255 * 0.9 * k * max(0.0, 1 - abs(v / 255 - s) / 0.2) ** 1.5) for v in range(256)]
        band = self.rows.point(lut)
        light = Image.merge('RGBa', [ImageChops.multiply(c, band) for c in self.layer.split()])
        b = self.box
        frame.paste(ImageChops.add(frame.crop(b), light), b[:2])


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
        self.page = PAGE_POSE.get(pose, pose)  # the page's pose whose figure plays its clips
        on = DRAWN_ON.get(pose)
        picture = Image.open(PICTURES / f'titan-{pose}.png').convert('RGB')
        still = dusted(Image.open(ART / 'round1' / f'char-titan-{on or pose}.png'))
        self.still = still
        # A point (x, y) of the still is at (left + c * x, top + cy * y) on the canvas.
        self.c = self.cy = W / still.width
        self.left, self.top = 0, H - pictures.BOTTOM - round(still.height * self.c)
        base = Image.new('RGBA', (W, H))
        base.paste(resized(still, (W, round(still.height * self.c))), (0, self.top))
        self.place = None
        if on:  # the other's picture made smaller, as on this one's picture (on_aim())
            scale, x, y = self.place = pictures.aim_place(Image.open(PICTURES / f'titan-{on}.png'))
            size = (round(W * scale), round(H * scale))
            small = Image.new('RGBA', (W, H))
            small.paste(resized(base, size), (x, y))
            base = small
            self.c, self.cy = self.c * size[0] / W, self.cy * size[1] / H
            self.left, self.top = x, y + self.top * size[1] / H
        self.her = base.convert('RGBa')
        figure = solid(base.getchannel(3), 24)
        self.box = figure.filter(ImageFilter.MinFilter(5)).getbbox()
        bg = video.backdrop(picture, self.box[1])

        roles = ROLES[pose]
        lifts, stencils, swirls, lights, treat = (roles.get(k, {}) for k in ('lifts', 'stencils', 'swirls', 'lights', 'treat'))
        keep_changed = set(lifts) | set(swirls) | {roles['eyes']} | {n for n, _ in roles.get('points', {}).values()}
        paths = drawing_paths(pose)
        missing = sorted(set(needs) - set(paths))
        if missing:
            raise FileNotFoundError(f'titan-{pose}: no drawing {", ".join(map(str, missing))}')
        self.cels, self.masks, self.changed, self.lights, faults = {}, {}, {}, {}, []
        area = (self.box[2] - self.box[0]) * (self.box[3] - self.box[1])
        for n in sorted(needs):
            drawing = Image.open(paths[n]).convert('RGB')
            if self.place and n < AIM:  # the other pose's, made smaller as its picture is
                drawing = pictures.on_aim(drawing, self.place)
            im, (s, d) = drawn.aligned(drawing, picture, self.box, bg)
            if n in stencils:
                self.masks[stencils[n]] = big_pieces(ImageChops.darker(stencil(im), figure))
                print(f'  {paths[n].name}: the {stencils[n]}, {ImageStat.Stat(self.masks[stencils[n]]).sum[0] / 255 / area:.1%} of his box')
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
            if n in keep_changed:
                self.changed[n] = changed
            if n in lights:
                self.lights[lights[n]] = im
                continue
            if n in swirls:  # it only shows where the thing is
                continue
            if treat.get(n) == 'dim':
                im = dimmed(im, picture, hard)
            elif treat.get(n) == 'light':
                im = lit_like(im, picture, hard)
            self.cels[n] = [im, video.matte(im, bg, 'green').convert('RGBa'), hard, soft]
        for f in faults:
            print(f'  ! {f}')

        # Places on him, from the drawings: the centre of his face, a fingertip, a fist, a foot.
        self.points = {'eyes': centre(solid(self.changed[roles['eyes']], 90))} if roles['eyes'] in self.changed else {}
        for name, (n, how) in roles.get('points', {}).items():
            if n not in self.changed:
                continue
            if how == 'foot':
                hard = self.cels[n][2]
                b = hard.getbbox()
                x, y = centre(hard.crop((b[0], b[3] - 30, b[2], b[3])))
                self.points[name] = (b[0] + x, b[3] - 30 + y)
            else:
                self.points[name] = centre(solid(self.changed[n], how))
        self.points.update(roles.get('marks', {}))

        # His still with the floating things taken off, for good: the stones' whole patch from
        # drawing 7 (the ring and the haze there are drawn back over it from the still, see Stones),
        # but only the shards (and crush's rock) themselves from theirs, so the haze around them
        # stays the still's own (keyed off the green, a soft haze comes out patchy and lime).
        self.stones = self.shards = self.fragments = self.eclipse = self.ribbons = None
        rest = self.her
        lifted = Image.new('L', (W, H))
        for n, what in lifts.items():
            if n not in self.cels:
                continue
            _, cel, hard, soft = self.cels[n]
            if what == 'stones':
                self.stones = Stones(self.her, hard)
                rest = Image.composite(cel, rest, soft)
                lifted = ImageChops.lighter(lifted, grown(hard, drawn.GROW + drawn.FEATHER + 2))
            elif what == 'shards':
                self.shards = Shards(self.her, hard, self.changed[n])
                rest = Image.composite(self.shards.behind(rest, cel), rest, self.shards.union)
                lifted = ImageChops.lighter(lifted, grown(hard, drawn.GROW + drawn.FEATHER + 2))
            elif what == 'fragments':
                self.fragments = Fragments(self.her, hard, self.changed[n], self.points['fist'])
                rest = Image.composite(self.fragments.behind(rest, cel), rest, self.fragments.union)
                lifted = ImageChops.lighter(lifted, grown(solid(self.fragments.union, 8), 8))
        self.rest = rest
        if self.shards:
            self.shards.find_ring(rest)
        for n, what in swirls.items():
            if what == 'eclipse' and n in self.changed:
                self.eclipse = Eclipse(self.her, self.changed[n], figure, self.lights.get('corona'), picture)
        # The other drawings keep off what floats: they would paint it back where it was. One that
        # changes the floating things' place too has it filled in from itself around it ('fill').
        # The hazy ones lie over his still's own haze (where it is see-through, away from what is
        # solid, whose soft edges would stay behind as an outline), not in place of it.
        a = self.her.getchannel(3)
        thin = a.point(lambda v: 255 if v <= 170 else 0 if v >= 220 else round(255 * (220 - v) / 50))
        away = ImageChops.invert(grown(solid(a, 220), 6)).filter(ImageFilter.GaussianBlur(1.5))
        haze = Image.composite(self.rest, Image.new('RGBa', (W, H)), ImageChops.multiply(thin, away)).convert('RGBA')  # what floats, lifted off
        inside = None
        # A pose drawn on another's picture: the other's drawings keep off all its own change (moves).
        moves = roles.get('moves', set())
        moved = Image.new('L', (W, H))
        keep_off = None
        face = None
        for n in sorted(self.cels, key=lambda n: n not in moves):  # its own first
            cel = self.cels[n]
            if n in lifts:
                continue
            box = cel[3].getbbox()
            if box and n in roles.get('hazy', ()):
                cel[1].paste(Image.alpha_composite(haze.crop(box), cel[1].crop(box).convert('RGBA')).convert('RGBa'), box[:2])
            if treat.get(n) == 'clear':  # too faint to count as changed, the still's rim around a limb moved away would stay as a ghost
                bare = solid(ImageChops.invert(cel[1].getchannel(3)), 240)  # the drawing shows only background there
                alone = bare.filter(ImageFilter.BoxBlur(5)).point(lambda v: 255 if v > 232 else 0)  # specks the tool left in the background
                cel[1] = Image.composite(Image.new('RGBa', (W, H)), cel[1], alone)
                bare = ImageChops.lighter(bare, alone)
                gone = ImageChops.darker(ImageChops.darker(solid(cel[3], 128), bare), solid(a, 8))
                cel[3] = ImageChops.lighter(cel[3], ImageChops.darker(grown(gone, 24), bare).filter(ImageFilter.GaussianBlur(2)))
            if treat.get(n) == 'fill':
                closed = ImageChops.invert(grown(ImageChops.invert(grown(solid(cel[3], 8), 24)), 24))
                holes = ImageChops.darker(lifted, closed)
                box = holes.getbbox()
                if box:
                    box = (max(0, box[0] - 60), max(0, box[1] - 60), min(W, box[2] + 60), min(H, box[3] + 60))
                    cel[1].paste(filled(cel[1].crop(box), holes.crop(box)), box[:2])
                cel[3] = ImageChops.lighter(ImageChops.darker(cel[3], ImageChops.invert(lifted)), holes.filter(ImageFilter.GaussianBlur(2)))
            else:
                cel[3] = ImageChops.darker(cel[3], ImageChops.invert(lifted))
            if treat.get(n) == 'inside':
                if inside is None:
                    inside = ImageChops.invert(grown(ImageChops.invert(solid(self.her.getchannel(3), 200)), 3)).filter(ImageFilter.GaussianBlur(1.5))
                cel[3] = ImageChops.darker(cel[3], inside)
            if n in roles.get('faceless', ()) or n in roles.get('head_turns', ()):
                if face is None:
                    face = grown(solid(self.changed[roles['eyes']], 90), 22)
                head = grown(joined(solid(cel[3], 8), face), 6) if n in roles.get('head_turns', ()) else face
                cel[3] = ImageChops.darker(cel[3], ImageChops.invert(head.filter(ImageFilter.GaussianBlur(6))))
            if n in moves:
                moved = ImageChops.lighter(moved, cel[3])
            elif moves:
                if keep_off is None:
                    keep_off = ImageChops.invert(grown(solid(moved, 8), 4)).filter(ImageFilter.GaussianBlur(2))
                cel[3] = ImageChops.darker(cel[3], keep_off)
            cel.append(cel[3].getbbox())
        self.moved = moved

        self.flows = []
        if moves:  # his smoke and cloth hold still where a drawing of its own moves part of him, nor do their stars twinkle there
            held = grown(solid(moved, 8), 6)
            lifted = ImageChops.lighter(lifted, held)
            for part, mask in self.masks.items():
                self.masks[part] = ImageChops.darker(mask, ImageChops.invert(held))
        if 'mane' in self.masks:
            head = self.points['eyes']
            self.mane = flow_weight(self.masks['mane'], figure, lifted, face=head)
            self.flows.append(Flow(self.mane, 12, smoke(head)))
        if 'cloak' in self.masks:
            cbox = self.masks['cloak'].getbbox()
            self.cloak = flow_weight(self.masks['cloak'], figure, lifted, reach=(cbox[1] + 60, cbox[3]))
            self.flows.append(Flow(self.cloak, 14, cloth(cbox[1] + 60, cbox[3])))
        if 'ribbons' in self.masks:
            self.ribbons = Ribbons(self.her, self.masks['ribbons'])
        twinkling = [(self.masks[p], k, colour) for p, k, colour in (('mane', 22, (255, 240, 205)), ('cloak', 40, (215, 228, 255))) if p in self.masks]
        self.twinkles = Twinkles(self.her, twinkling, random.Random(5))
        print(f'  points: {", ".join(f"{k} ({x:.0f}, {y:.0f})" for k, (x, y) in self.points.items())}')
        if 'still' in roles:
            self.made_still(still, roles['still'], on)
        if parts_sheet:
            self.parts_sheet()

    def made_still(self, under, n, on):
        """His still for the page, made/char-titan-{pose}.png: `under`, the other pose's still, at its
        own size on a canvas AIM_ROOM px wider at the left for the sceptre, with drawing n laid over
        it where it changes him (made bigger to that size). The PNG notes where the other's still
        lies in it ('drawn-on': pose, x, y) for process-stones-of-the-titan.py, which places it on
        that one's. From here on the still is this one (the clips' boxes are on it)."""
        size = (under.width + AIM_ROOM, under.height)
        self.left -= self.c * AIM_ROOM
        to_canvas = (self.c, 0, self.left, 0, self.cy, self.top)
        _, cel, _, soft, _ = self.cels[n]
        out = Image.new('RGBa', size)
        out.paste(under.convert('RGBa'), (AIM_ROOM, 0))
        out = Image.composite(cel.transform(size, Image.AFFINE, to_canvas, resample=Image.BICUBIC), out,
                              soft.transform(size, Image.AFFINE, to_canvas, resample=Image.BICUBIC))
        out = dusted(out.convert('RGBA'))
        info = PngInfo()
        info.add_text('drawn-on', f'{on} {AIM_ROOM} 0')
        MADE.mkdir(parents=True, exist_ok=True)
        out.save(MADE / f'char-titan-{self.pose}.png', pnginfo=info)
        self.still = out
        print(f'  {(MADE / f"char-titan-{self.pose}.png").relative_to(REPO)}: {size[0]} x {size[1]}; its points: '
              + ', '.join(f'{k} ({(x - self.left) / self.c:.0f}, {(y - self.top) / self.cy:.0f})' for k, (x, y) in self.points.items()))

    def frame(self, sheet, t):
        """His frame at `t` s on the canvas (RGBA)."""
        frame = self.rest.copy()
        levels = {}
        for track in sheet['tracks']:
            n, v = track[0], level(track[1], t)
            if isinstance(n, str):  # a light, not a drawing laid over him
                levels[n] = v
                continue
            if n not in self.cels or v <= 0.002:
                continue
            _, cel, _, soft, box = self.cels[n]
            if not box:
                continue
            mask = soft.crop(box)
            if v < 0.998:
                mask = mask.point(lambda p, v=v: round(p * v))
            frame.paste(Image.composite(cel.crop(box), frame.crop(box), mask), box[:2])
        if self.eclipse:
            self.eclipse.apply(frame, t, levels.get('corona', 0.0))
        self.twinkles.add_to(frame, t)
        for flow in self.flows:
            flow.apply(frame, t)
        if self.ribbons:
            self.ribbons.apply(frame, t)
        frame = frame.convert('RGBA')
        if self.stones:
            self.stones.drawn_on(frame, t, sheet.get('stones'), self.points.get('grip'))
        if self.shards:
            self.shards.drawn_on(frame, t, sheet.get('swing', 0.0))
        if self.fragments:
            self.fragments.drawn_on(frame, t)
        for fx in sheet.get('fx', []):
            frame = fx(self, frame, t)
        h = self.box[3] - self.box[1]
        lift = h * (sheet.get('breath', 0) * (1 - math.cos(2 * math.pi * t / P)) / 2 + sheet.get('lift', lambda _: 0.0)(t))
        tilt = sheet.get('tilt', lambda _: 0.0)(t)
        if abs(lift) > 0.01 or abs(tilt) > 0.001:
            soles = ((self.box[0] + self.box[2]) / 2, self.box[3])
            frame = drawn.warped(frame.convert('RGBa'), drawn.body(soles, h, lift, tilt), (0, 0, 0, 0)).convert('RGBA')
        return frame

    def parts_sheet(self):
        """video-out/titan-{pose}-parts.png: the stones (and the ring filled), the shards (and their
        ring), crush's rock, then where the smoke, the cloth, the eclipse and the ribbons move, the
        stars and the points found on him."""
        tiles = []
        on = lambda im: Image.alpha_composite(Image.new('RGBA', im.size, (40, 40, 48, 255)), im)  # noqa: E731
        if self.stones:
            b = self.stones.box
            ring = on(self.stones.ring.crop(b).convert('RGBA'))
            stones = Image.new('RGBA', (W, H))
            for s in self.stones.stones:
                s.drawn_on(stones, s.at)
            tiles += [ring, on(stones.crop(b))]
        for lifted in (self.shards, self.fragments):
            if lifted:
                sh = Image.new('RGBA', (W, H))
                for s in lifted.sprites:
                    s.drawn_on(sh, s.at)
                if lifted is self.shards and self.shards.ring:
                    sh = Image.alpha_composite(self.shards.ring.convert('RGBA'), sh)
                b = sh.getbbox()
                if b:
                    tiles.append(on(sh.crop(b)))
        look = on(self.her.convert('RGBA'))
        weights = [(getattr(self, name), (255, 60, 40)) for name in ('mane', 'cloak') if hasattr(self, name)]
        if self.eclipse:
            weights.append((self.eclipse.part.reduce(4), (60, 140, 255)))
        if self.ribbons:
            weights.append((self.masks['ribbons'].reduce(4), (255, 0, 255)))
        for w, colour in weights:
            tint = Image.new('RGBA', (W, H), (*colour, 0))
            tint.putalpha(w.resize((W, H)).point(lambda v: round(v * 0.8)))
            look = Image.alpha_composite(look, tint)
        d = ImageDraw.Draw(look)
        for (x, y), *_ in self.twinkles.stars:
            d.ellipse((x - 6, y - 6, x + 6, y + 6), outline=(80, 255, 255, 255), width=2)
        for x, y in self.points.values():
            d.line((x - 14, y, x + 14, y), fill=(255, 0, 255, 255), width=3)
            d.line((x, y - 14, x, y + 14), fill=(255, 0, 255, 255), width=3)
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
    secs, once, start = sheet['secs'], sheet.get('once', False), sheet.get('start', 0.0)
    if not once and abs(secs / P - round(secs / P)) > 1e-6:
        raise ValueError(f'{name}: {secs} s is not a whole number of {P} s')
    served = Image.open(PUBLIC / 'host' / f'titan-{pose.page}.webp')
    sx0, sy0, sx1, sy1 = pose.still.getchannel(3).getbbox()
    if abs(served.width / served.height - (sx1 - sx0) / (sy1 - sy0)) > 0.005:
        print(f'  ! host/titan-{pose.page}.webp is not his still yet: run process-stones-of-the-titan.py --only-host, then this again')
    q = served.height / (sy1 - sy0)  # served px per still px
    k = q * scale / pose.c  # clip px per canvas px
    # Canvas px above and below him for what rises, floats and billows, and room for any drawing
    # of the clip that reaches past him (a sceptre raised, a mane flared); at the sides, as far as
    # he or a drawing reaches, and SIDE more.
    above, below = sheet.get('room', (70, 23))
    left, right = sheet.get('side', (SIDE, SIDE))
    boxes = [pose.cels[track[0]][4] for track in sheet['tracks'] if track[0] in pose.cels and pose.cels[track[0]][4]]
    crop = (max(0, min([pose.box[0]] + [b[0] for b in boxes]) - left), max(0, min([pose.box[1] - above] + [b[1] - 30 for b in boxes])),
            min(W, max([pose.box[2]] + [b[2] for b in boxes]) + right), min(H, max([pose.box[3] + below] + [b[3] + 10 for b in boxes])))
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
        t = start + i * F
        frame = pose.frame(sheet, t)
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
            print(f'  {name}: {i * F:.0f} s', end='\r', flush=True)
    enc.stdin.close()
    if lossless:
        lossless.stdin.close()
        lossless.wait()
    if enc.wait():
        sys.exit(f'{name}: ffmpeg failed to encode')
    if reach[1] <= crop[1] + 1 or reach[3] >= crop[3] - 1 or (reach[0] <= crop[0] + 1 and crop[0] > 0) or (reach[2] >= crop[2] - 1 and crop[2] < W):
        print(f'  ! {name}: he reaches past the clip\'s box ({reach} beyond {crop}): give it more room')
    if reach[0] <= 0 or reach[2] >= W:
        print(f'  ! {name}: he reaches past the canvas ({reach})')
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
    ends = f'last against the still {video.difference(last.crop(pose.box), pose.her.convert("RGBA").crop(pose.box)):.2f}' if once else f'last against first {d_loop:.2f}'
    print(f'{name}: {count} frames ({secs:g} s), {ow}x{oh}, {size / 1024:.0f} KB; first frame against the still {d_start:.2f}, {ends}')
    # Its box on the still (in fractions of the still's own box, which the page lays out).
    to_still = lambda x, y: ((x - pose.left) / pose.c, (y - pose.top) / pose.cy)  # noqa: E731
    (bx0, by0), (bx1, by1) = to_still(crop[0] - PAD / kx, crop[1] - PAD / ky), to_still(crop[0] + (ow - PAD) / kx, crop[1] + (oh - PAD) / ky)
    return {'src': f'clips/{name}.webm', 'x': round((bx0 - sx0) / (sx1 - sx0), 4), 'y': round((by0 - sy0) / (sy1 - sy0), 4),
            'w': round((bx1 - bx0) / (sx1 - sx0), 4), 'h': round((by1 - by0) / (sy1 - sy0), 4), 'secs': round(count / FPS, 3), 'loop': not once}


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
        by_pose.setdefault(CLIP_POSE.get(clip.split('-')[0], clip.split('-')[0]), []).append(clip)
    for pose_name, clips in by_pose.items():
        have = set(drawing_paths(pose_name))
        for clip in list(clips):
            waiting = sorted({track[0] for track in SHEETS[clip]['tracks'] if isinstance(track[0], int)} - have)
            if waiting and clip != PAGE_POSE.get(pose_name, pose_name):
                print(f'titan-{clip}: waiting for drawing {", ".join(map(str, waiting))}')
                clips.remove(clip)
        if not clips:
            continue
        needs = {track[0] for c in clips for track in SHEETS[c]['tracks'] if isinstance(track[0], int)} | role_drawings(pose_name)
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
