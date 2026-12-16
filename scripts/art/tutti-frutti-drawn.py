"""Tutti Frutti's girls drawn frame by frame, like a cartoon (docs/art/tutti-frutti-frame-prompts.md).

    python -I scripts/art/tutti-frutti-drawn.py [--scale 0.8] [--crf 35] [--force] [--keep] [name ...]

Reads each pose's picture, storage/app/art/tutti-frutti/video-in/{girl}-{role}.png (the held
drawing, on her key colour), and the drawings made from it, frames/{girl}-{role}-{n}.png. A pose
has its own clip ({girl}-{role}) and may have gestures ({girl}-{role}-{move}, e.g. bella-idle-wink),
each a timing sheet (SHEETS) over the same drawings. Writes drawn/{name}.mkv, a lossless clip with
transparency (FFV1), and hands it to tutti-frutti-video.py, which encodes it for the game
(public/images/tutti-frutti/clips/, clips.json), then deletes it (about 100 MB a pose) unless
--keep. Names are clips (bella-idle-wink) or poses (bella-idle: all its clips). With none it does
every clip whose drawings are in and that is missing or older than its picture or drawings; a
gesture waits until all its drawings are in.

Per drawing:
- lined up with the picture: an image tool may hand it back at another size, or shifted or scaled
  a little, so the best of a small search over shift and scale is taken (none when it already fits,
  or keeps more than IN_PLACE of her exact to the pixel: edited in place);
- cut to what changed: where it differs from the picture by more than DIFF levels, specks dropped,
  and on from there through every touching pixel that differs by more than EDGE, to where the
  tool's edit fades back into the picture; then grown by GROW px and feathered, so the cut's edge
  lies where the two agree and leaves no seam. (A tool that redraws her legs a shade lighter blends
  them back into the picture at her ankles: cut at DIFF alone, the lighter leg would stop at a
  visible line above them, and a patch of it that happens to lie close to the picture would leave
  a hole.) The rest of her is always the picture itself, so her body never flickers between drawings;
- a drawing whose unchanged part still differs from the picture (more than DRIFT on average) is
  reported: the tool redrew all of her, and its cut would show a seam;
- keyed on its own (tutti-frutti-video.py's matte), while its edges are crisp: the drawings are
  blended with real transparency, since a fabric half dissolved over the key colour would mix
  with it into a colour no keyer can take back out.
Per pose, a timing sheet (SHEETS) lays the drawings over the picture by time, like a cartoon's
exposure sheet: a drawing snaps in (a blink) or dissolves in and out (a smile), several at once
where they don't overlap, and her whole picture moves: she breathes (her head and shoulders rise
while her legs stay planted; less deep where a hand held high would rise out of the picture) and
sways a little from her soles. Every clip starts and ends on
the picture, so it loops and swaps with the still without a jump. Breath and sway fit any length,
so one clip can follow another: a clip breathes as many times as fit, each breath ending still,
and sways once from side to side, through the middle at the same speed as every other clip
(less far in a shorter one), so the game can follow her idle with a gesture and the gesture with
her idle and nothing jolts.
video-out/{girl}-{role}-cels.png shows each drawing's cut. Pillow, and ffmpeg (as tutti-frutti-video.py).
"""

import importlib.util
import math
import subprocess
import sys
from pathlib import Path

from PIL import Image, ImageChops, ImageFilter, ImageMath, ImageStat


def _load(name, file):
    spec = importlib.util.spec_from_file_location(name, Path(__file__).resolve().parent / file)
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return module


video = _load('video', 'tutti-frutti-video.py')
frames = video.frames

ART = video.ART
PICTURES = ART / 'video-in'
DRAWINGS = ART / 'frames'
DRAWN = ART / 'drawn'

FPS = 24
F = 1 / FPS  # one frame, in seconds
DIFF = 10  # levels (0-255, the most of R, G, B) past which a pixel of a drawing counts as changed
EDGE = 2  # levels past which a pixel touching a change still belongs to it (the tools leave the rest exact)
GROW, FEATHER = 4, 3  # px the cut grows by, then the softness of its edge
DRIFT = 3.0  # mean levels over the rest of her past which a drawing is reported as redrawn
IN_PLACE = 0.02  # the share of her a drawing keeps exact to the pixel past which it is taken as edited in place
CRF = 35  # the clip's VP9 quality (tutti-frutti-video.py uses 30): a third smaller than 30, the same to the eye


def on_frame(t):
    return round(t * FPS) * F


def blink(at):
    """A blink at `at` s (on the nearest frame): half closed (drawing 1) for a frame, shut (2) for three, half for two."""
    at = on_frame(at)
    return [(1, [(at, 0), (at, 1), (at + F, 1), (at + F, 0), (at + 4 * F, 0), (at + 4 * F, 1), (at + 6 * F, 1), (at + 6 * F, 0)]),
            (2, [(at + F, 0), (at + F, 1), (at + 4 * F, 1), (at + 4 * F, 0)])]


def steps(*seq, blend=2):
    """Drawings one after another, as a cartoon times them: each (seconds, drawing) holds from its
    time to the next one's, and (seconds, None) shows what lies beneath (the picture, or a track
    laid before these). A drawing comes in over `blend` frames on top of the one before, which goes
    once it is covered; one followed by None goes out over `blend` frames. The last must be None."""
    seq = [(on_frame(t), n) for t, n in seq]
    if seq[-1][1] is not None:
        raise ValueError('steps() must end on None')
    b = blend * F
    tracks = []
    for (t, n), (t1, after) in zip(seq, seq[1:]):
        if n is None:
            continue
        keys = [(t, 0), (t + b, 1)]
        keys += [(t1, 1), (t1 + b, 0)] if after is None else [(t1 + b, 1), (t1 + b, 0)]
        tracks.append((n, keys))
    return tracks


# Timing sheets, by clip: a pose's own ('idle') and its gestures ('idle-wink'), all over the
# pose's picture and drawings. `tracks` are laid over the picture in order: (drawing, keys), each
# key (seconds, opacity); between two keys the opacity eases from one to the other, and two keys
# at one moment snap. `breath`: how far her head and shoulders rise (a share of her height) and
# about how many seconds a breath takes (as many whole breaths as fit `secs`); `sway`: how far she
# leans from her soles (degrees, to one side and then the other) and how many seconds that takes,
# for a clip of that length (a shorter one sways once, less far, at the same speed through the
# middle). `bob`: extra rises (or dips, below 0) of her upper body, each (share of her height,
# seconds each, from, how many). `girls`: the girls who have the clip (default: all).
IDLE = {'breath': (0.01, 3.0), 'sway': (0.4, 6.0)}  # every idle clip breathes and sways alike, so any can follow any
SHEETS = {
    'idle': {
        **IDLE,
        'secs': 6.0,
        'tracks': [
            (3, [(1.9, 0), (2.5, 1), (4.6, 1), (5.3, 0)]),  # her smile warms, and fades
            (4, [(2.9, 0), (3.15, 1), (3.6, 1), (4.0, 0)]),  # a gust flicks her hair and hem up, and they drop
            *blink(0.9),
            *blink(4.1),  # while she smiles
        ],
    },
    # Her gestures: the game slips one in now and then after an idle loop (slot-kit-riviera.js, "Her gestures").
    'idle-breeze': {  # she smiles and closes her eyes while the sea breeze plays in her hair
        **IDLE,
        'secs': 3.0,
        'tracks': [
            (3, [(0.15, 0), (0.5, 1), (2.4, 1), (2.85, 0)]),
            (4, [(0.9, 0), (1.2, 1), (1.45, 0.6), (1.7, 1), (2.1, 1), (2.5, 0)]),
            *steps((0.6, 1), (0.85, 2), (2.05, 1), (2.25, None), blend=0),
        ],
    },
    'idle-wink': {  # she smiles at the player and winks
        **IDLE,
        'secs': 3.0,
        'tracks': [
            (3, [(0.2, 0), (0.7, 1), (2.3, 1), (2.8, 0)]),
            *steps((1.1, 5), (1.55, None), blend=1),
        ],
    },
    'idle-kiss': {  # an air kiss, then a smile
        **IDLE,
        'secs': 3.0,
        'tracks': [
            (3, [(1.4, 0), (1.6, 1), (2.3, 1), (2.8, 0)]),
            *steps((0.5, 6), (1.5, None)),
        ],
    },
    'idle-giggle': {  # she giggles, her shoulders bouncing
        **IDLE,
        'secs': 3.0,
        'bob': [(0.003, 0.25, 0.9, 5)],
        'tracks': [
            (3, [(0.3, 0), (0.7, 1), (2.3, 1), (2.8, 0)]),
            *steps((0.9, 7), (1.08, None), (1.17, 7), (1.33, None), (1.42, 7), (1.58, None), (1.67, 7), (2.1, None), blend=1),
        ],
    },
    'idle-glance': {  # she glances over at the reels, then back at the player with a smile
        **IDLE,
        'secs': 3.0,
        'tracks': [
            *steps((0.4, 8), (1.6, None)),
            (3, [(1.6, 0), (1.9, 1), (2.3, 1), (2.8, 0)]),
            *blink(2.05),
        ],
    },
    'idle-bite': {  # she bites her lip, an eyebrow raised
        **IDLE,
        'secs': 3.0,
        'tracks': [
            *steps((0.5, 9), (2.2, None), blend=3),
            *blink(2.45),
        ],
    },
    'idle-sip': {  # she sips her drink and smiles
        **IDLE,
        'secs': 3.0,
        'girls': [g for g in frames.GIRLS if g != 'marina'],
        'tracks': [
            *steps((0.4, 10), (0.65, 11), (1.75, 10), (2.0, None)),
            (3, [(2.0, 0), (2.25, 1), (2.5, 1), (2.85, 0)]),
        ],
    },
    'idle-shake': {  # Marina, who holds no drink, shakes her shaker
        **IDLE,
        'secs': 3.0,
        'girls': ['marina'],
        'tracks': [
            (3, [(0.3, 0), (0.6, 1), (2.2, 1), (2.7, 0)]),
            *steps(*[(0.6 + i * 0.125, (10, 11)[i % 2]) for i in range(12)], (2.1, None), blend=0),
        ],
    },
    'idle-dance': {  # a little dance on the spot: her arms go up and her hips swing to the beat, dipping on each
        **IDLE,
        'secs': 4.5,
        'bob': [(-0.004, 0.5, 0.75, 7)],
        'tracks': [
            *steps((0.5, 15), (0.75, 12), *[(1.0 + 0.25 * i, (13, 12, 14, 12)[i % 4]) for i in range(12)], (4.0, 15), (4.25, None), blend=1),
        ],
    },
}


def level(keys, t):
    """A track's opacity at `t` s (0 before its first key)."""
    before = [k for k in keys if k[0] <= t + 1e-6]  # a key on this frame counts as reached
    after = [k for k in keys if k[0] > t + 1e-6]
    if not before:
        return 0.0
    (t0, v0) = before[-1]
    if not after:
        return float(v0)
    (t1, v1) = after[0]
    u = (t - t0) / (t1 - t0)
    return v0 + (v1 - v0) * u * u * (3 - 2 * u)


def figure_box(picture, bg, kind):
    """Her box on the picture (where it isn't the key colour)."""
    key = ImageMath.lambda_eval(lambda a: a['k'] * 255.0, k=video.keyness(picture, bg, kind)).convert('L')
    return key.point(lambda v: 255 if v < 128 else 0).filter(ImageFilter.MinFilter(5)).getbbox()


def moved(im, scale, shift, about, fill, resample=Image.BICUBIC):
    """`im` scaled by `scale` = (sx, sy) about the point `about`, then shifted by `shift` = (dx, dy)."""
    (sx, sy), (dx, dy), (cx, cy) = scale, shift, about
    if (sx, sy, dx, dy) == (1, 1, 0, 0):
        return im
    # Image.transform maps each output pixel back to the input: p = c + (p' - c - d) / s.
    return im.transform(im.size, Image.AFFINE, (1 / sx, 0, cx - (cx + dx) / sx, 0, 1 / sy, cy - (cy + dy) / sy),
                        resample=resample, fillcolor=fill)


def body(soles, height, lift, tilt):
    """Where each pixel of a frame comes from when her head and shoulders are lifted `lift` px (her
    legs stay; her waist and chest stretch between) and she is tilted `tilt` degrees about her soles."""
    cx, cy = soles
    c, s = math.cos(math.radians(tilt)), math.sin(math.radians(tilt))

    def source(x, y):
        dx, dy = x - cx, y - cy
        qx, qy = cx + c * dx + s * dy, cy - s * dx + c * dy  # untilted
        u = min(max(((cy - qy) / height - 0.35) / 0.4, 0.0), 1.0)  # 0 up to her hips, 1 from her shoulders
        return qx, qy + lift * u * u * (3 - 2 * u)

    return source


def warped(im, source, fill, cols=6, rows=24):
    """`im` warped by `source` (output pixel -> where it comes from), on a mesh of cols x rows cells."""
    xs = [round(im.width * i / cols) for i in range(cols + 1)]
    ys = [round(im.height * j / rows) for j in range(rows + 1)]
    mesh = [((x0, y0, x1, y1), (*source(x0, y0), *source(x0, y1), *source(x1, y1), *source(x1, y0)))
            for y0, y1 in zip(ys, ys[1:]) for x0, x1 in zip(xs, xs[1:])]
    return im.transform(im.size, Image.MESH, mesh, resample=Image.BICUBIC, fillcolor=fill)


def aligned(drawing, picture, box, bg):
    """The drawing on the picture's pixels: resized to it, and shifted and scaled to fit it best."""
    if drawing.size != picture.size:
        if abs(drawing.width / drawing.height - picture.width / picture.height) > 0.01:
            raise ValueError(f'{drawing.width} x {drawing.height} is not the picture\'s shape')
        drawing = drawing.resize(picture.size, Image.LANCZOS)
    centre = ((box[0] + box[2]) / 2, (box[1] + box[3]) / 2)
    grey = round(0.299 * bg[0] + 0.587 * bg[1] + 0.114 * bg[2])  # the key colour in L

    def score(f, s, d):
        a = picture.convert('L').reduce(f) if f > 1 else picture.convert('L')
        b = drawing.convert('L').reduce(f) if f > 1 else drawing.convert('L')
        b = moved(b, (s, s), (d[0] / f, d[1] / f), (centre[0] / f, centre[1] / f), grey, Image.BILINEAR)
        crop = tuple(round(v / f) for v in box)
        return ImageStat.Stat(ImageChops.difference(a.crop(crop), b.crop(crop))).mean[0]

    # A tool that edits in place leaves the rest of her exact to the pixel: a tenth of her or more,
    # even where a dance redraws most of her, against under 1% in a drawing moved or scaled at all.
    # The search below can't be the judge of that: where most of her changed, a wrong fit can look
    # better on average (Luna's hip swing came out 3.5% smaller and 22 px higher).
    r, g, b = ImageChops.difference(picture.crop(box), Image.new('RGB', (box[2] - box[0], box[3] - box[1]), bg)).split()
    her = ImageChops.lighter(ImageChops.lighter(r, g), b).point(lambda v: 1 if v > 60 else 0)
    r, g, b = ImageChops.difference(picture.crop(box), drawing.crop(box)).split()
    same = ImageChops.lighter(ImageChops.lighter(r, g), b).point(lambda v: 1 if v == 0 else 0)
    if ImageStat.Stat(ImageChops.darker(same, her)).sum[0] > IN_PLACE * ImageStat.Stat(her).sum[0]:
        return drawing, (1.0, (0, 0))
    best = (score(1, 1.0, (0, 0)), 1.0, (0, 0))
    if best[0] < 1.0:  # it already fits
        return drawing, best[1:]
    # Coarse at a quarter size, then fine at a half, around the best so far.
    for f, scales, shifts in ((4, [1 + i / 100 for i in range(-3, 4)], range(-24, 25, 4)), (2, None, range(-4, 5))):
        s0, (dx0, dy0) = best[1], best[2]
        candidates = [(s, (dx0 + dx, dy0 + dy)) for s in (scales or [s0 + i / 400 for i in range(-2, 3)]) for dx in shifts for dy in shifts]
        best = min(((score(f, s, d), s, d) for s, d in candidates), key=lambda c: c[0])
    _, s, d = best
    return moved(drawing, (s, s), d, centre, bg), (s, d)


def cut(drawing, picture):
    """Where the drawing changed the picture, as L images: (by how much, the core of the change and its
    feathered edge, the hard cut, the feathered one). The core alone tells a redrawn drawing (DRIFT)."""
    r, g, b = ImageChops.difference(drawing, picture).split()
    changed = ImageChops.lighter(ImageChops.lighter(r, g), b)
    core = changed.point(lambda v: 255 if v > DIFF else 0).filter(ImageFilter.MedianFilter(3))
    hard = spread(core, changed.point(lambda v: 255 if v > EDGE else 0))
    feather = lambda m: m.filter(ImageFilter.MaxFilter(GROW * 2 + 1)).filter(ImageFilter.GaussianBlur(FEATHER))
    return changed, feather(core), hard, feather(hard)


def spread(core, weak):
    """`core` grown on through the pixels of `weak` that touch it, as far as they reach."""
    box = core.getbbox()
    if not box:
        return core
    box = (max(0, box[0] - 64), max(0, box[1] - 64), min(core.width, box[2] + 64), min(core.height, box[3] + 64))
    c, w = core.crop(box), ImageChops.lighter(weak.crop(box), core.crop(box))
    for _ in range(64):  # a pixel a step, and the box above gives it room for as many
        grown = ImageChops.multiply(c.filter(ImageFilter.MaxFilter(3)), w)
        if not ImageChops.difference(grown, c).getbbox():
            break
        c = grown
    out = core.copy()
    out.paste(c, box[:2])
    return out


def cels_sheet(name, picture, cels):
    """Each drawing: the picture, the drawing and its cut, around the cut, 240 px tall."""
    rows = []
    for n, (im, _, hard, soft) in sorted(cels.items()):
        box = soft.getbbox()
        if not box:
            continue
        pad = 24
        box = (max(0, box[0] - pad), max(0, box[1] - pad), min(picture.width, box[2] + pad), min(picture.height, box[3] + pad))
        f = 240 / (box[3] - box[1])
        size = (max(1, round((box[2] - box[0]) * f)), 240)
        tiles = [picture.crop(box).resize(size, Image.LANCZOS), im.crop(box).resize(size, Image.LANCZOS),
                 Image.composite(im, Image.new('RGB', im.size, (40, 40, 48)), soft).crop(box).resize(size, Image.LANCZOS)]
        row = Image.new('RGB', (sum(t.width for t in tiles) + 16, 240), (20, 20, 24))
        x = 0
        for t in tiles:
            row.paste(t, (x, 0))
            x += t.width + 8
        rows.append(row)
    if not rows:
        return
    sheet = Image.new('RGB', (max(r.width for r in rows), sum(r.height + 8 for r in rows)), (20, 20, 24))
    y = 0
    for r in rows:
        sheet.paste(r, (0, y))
        y += r.height + 8
    video.CHECKS.mkdir(parents=True, exist_ok=True)
    sheet.save(video.CHECKS / f'{name}-cels.png')


def stale(name, inputs):
    """Whether clip `name` is missing from the game or older than any of its inputs."""
    out = video.CLIPS_OUT / f'{name}.webm'
    return not out.exists() or out.stat().st_mtime < max(p.stat().st_mtime for p in inputs)


def draw(girl, role, clips, only_stale):
    """A pose's clips (`clips`: its sheets' names, e.g. idle, idle-wink) -> drawn/{girl}-{clip}.mkv each; returns their names."""
    pose = f'{girl}-{role}'
    paths = {int(p.stem.rsplit('-', 1)[1]): p for p in DRAWINGS.glob(f'{pose}-*.png') if p.stem.rsplit('-', 1)[1].isdigit()}
    if not paths:
        return []
    if not clips:
        print(f'{pose}: {len(paths)} drawings, but no timing sheet for {role} yet')
        return []
    picture_path = PICTURES / f'{pose}.png'
    todo = []
    for clip in clips:
        name = f'{girl}-{clip}'
        needs = {n for n, _ in SHEETS[clip]['tracks']}
        if clip != role and needs - set(paths):  # a gesture waits for all its drawings; the pose's own clip does what it can
            print(f'{name}: waits for drawing{"s" if len(needs - set(paths)) > 1 else ""} {", ".join(map(str, sorted(needs - set(paths))))}')
            continue
        if only_stale and not stale(name, [picture_path, *(paths[n] for n in needs if n in paths)]):
            continue
        todo.append(clip)
    if not todo:
        return []

    kind = 'magenta' if frames.KEY.get(girl) == frames.MAGENTA else 'green'
    picture = Image.open(picture_path).convert('RGB')
    bg = video.backdrop(picture, frames.TOP)
    box = figure_box(picture, bg, kind)
    area = (box[2] - box[0]) * (box[3] - box[1])

    her = video.matte(picture, bg, kind).convert('RGBa')  # premultiplied: blends and moves leave no fringe
    cels, faults = {}, []
    for n in sorted({n for clip in todo for n, _ in SHEETS[clip]['tracks']} & set(paths)):
        path = paths[n]
        try:
            im, (s, d) = aligned(Image.open(path).convert('RGB'), picture, box, bg)
        except ValueError as e:
            faults.append(f'{path.name}: {e}')
            continue
        changed, near, hard, soft = cut(im, picture)
        rest = ImageChops.multiply(changed.crop(box), ImageChops.invert(near).crop(box).point(lambda v: 255 if v == 255 else 0))
        n_rest = ImageStat.Stat(ImageChops.invert(near).crop(box).point(lambda v: 1 if v == 255 else 0)).sum[0]
        drift = ImageStat.Stat(rest).sum[0] / max(n_rest, 1)
        share = ImageStat.Stat(hard.crop(box)).sum[0] / 255 / area
        fit = '' if (s, d) == (1.0, (0, 0)) else f', lined up (scale {s:.4f}, shift {d[0]:+.1f} {d[1]:+.1f} px)'
        print(f'  {path.name}: {share:.1%} of her box changed, drift {drift:.2f}{fit}')
        if drift > DRIFT:
            faults.append(f'{path.name}: the rest of her drifts {drift:.1f} levels from the picture: redraw it as an edit')
        cels[n] = (im, video.matte(im, bg, kind).convert('RGBa'), hard, soft)
    cels_sheet(pose, picture, cels)
    for f in faults:
        print(f'  ! {f}')
    return [name for clip in todo if (name := render(f'{girl}-{clip}', SHEETS[clip], picture, box, her, cels))]


def render(name, sheet, picture, box, her, cels):
    """One timing sheet over the picture and its drawings -> drawn/{name}.mkv."""
    missing = sorted({n for n, _ in sheet['tracks']} - set(cels))
    if missing:
        print(f'  ! {name}: no drawing {", ".join(map(str, missing))}: its part of the sheet is left out')
    DRAWN.mkdir(parents=True, exist_ok=True)
    out = DRAWN / f'{name}.mkv'
    enc = subprocess.Popen([video.tool('ffmpeg'), '-v', 'error', '-y', '-f', 'rawvideo', '-pix_fmt', 'rgba', '-s', f'{picture.width}x{picture.height}',
                            '-r', str(FPS), '-i', '-', '-c:v', 'ffv1', '-level', '3', '-pix_fmt', 'bgra', str(out)], stdin=subprocess.PIPE)
    secs = sheet['secs']
    amp, breath = sheet.get('breath', (0, 1))
    breath = secs / max(1, round(secs / breath))  # whole breaths: each ends still, so the next clip starts on it
    lean, swing = sheet.get('sway', (0, 1))
    sway = secs / max(1, round(secs / swing))  # whole sways, through the middle at the speed of one of `swing` s
    lean *= sway / swing
    height = box[3] - box[1]
    soles = ((box[0] + box[2]) / 2, box[3])
    bobs = list(sheet.get('bob', ()))
    # She rises at most this far (her breath, the bobs that lift her, and her lean at the edge), and
    # her highest drawing leaves this much room above her: a glass held high near the top would be
    # cut off at each breath, so such a clip breathes less deep. Each breath still ends still, so
    # the clip joins the others as before.
    tops = [b[1] for im in [her] + [cels[n][1] for n in {n for n, _ in sheet['tracks']} & set(cels)]
            if (b := im.getchannel(3).point(lambda v: 255 if v > 128 else 0).getbbox())]
    rise = (amp + max([0.0] + [u for u, *_ in bobs])) * height
    room = min(tops) - 4 - math.sin(math.radians(abs(lean))) * picture.width / 2
    if rise > room:
        f = max(0.0, room) / rise
        amp *= f
        bobs = [(u * f if u > 0 else u, *rest) for u, *rest in bobs]
        print(f'  {name}: breathes {f:.0%} as deep, or her raised hand would leave the frame')
    count = round(secs * FPS)
    for i in range(count):
        t = i * F
        frame = her
        for n, keys in sheet['tracks']:
            v = level(keys, t)
            if n in cels and v > 0.002:
                _, cel, _, soft = cels[n]
                frame = Image.composite(cel, frame, soft if v >= 0.998 else soft.point(lambda p, v=v: round(p * v)))
        lift = amp * height * (1 - math.cos(2 * math.pi * t / breath)) / 2
        for up, each, start, times in bobs:
            if start <= t <= start + each * times:
                lift += up * height * (1 - math.cos(2 * math.pi * (t - start) / each)) / 2
        tilt = lean * math.sin(2 * math.pi * t / sway)
        if lift or tilt:
            frame = warped(frame, body(soles, height, lift, tilt), (0, 0, 0, 0))
        enc.stdin.write(frame.convert('RGBA').tobytes())
    enc.stdin.close()
    if enc.wait():
        sys.exit(f'{name}: ffmpeg failed to encode')
    print(f'{name}: {len({n for n, _ in sheet["tracks"]} & set(cels))} drawings, {count} frames ({secs:g} s) -> {out.relative_to(video.REPO)}')
    return name


def main():
    args = sys.argv[1:]
    scale = float(args[args.index('--scale') + 1]) if '--scale' in args else 0.8
    options = {args[i + 1] for i, a in enumerate(args) if a in ('--scale', '--crf') and i + 1 < len(args)}
    wanted = {a for a in args if not a.startswith('--') and a not in options}
    drawn = set()
    for girl in frames.GIRLS:
        for role in frames.ROLES:
            clips = [c for c, sheet in SHEETS.items() if c.split('-')[0] == role and girl in sheet.get('girls', frames.GIRLS)]
            if wanted:
                clips = [c for c in clips if f'{girl}-{role}' in wanted or f'{girl}-{c}' in wanted]
                if not clips and f'{girl}-{role}' not in wanted:
                    continue
            drawn.update(draw(girl, role, clips, not wanted))
    if drawn:
        video.run(DRAWN, drawn, scale, '--force' in args, int(args[args.index('--crf') + 1]) if '--crf' in args else CRF)
        if '--keep' not in args:
            for name in drawn:
                (DRAWN / f'{name}.mkv').unlink(missing_ok=True)


if __name__ == '__main__':
    main()
