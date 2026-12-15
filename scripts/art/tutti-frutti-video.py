"""Tutti Frutti's girls in video: each delivered clip keyed, cut to her pose's box and encoded
for the game (docs/art/tutti-frutti-video-prompts.md, "What I do when the clips arrive").

    python -I scripts/art/tutti-frutti-video.py [--scale 0.8] [--force] [--from DIR] [girl-role ...]

Reads storage/app/art/tutti-frutti/video/{girl}-{role}.mp4 (or .mov, .webm, .mkv), each made from its
start frame video-in/{girl}-{role}.png (scripts/art/tutti-frutti-video-frames.py), or from --from DIR, and writes
public/images/tutti-frutti/clips/{girl}-{role}.webm (VP9 with alpha) plus clips.json there,
which the theme merges into the girls' poses (theme.php) and the kit plays
(public/js/orange/slot-kit-riviera.js). A pose's gesture, {girl}-{role}-{move} (e.g. bella-idle-wink,
from tutti-frutti-drawn.py), is a clip of that pose like its own, listed in clips.json as
{role}-{move} after it. With no names it does every delivered clip.

Per clip:
- the backdrop (her key colour, green or magenta, read off the clip's own first frame) is taken
  out by how much of it each pixel holds, and a half-covered edge (hair) gets its own colour
  back: the backdrop is unmixed from it, so it keeps no green or pink fringe. A clip that is
  transparent already (an alpha channel: tutti-frutti-drawn.py's) is used as it is;
- a frame maps back onto the still it started from (a start frame is the still scaled by
  1080 / its width and set TOP px down), so the clip is cut to the box every frame of her fits
  in, given as fractions of the still's own box (x, y, w, h): the page lays it over the still;
- it is scaled like the served still (public/images/tutti-frutti/host/{girl}-{role}.webp)
  times --scale; a last frame that repeats the first is dropped, so the loop has no stall;
- its first and last frames are compared with the still (and with each other): a clip that
  drifts from the still would jump when the game swaps it in, so one past MAX_DIFF is reported
  and left out of clips.json unless --force;
- storage/app/art/tutti-frutti/video-out/{girl}-{role}-check.png: the still, then five frames
  of the keyed clip on a checkerboard, to look at the edges.
The 18+ `reveal` clip starts on her dance pose and holds its end (no loop).
Pillow, and ffmpeg with ffprobe (on the PATH, or FFMPEG=path/to/ffmpeg)."""

import importlib.util
import json
import os
import shutil
import subprocess
import sys
from pathlib import Path

from PIL import Image, ImageChops, ImageFilter, ImageMath, ImageStat

sys.path.insert(0, str(Path(__file__).resolve().parent))
from artlib import dusted, resized  # noqa: E402

REPO = Path(__file__).resolve().parents[2]
ART = REPO / 'storage' / 'app' / 'art' / 'tutti-frutti'
CLIPS_IN = ART / 'video'
CHECKS = ART / 'video-out'
PUBLIC = REPO / 'public' / 'images' / 'tutti-frutti'
CLIPS_OUT = PUBLIC / 'clips'

_spec = importlib.util.spec_from_file_location('frames', Path(__file__).resolve().parent / 'tutti-frutti-video-frames.py')
frames = importlib.util.module_from_spec(_spec)
_spec.loader.exec_module(frames)

ROLES = [*frames.ROLES, 'reveal']
MAX_DIFF = 12.0  # mean level difference (0-255) over her pixels: past this the swap would show
# Keying: a pixel is backdrop as far as both its spill (how much more key colour it has than its
# other colours) is a good part of the backdrop's (T, so a dark green shadow goes, black hair
# stays) and that spill is a good part of its own brightness (K, so a skin tone in the edge
# light stays). Each ramps from the first value (kept) to the second (gone).
T = (0.06, 0.25)
K = {'green': (0.25, 0.60), 'magenta': (0.35, 0.70)}  # magenta's is later: her lips and nails are pinkish


def tool(name):
    ffmpeg = os.environ.get('FFMPEG') or shutil.which('ffmpeg')
    if not ffmpeg:
        sys.exit('ffmpeg not found: put it on the PATH or set FFMPEG=path/to/ffmpeg')
    path = Path(ffmpeg).with_name(name + Path(ffmpeg).suffix)
    return str(path if name != 'ffmpeg' else ffmpeg)


ALPHA = ('rgba', 'bgra', 'argb', 'abgr', 'gbrap', 'yuva', 'ya')  # pixel formats with transparency


def probe(path):
    """(width, height, fps, frames, has alpha)."""
    out = subprocess.run([tool('ffprobe'), '-v', 'error', '-select_streams', 'v:0', '-count_frames', '-show_entries',
                          'stream=width,height,r_frame_rate,nb_read_frames,pix_fmt', '-of', 'json', str(path)],
                         capture_output=True, check=True, text=True).stdout
    s = json.loads(out)['streams'][0]
    num, den = (int(v) for v in s['r_frame_rate'].split('/'))
    return s['width'], s['height'], num / den, int(s['nb_read_frames']), s.get('pix_fmt', '').startswith(ALPHA)


def decoded(path, size, crop=None, alpha=False):
    """Every frame of the clip as an RGB image, or RGBA with `alpha` (cropped to `crop` = x, y, w, h in its pixels)."""
    w, h = size
    fmt, mode = ('rgba', 'RGBA') if alpha else ('rgb24', 'RGB')
    vf = ['-vf', f'format={fmt},crop={{2}}:{{3}}:{{0}}:{{1}}'.format(*crop)] if crop else []  # crop in RGB: on 4:2:0 it rounds to even
    if crop:
        w, h = crop[2], crop[3]
    proc = subprocess.Popen([tool('ffmpeg'), '-v', 'error', '-i', str(path), *vf, '-f', 'rawvideo', '-pix_fmt', fmt, '-'],
                            stdout=subprocess.PIPE)
    n = w * h * len(mode)
    while chunk := proc.stdout.read(n):
        if len(chunk) < n:
            break
        yield Image.frombytes(mode, (w, h), chunk)
    proc.wait()


def backdrop(frame, top):
    """The key colour as this clip has it: the median of the band above her and of the far sides."""
    w, h = frame.size
    pts = [(x, y) for y in range(4, max(5, top // 2), 6) for x in range(4, w - 4, 6)]
    pts += [(x, y) for y in range(top, h - 4, 12) for x in (4, 10, w - 11, w - 5)]
    px = [frame.getpixel(p) for p in pts]
    return tuple(sorted(c[i] for c in px)[len(px) // 2] for i in range(3))


def keyness(frame, bg, kind):
    """0 where the frame is her, 1 where it is backdrop, in between on a mixed edge ("F" image)."""
    r, g, b = (c.convert('F') for c in frame.split())
    spill_bg = float(bg[1] - max(bg[0], bg[2]) if kind == 'green' else min(bg[0], bg[2]) - bg[1])
    (t0, t1), (k0, k1) = T, K[kind]

    def expr(a):
        mn, mx = a['min'], a['max']
        lum = a['g'] if kind == 'green' else mn(a['r'], a['b'])
        s = a['g'] - mx(a['r'], a['b']) if kind == 'green' else mn(a['r'], a['b']) - a['g']
        t = mn(mx((s / spill_bg - t0) / (t1 - t0), 0.0), 1.0)
        k = mn(mx((s / mx(lum, 1.0) - k0) / (k1 - k0), 0.0), 1.0)
        return mn(t, k)

    return ImageMath.lambda_eval(expr, r=r, g=g, b=b)


def matte(frame, bg, kind):
    """The frame on transparent: alpha from keyness(); a mixed edge pixel gets her colour back
    (the backdrop's share taken out), then what spill is left on an edge is pulled down. Where a
    pixel is mostly backdrop (a strand's tip) taking it out overshoots into the opposite colour,
    so there the colour leans to the pixel's own, its spill simply removed."""
    r, g, b = (c.convert('F') for c in frame.split())
    key = keyness(frame, bg, kind)
    if kind == 'green':
        plain = {'r': r, 'g': ImageMath.lambda_eval(lambda a: a['min'](a['g'], a['max'](a['r'], a['b'])), r=r, g=g, b=b), 'b': b}
    else:
        ex = ImageMath.lambda_eval(lambda a: a['max'](a['min'](a['r'], a['b']) - a['g'], 0.0), r=r, g=g, b=b)
        plain = {'r': ImageMath.lambda_eval(lambda a: a['r'] - a['x'], r=r, x=ex), 'g': g, 'b': ImageMath.lambda_eval(lambda a: a['b'] - a['x'], b=b, x=ex)}
    lean = ImageMath.lambda_eval(lambda a: a['min'](a['max']((a['k'] - 0.5) / 0.4, 0.0), 1.0), k=key)
    bands = {}
    for name, band, kc in (('r', r, bg[0]), ('g', g, bg[1]), ('b', b, bg[2])):
        unmixed = ImageMath.lambda_eval(lambda a, kc=kc: a['min'](a['max']((a['c'] - a['k'] * kc) / a['max'](1.0 - a['k'], 0.05), 0.0), 255.0),
                                        c=band, k=key)
        bands[name] = ImageMath.lambda_eval(lambda a: a['u'] * (1.0 - a['v']) + a['p'] * a['v'], u=unmixed, p=plain[name], v=lean)
    w = ImageMath.lambda_eval(lambda a: a['min'](a['k'] * 20.0, 1.0), k=key)  # only on an edge: her own colours stay exact
    if kind == 'green':
        bands['g'] = ImageMath.lambda_eval(lambda a: a['g'] - (a['g'] - a['min'](a['g'], a['max'](a['r'], a['b']))) * a['w'], w=w, **bands)
    else:
        ex = ImageMath.lambda_eval(lambda a: a['max'](a['min'](a['r'], a['b']) - a['g'], 0.0) * a['w'], w=w, **bands)
        bands['r'] = ImageMath.lambda_eval(lambda a: a['r'] - a['x'], r=bands['r'], x=ex)
        bands['b'] = ImageMath.lambda_eval(lambda a: a['b'] - a['x'], b=bands['b'], x=ex)
    alpha = ImageMath.lambda_eval(lambda a: (1.0 - a['k']) * 255.0, k=key).convert('L').point(lambda v: 0 if v <= 8 else v)
    return Image.merge('RGBA', (*(bands[c].convert('L') for c in 'rgb'), alpha))


def bled(im):
    """Fully transparent pixels take the colour of the nearest of her (blurred out), so the
    video's halved colour resolution doesn't drag a dark rim onto her edge."""
    blur = im.convert('RGBa').filter(ImageFilter.GaussianBlur(6)).convert('RGBA')
    out = Image.composite(im, blur, im.getchannel('A').point(lambda v: 255 if v else 0))
    out.putalpha(im.getchannel('A'))
    return out


def difference(a, b):
    """Mean level difference (0-255) of two RGBA images of one size, over the pixels either covers."""
    pa, pb = a.convert('RGBa'), b.convert('RGBa')
    diff = ImageChops.difference(pa, pb)
    cover = ImageChops.lighter(a.getchannel('A'), b.getchannel('A')).point(lambda v: 255 if v > 24 else 0)
    n = ImageStat.Stat(cover).sum[0] / 255
    if not n:
        return 0.0
    masked = Image.merge('RGBA', [ImageChops.multiply(c, cover) for c in diff.split()])
    return sum(ImageStat.Stat(masked).sum) / 4 / n


def checker(size, cell=24):
    im = Image.new('RGBA', size, (70, 70, 80, 255))
    light = Image.new('RGBA', (cell, cell), (150, 150, 160, 255))
    for y in range(0, size[1], cell):
        for x in range((y // cell) % 2 * cell, size[0], cell * 2):
            im.paste(light, (x, y))
    return im


def still_of(girl, role):
    round_, name = frames.OWN.get(girl, {}).get(role, (('round3', f'char-{girl}-reveal') if role == 'reveal' else ('round2', f'char-{girl}-{role}')))
    return dusted(Image.open(ART / round_ / f'{name}.png'))


def convert(path, girl, clip, scale, force, crf=30):
    """One clip (a pose, `idle`, or one of its gestures, `idle-wink`) -> its webm and its clips.json entry (None when it fails a check)."""
    name = f'{girl}-{clip}'
    role = clip.split('-')[0]
    kind = 'magenta' if frames.KEY.get(girl) == frames.MAGENTA else 'green'
    end = still_of(girl, role)
    start = still_of(girl, 'dance') if role == 'reveal' else end
    served = Image.open(PUBLIC / 'host' / f'{girl}-{role}.webp')
    x0, y0, x1, y1 = end.getchannel('A').getbbox()
    q = served.height / (y1 - y0)  # served px per source px

    cw, ch, fps, count, alpha = probe(path)
    if abs(ch / cw - frames.SIZE[1] / frames.SIZE[0]) > 0.01:
        sys.exit(f'{path.name}: {cw} x {ch} is not 9:16 like its start frame')
    s = frames.SIZE[0] / end.width  # frame px per source px
    c = frames.SIZE[0] / cw  # frame px per clip px
    to_src = lambda x, y: (x * c / s, (y * c - frames.TOP) / s)  # noqa: E731
    to_clip = lambda x, y: (x * s / c, (y * s + frames.TOP) / c)  # noqa: E731

    # Pass 1: the box every frame of her fits in (in source px), and the backdrop's colour.
    bg = None
    sb = start.getchannel('A').getbbox()
    bx0, by0, bx1, by1 = min(x0, sb[0]), min(y0, sb[1]), max(x1, sb[2]), max(y1, sb[3])
    for i, frame in enumerate(decoded(path, (cw, ch), alpha=alpha)):
        if alpha:
            her = frame.getchannel('A')
        else:
            if bg is None:
                bg = backdrop(frame, round(frames.TOP / c))
            her = ImageMath.lambda_eval(lambda a: (1.0 - a['k']) * 255.0, k=keyness(frame, bg, kind)).convert('L')
        box = her.point(lambda v: 255 if v > 128 else 0).filter(ImageFilter.MinFilter(5)).getbbox()
        if not box:
            continue
        if box[0] <= 2 or box[2] >= cw - 2 or box[1] <= 2 or box[3] >= ch - 2:
            print(f'  ! {name}: frame {i} touches the clip\'s edge: she leaves the frame')
        (a, b_), (c_, d) = to_src(box[0], box[1]), to_src(box[2], box[3])
        bx0, by0, bx1, by1 = min(bx0, a), min(by0, b_), max(bx1, c_), max(by1, d)
    pad = 0.015 * (y1 - y0)
    # The box in whole clip pixels (then back to source px, so the fractions describe it exactly).
    cx0, cy0 = (max(0, round(v)) for v in to_clip(bx0 - pad, by0 - pad))
    cx1, cy1 = to_clip(bx1 + pad, by1 + pad)
    cx1, cy1 = min(cw, round(cx1)), min(ch, round(cy1))
    crop = (cx0, cy0, cx1 - cx0, cy1 - cy0)
    (bx0, by0), (bx1, by1) = to_src(cx0, cy0), to_src(cx1, cy1)
    out_w = max(2, round((bx1 - bx0) * q * scale / 2) * 2)
    out_h = max(2, round((by1 - by0) * q * scale / 2) * 2)

    def against(still, im):
        """How far keyed frame `im` (crop px) is from `still`, over the still's own box."""
        u0, v0, u1, v1 = still.getchannel('A').getbbox()
        (a, b_), (c_, d) = to_clip(u0, v0), to_clip(u1, v1)
        size = (max(8, round((u1 - u0) / (v1 - v0) * 256)), 256)
        return difference(resized(im.crop((round(a - cx0), round(b_ - cy0), round(c_ - cx0), round(d - cy0))), size),
                          resized(still.crop((u0, v0, u1, v1)), size))

    # Pass 2: keyed, scaled and streamed to the encoder, a frame behind (the last one is only
    # sent if it isn't a repeat of the first); five frames kept for the check sheet.
    CLIPS_OUT.mkdir(parents=True, exist_ok=True)
    tmp = CLIPS_OUT / f'{name}.tmp.webm'
    enc = subprocess.Popen([tool('ffmpeg'), '-v', 'error', '-y', '-f', 'rawvideo', '-pix_fmt', 'rgba', '-s', f'{out_w}x{out_h}', '-r', f'{fps:g}',
                            '-i', '-', '-vf', 'scale=out_color_matrix=bt709:out_range=tv,format=yuva420p',
                            '-c:v', 'libvpx-vp9', '-b:v', '0', '-crf', str(crf), '-row-mt', '1', '-deadline', 'good', '-cpu-used', '2',
                            '-colorspace', 'bt709', '-color_primaries', 'bt709', '-color_trc', 'bt709', '-color_range', 'tv',
                            '-an', '-f', 'webm', str(tmp)], stdin=subprocess.PIPE)
    send = lambda im: enc.stdin.write(bled(resized(im, (out_w, out_h))).tobytes())  # noqa: E731
    picks = {round(t * (count - 1)) for t in (0, 0.25, 0.5, 0.75)}
    kept, first, held, sent = [], None, None, 0
    for i, frame in enumerate(decoded(path, (cw, ch), crop, alpha)):
        im = frame if alpha else matte(frame, bg, kind)
        if i in picks:
            kept.append(im)
        if held is not None:
            send(held)
            sent += 1
        if first is None:
            first = im
        held = im
    last = held
    kept.append(last)
    d_start, d_end, d_loop = against(start, first), against(end, last), difference(first, last)
    loop = role != 'reveal'
    if not (loop and d_loop < MAX_DIFF / 3):  # a last frame that repeats the first would stall the loop on it
        send(last)
        sent += 1
    enc.stdin.close()
    if enc.wait():
        sys.exit(f'{name}: ffmpeg failed to encode')
    secs = sent / fps

    # The check sheet: the still, then five frames at its scale.
    CHECKS.mkdir(parents=True, exist_ok=True)
    f = 640 / (y1 - y0)  # tile px per source px: the still 640 px tall
    tiles = [resized(end.crop((x0, y0, x1, y1)), (round((x1 - x0) * f), round((y1 - y0) * f)))]
    tiles += [resized(im, (round((bx1 - bx0) * f), round((by1 - by0) * f))) for im in kept]
    sheet_h = max(t.height for t in tiles)
    sheet = checker((sum(t.width for t in tiles) + 12 * len(tiles), sheet_h))
    x = 0
    for t in tiles:
        sheet.alpha_composite(t, (x, sheet_h - t.height))
        x += t.width + 12
    sheet.convert('RGB').save(CHECKS / f'{name}-check.png')

    size = tmp.stat().st_size
    verdict = 'ok' if max(d_start, d_end) <= MAX_DIFF else 'DRIFTS from the still'
    print(f'{name}: {cw}x{ch} {count} frames at {fps:g} fps, {"transparent" if alpha else f"backdrop {bg}"}; served {out_w}x{out_h}, {sent} frames, '
          f'{secs:.2f} s, {size / 1024:.0f} KB; diff start {d_start:.1f} end {d_end:.1f} loop {d_loop:.1f}: {verdict}')
    if verdict != 'ok' and not force:
        tmp.unlink()
        return None
    tmp.replace(CLIPS_OUT / f'{name}.webm')
    return {'src': f'clips/{name}.webm', 'x': round((bx0 - x0) / (x1 - x0), 4), 'y': round((by0 - y0) / (y1 - y0), 4),
            'w': round((bx1 - bx0) / (x1 - x0), 4), 'h': round((by1 - by0) / (y1 - y0), 4), 'secs': round(secs, 3), 'loop': loop}


def main():
    args = sys.argv[1:]
    scale = float(args[args.index('--scale') + 1]) if '--scale' in args else 0.8
    source = Path(args[args.index('--from') + 1]) if '--from' in args else CLIPS_IN
    options = {args[i + 1] for i, a in enumerate(args) if a in ('--scale', '--from') and i + 1 < len(args)}
    run(source, {a for a in args if not a.startswith('--') and a not in options}, scale, '--force' in args)


def sources(source, girl, role):
    """The clips of one pose in `source`, by name: its own ({girl}-{role}) and its gestures ({girl}-{role}-{move})."""
    found = {}
    for ext in ('mp4', 'mov', 'webm', 'mkv'):
        for p in sorted(source.glob(f'{girl}-{role}*.{ext}')):
            rest = p.stem[len(f'{girl}-{role}'):]
            if rest == '' or (rest[0] == '-' and rest[1:].isalpha()):
                found.setdefault(p.stem, p)
    return found


def order(clip):
    """A clip's place in clips.json: by role, the pose's own clip first, then its gestures by name."""
    role = clip.split('-')[0]
    return (ROLES.index(role), clip != role, clip)


def run(source, wanted, scale=0.8, force=False, crf=30):
    """Converts the clips in `source` (only those named in `wanted`, if any) and rewrites clips.json.
    tutti-frutti-drawn.py calls it on the clips it draws."""
    index_path = CLIPS_OUT / 'clips.json'
    index = json.loads(index_path.read_text()) if index_path.exists() else {}
    for girl in frames.GIRLS:
        for role in ROLES:
            for name, path in sources(source, girl, role).items():
                if wanted and name not in wanted:
                    continue
                clip = name[len(girl) + 1:]
                entry = convert(path, girl, clip, scale, force, crf)
                if entry:
                    index.setdefault(girl, {})[clip] = entry
                else:
                    index.get(girl, {}).pop(clip, None)
    # Only clips that are there, in the picker's and the roles' order.
    index = {g: {c: index[g][c] for c in sorted(index.get(g, {}), key=order)
                 if c.split('-')[0] in ROLES and (PUBLIC / index[g][c]['src']).exists()} for g in frames.GIRLS}
    index = {g: clips for g, clips in index.items() if clips}
    CLIPS_OUT.mkdir(parents=True, exist_ok=True)
    index_path.write_text(json.dumps(index, indent=1) + '\n', newline='\n')
    print(f'{sum(len(r) for r in index.values())} clips in {index_path.relative_to(REPO)}')


if __name__ == '__main__':
    main()
