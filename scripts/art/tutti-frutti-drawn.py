"""Tutti Frutti's girls drawn frame by frame, like a cartoon (docs/art/tutti-frutti-frame-prompts.md).

    python -I scripts/art/tutti-frutti-drawn.py [--scale 0.8] [--force] [--keep] [girl-role ...]

Reads each pose's picture, storage/app/art/tutti-frutti/video-in/{girl}-{role}.png (the held
drawing, on her key colour), and the drawings made from it, frames/{girl}-{role}-{n}.png. Writes
drawn/{girl}-{role}.mkv, a lossless clip with transparency (FFV1), and hands it to
tutti-frutti-video.py, which encodes it for the game (public/images/tutti-frutti/clips/,
clips.json), then deletes it (about 100 MB a pose) unless --keep. With no names it does every pose
that has drawings and a timing sheet.

Per drawing:
- lined up with the picture: an image tool may hand it back at another size, or shifted or scaled
  a little, so the best of a small search over shift and scale is taken (none when it already fits);
- cut to what changed: where it differs from the picture by more than DIFF levels, specks dropped,
  grown by GROW px and feathered, so the cut's edge lies where the two agree and leaves no seam.
  The rest of her is always the picture itself, so her body never flickers between drawings;
- a drawing whose unchanged part still differs from the picture (more than DRIFT on average) is
  reported: the tool redrew all of her, and its cut would show a seam;
- keyed on its own (tutti-frutti-video.py's matte), while its edges are crisp: the drawings are
  blended with real transparency, since a fabric half dissolved over the key colour would mix
  with it into a colour no keyer can take back out.
Per pose, a timing sheet (SHEETS) lays the drawings over the picture by time, like a cartoon's
exposure sheet: a drawing snaps in (a blink) or dissolves in and out (a smile), several at once
where they don't overlap, and her whole picture moves: she breathes (her head and shoulders rise
while her legs stay planted) and sways a little from her soles. Every clip starts and ends on
the picture, so it loops and swaps with the still without a jump.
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
GROW, FEATHER = 4, 3  # px the cut grows by, then the softness of its edge
DRIFT = 3.0  # mean levels over the rest of her past which a drawing is reported as redrawn
CRF = 35  # the clip's VP9 quality (tutti-frutti-video.py uses 30): a third smaller than 30, the same to the eye


def blink(at):
    """A blink at `at` s (on the nearest frame): half closed (drawing 1) for a frame, shut (2) for three, half for two."""
    at = round(at * FPS) * F
    return [(1, [(at, 0), (at, 1), (at + F, 1), (at + F, 0), (at + 4 * F, 0), (at + 4 * F, 1), (at + 6 * F, 1), (at + 6 * F, 0)]),
            (2, [(at + F, 0), (at + F, 1), (at + 4 * F, 1), (at + 4 * F, 0)])]


# Timing sheets, by pose. `tracks` are laid over the picture in order: (drawing, keys), each key
# (seconds, opacity); between two keys the opacity eases from one to the other, and two keys at
# one moment snap. `breath`: how far her head and shoulders rise (a share of her height) and how
# many seconds a breath takes; `sway`: how far she leans from her soles (degrees, to one side
# and then the other) and how many seconds that takes. Both must divide `secs`, so the loop closes.
SHEETS = {
    'idle': {
        'secs': 6.0,
        'breath': (0.01, 3.0),
        'sway': (0.4, 6.0),
        'tracks': [
            (3, [(1.9, 0), (2.5, 1), (4.6, 1), (5.3, 0)]),  # her smile warms, and fades
            (4, [(2.9, 0), (3.15, 1), (3.6, 1), (4.0, 0)]),  # a gust flicks her hair and hem up, and they drop
            *blink(0.9),
            *blink(4.1),  # while she smiles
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

    best = (score(1, 1.0, (0, 0)), 1.0, (0, 0))
    if best[0] < 1.0:  # it already fits: a tool that edits in place
        return drawing, best[1:]
    # Coarse at a quarter size, then fine at a half, around the best so far.
    for f, scales, shifts in ((4, [1 + i / 100 for i in range(-3, 4)], range(-24, 25, 4)), (2, None, range(-4, 5))):
        s0, (dx0, dy0) = best[1], best[2]
        candidates = [(s, (dx0 + dx, dy0 + dy)) for s in (scales or [s0 + i / 400 for i in range(-2, 3)]) for dx in shifts for dy in shifts]
        best = min(((score(f, s, d), s, d) for s, d in candidates), key=lambda c: c[0])
    _, s, d = best
    return moved(drawing, (s, s), d, centre, bg), (s, d)


def cut(drawing, picture):
    """Where the drawing changed the picture: (the hard cut, the feathered one), as L images."""
    r, g, b = ImageChops.difference(drawing, picture).split()
    changed = ImageChops.lighter(ImageChops.lighter(r, g), b)
    hard = changed.point(lambda v: 255 if v > DIFF else 0).filter(ImageFilter.MedianFilter(3))
    soft = hard.filter(ImageFilter.MaxFilter(GROW * 2 + 1)).filter(ImageFilter.GaussianBlur(FEATHER))
    return changed, hard, soft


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


def draw(girl, role):
    """One pose's drawings and timing sheet -> drawn/{girl}-{role}.mp4 (None if it has nothing to draw)."""
    name = f'{girl}-{role}'
    sheet = SHEETS.get(role)
    paths = {int(p.stem.rsplit('-', 1)[1]): p for p in DRAWINGS.glob(f'{name}-*.png') if p.stem.rsplit('-', 1)[1].isdigit()}
    if not paths:
        return None
    if not sheet:
        print(f'{name}: {len(paths)} drawings, but no timing sheet for {role} yet')
        return None
    kind = 'magenta' if frames.KEY.get(girl) == frames.MAGENTA else 'green'
    picture = Image.open(PICTURES / f'{name}.png').convert('RGB')
    bg = video.backdrop(picture, frames.TOP)
    box = figure_box(picture, bg, kind)
    area = (box[2] - box[0]) * (box[3] - box[1])

    her = video.matte(picture, bg, kind).convert('RGBa')  # premultiplied: blends and moves leave no fringe
    cels, faults = {}, []
    for n, path in sorted(paths.items()):
        try:
            im, (s, d) = aligned(Image.open(path).convert('RGB'), picture, box, bg)
        except ValueError as e:
            faults.append(f'{path.name}: {e}')
            continue
        changed, hard, soft = cut(im, picture)
        rest = ImageChops.multiply(changed.crop(box), ImageChops.invert(soft).crop(box).point(lambda v: 255 if v == 255 else 0))
        n_rest = ImageStat.Stat(ImageChops.invert(soft).crop(box).point(lambda v: 1 if v == 255 else 0)).sum[0]
        drift = ImageStat.Stat(rest).sum[0] / max(n_rest, 1)
        share = ImageStat.Stat(hard.crop(box)).sum[0] / 255 / area
        fit = '' if (s, d) == (1.0, (0, 0)) else f', lined up (scale {s:.4f}, shift {d[0]:+.1f} {d[1]:+.1f} px)'
        print(f'  {path.name}: {share:.1%} of her box changed, drift {drift:.2f}{fit}')
        if drift > DRIFT:
            faults.append(f'{path.name}: the rest of her drifts {drift:.1f} levels from the picture: redraw it as an edit')
        cels[n] = (im, video.matte(im, bg, kind).convert('RGBa'), hard, soft)
    cels_sheet(name, picture, cels)
    for f in faults:
        print(f'  ! {f}')
    missing = sorted({n for n, _ in sheet['tracks']} - set(cels))
    if missing:
        print(f'  ! {name}: no drawing {", ".join(map(str, missing))}: its part of the sheet is left out')

    DRAWN.mkdir(parents=True, exist_ok=True)
    out = DRAWN / f'{name}.mkv'
    enc = subprocess.Popen([video.tool('ffmpeg'), '-v', 'error', '-y', '-f', 'rawvideo', '-pix_fmt', 'rgba', '-s', f'{picture.width}x{picture.height}',
                            '-r', str(FPS), '-i', '-', '-c:v', 'ffv1', '-level', '3', '-pix_fmt', 'bgra', str(out)], stdin=subprocess.PIPE)
    amp, period = sheet.get('breath', (0, 1))
    lean, swing = sheet.get('sway', (0, 1))
    height = box[3] - box[1]
    soles = ((box[0] + box[2]) / 2, box[3])
    count = round(sheet['secs'] * FPS)
    for i in range(count):
        t = i * F
        frame = her
        for n, keys in sheet['tracks']:
            v = level(keys, t)
            if n in cels and v > 0.002:
                _, cel, _, soft = cels[n]
                frame = Image.composite(cel, frame, soft if v >= 0.998 else soft.point(lambda p, v=v: round(p * v)))
        lift = amp * height * (1 - math.cos(2 * math.pi * t / period)) / 2
        tilt = lean * math.sin(2 * math.pi * t / swing)
        if lift or tilt:
            frame = warped(frame, body(soles, height, lift, tilt), (0, 0, 0, 0))
        enc.stdin.write(frame.convert('RGBA').tobytes())
    enc.stdin.close()
    if enc.wait():
        sys.exit(f'{name}: ffmpeg failed to encode')
    print(f'{name}: {len(cels)} drawings, {count} frames ({sheet["secs"]:g} s) -> {out.relative_to(video.REPO)}')
    return name


def main():
    args = sys.argv[1:]
    scale = float(args[args.index('--scale') + 1]) if '--scale' in args else 0.8
    options = {args[i + 1] for i, a in enumerate(args) if a in ('--scale', '--crf') and i + 1 < len(args)}
    wanted = {a for a in args if not a.startswith('--') and a not in options}
    drawn = {name for girl in frames.GIRLS for role in frames.ROLES
             if (not wanted or f'{girl}-{role}' in wanted) and (name := draw(girl, role))}
    if drawn:
        video.run(DRAWN, drawn, scale, '--force' in args, int(args[args.index('--crf') + 1]) if '--crf' in args else CRF)
        if '--keep' not in args:
            for name in drawn:
                (DRAWN / f'{name}.mkv').unlink(missing_ok=True)


if __name__ == '__main__':
    main()
