"""Builds Deep Dive's sea mines (public/images/deep-dive/mine-*.webp) and Jackpot Reef's start
screen and trench walls (bg-jackpot-*.jpg, wall-jackpot-*.webp, trench.json) from the raw
deliveries in storage/app/art/deep-dive/. Prompts: docs/art/deep-dive-prompts.md.

    python -I scripts/art/process-deep-dive.py [--out DIR] [--mines | --trench]

Pillow only. Deep Dive's older art was made before this pipeline and is not built here: this
writes only the files above and leaves the rest of the folder alone.

The trench (see trench() below):
- bg-jackpot-{portrait,landscape}.jpg: the start screen. Its lowest rows turn into the first wall
  tile's top, over the water's colour, so the walls carry on from it without a seam.
- wall-jackpot-{zone}[-b]-{left,right}.webp: each wall tile's two cliffs, without the bare rock
  at the tile's top and bottom edges.
- wall-jackpot-joins-{left,right}.webp: those edges, one blended join per pair of tiles that can
  follow each other, stacked in one picture.
- trench.json: the sizes, the joins' order and the water colours, for the scene
  (resources/views/crash/scenes/dive/trench.blade.php).

- mine-{skin}.webp: the mine, dormant then armed, side by side in two equal frames. The armed
  half is shifted onto the dormant one, so only the light changes between them.
- mine-chain-{skin}.webp: whole links of the mooring chain, cut so it repeats seamlessly
  downward, at the mine's scale.
- mine-blast-{skin}.webp: the blast, 12 frames (the a sheet, then the b sheet) in a 6 x 2 grid of
  equal square cells. Each frame is re-centred on the blast's centre: the generator's cells are not
  exactly where its grid says. Jackpot Reef's comes on black and is turned into light on
  transparent; Gothic Nightmare's comes on magenta and is keyed.

It prints where the lamp, the body and the ring are in a mine frame, and how big the blast's flash
is in its cell. The dive scene's CSS uses those numbers
(resources/views/crash/scenes/dive/styles-mines.blade.php).
"""

import json
import sys
from pathlib import Path

from PIL import Image, ImageChops, ImageDraw, ImageFilter, ImageMath, ImageStat

sys.path.insert(0, str(Path(__file__).resolve().parent))
from artlib import Out, light, resized  # noqa: E402

REPO = Path(__file__).resolve().parents[2]
SRC = REPO / 'storage' / 'app' / 'art' / 'deep-dive'
OUT = Path(sys.argv[sys.argv.index('--out') + 1]) if '--out' in sys.argv else REPO / 'public' / 'images' / 'deep-dive'

SKINS = {'jackpot': {'blast_on': 'black'}, 'gothic': {'blast_on': 'magenta'}}
MINE_W = 320           # px, one mine frame's width
CHAIN_OF_RING = 0.85   # a chain link is this wide next to the mine's mooring ring
# Blast frames that spread evenly from the centre: re-centred on their own bounding box. The
# rising bubble columns (b2 to b5) are centred across only, and keep their row's height.
RADIAL = {0, 1, 2, 3, 4, 5, 6, 7}

out = Out(OUT)


def load(name):
    path = SRC / f'{name}.png'
    if not path.exists():
        raise FileNotFoundError(f'{path} is missing: deliver it as docs/art/deep-dive-prompts.md says')
    return Image.open(path).convert('RGB')


def background(im):
    """The flat background colour: the median of the image's outer rows and columns."""
    w, h = im.size
    edge = Image.new('RGB', (2 * w + 2 * h, 1))
    for i, box in enumerate([(0, 0, w, 1), (0, h - 1, w, h)]):
        edge.paste(im.crop(box), (i * w, 0))
    for i, box in enumerate([(0, 0, 1, h), (w - 1, 0, w, h)]):
        edge.paste(im.crop(box).rotate(90, expand=True), (2 * w + i * h, 0))
    return tuple(round(v) for v in ImageStat.Stat(edge).median)


def key(im, bg, lo=50, hi=170, despill=False):
    """A picture on flat magenta -> on transparent. How magenta a pixel is (min(r, b) - g) sets
    its alpha: opaque below lo, clear above hi. The colour is unmixed from the background
    (c = a * colour + (1 - a) * bg), so see-through parts (a gas bubble) keep their own colour
    and edges lose their pink. despill: for art with no violet in it, any magenta cast left
    (the generator tints glass with the magenta behind it) is taken out as well."""
    r, g, b = im.split()
    alpha = ImageChops.subtract(ImageChops.darker(r, b), g).point(
        lambda v: 255 if v <= lo else 0 if v >= hi else round(255 * (hi - v) / (hi - lo)))

    def unmix(c, m):
        return ImageMath.lambda_eval(
            lambda d: (d['float'](d['c']) * 255.0 - (255.0 - d['float'](d['a'])) * m) / d['max'](d['float'](d['a']), 1.0),
            c=c, a=alpha).convert('L')

    r, g, b = unmix(r, bg[0]), unmix(g, bg[1]), unmix(b, bg[2])
    if despill:
        cast = ImageChops.subtract(ImageChops.darker(r, b), g)
        r, b = ImageChops.subtract(r, cast), ImageChops.subtract(b, cast)
    rgba = Image.merge('RGBA', (r, g, b, alpha))
    clear = alpha.point(lambda v: 255 if v < 6 else 0)
    rgba.paste((0, 0, 0, 0), mask=clear)
    return rgba


def bbox(im, threshold=8):
    return im.getchannel('A').point(lambda v: 255 if v > threshold else 0).getbbox()


def shifted(im, dx, dy):
    moved = Image.new('RGBA', im.size)
    moved.paste(im, (dx, dy))
    return moved


def best_shift(fixed, moving, reach=8):
    """The (dx, dy) that lays `moving` onto `fixed` best, judged by their outlines."""
    fa, ma = fixed.getchannel('A'), moving.getchannel('A')
    best = None
    for dy in range(-reach, reach + 1):
        for dx in range(-reach, reach + 1):
            moved = Image.new('L', ma.size)
            moved.paste(ma, (dx, dy))
            cost = ImageStat.Stat(ImageChops.difference(fa, moved)).mean[0]
            if best is None or cost < best[0]:
                best = (cost, dx, dy)
    return best[1], best[2]


def rows(im, threshold=128):
    """Per row: (first, last) opaque column, or None."""
    a = im.getchannel('A').point(lambda v: 255 if v > threshold else 0)
    w, h = im.size
    found = []
    for y in range(h):
        box = a.crop((0, y, w, y + 1)).getbbox()
        found.append((box[0], box[2]) if box else None)
    return found


def mine(skin):
    """The two-frame mine sheet. Returns the frame's measurements (fractions of the frame)."""
    sheet = load(f'mine-{skin}')
    rgba = key(sheet, background(sheet))
    w, h = rgba.size
    dormant, armed = rgba.crop((0, 0, w // 2, h)), rgba.crop((w // 2, 0, w // 2 * 2, h))
    dx, dy = best_shift(dormant, armed)
    armed = shifted(armed, dx, dy)
    b1, b2 = bbox(dormant), bbox(armed)
    pad = 6
    box = (max(0, min(b1[0], b2[0]) - pad), max(0, min(b1[1], b2[1]) - pad),
           min(w // 2, max(b1[2], b2[2]) + pad), min(h, max(b1[3], b2[3]) + pad))
    dormant, armed = dormant.crop(box), armed.crop(box)
    fw, fh = dormant.size

    # Where the light is: what the arming changed, on top in the middle (the lamp; the horns
    # light up too, further out).
    diff = ImageChops.difference(dormant.convert('RGB'), armed.convert('RGB')).convert('L')
    x0 = round(fw * 0.36)
    lamp = diff.crop((x0, 0, round(fw * 0.64), round(fh * 0.3))).point(lambda v: 255 if v > 60 else 0).getbbox()
    lamp = (lamp[0] + x0, lamp[1], lamp[2] + x0, lamp[3])
    # The body: its widest row (the band, with the horns at both ends). The ring: the bottom rows.
    spans = rows(dormant)
    widths = [(s[1] - s[0]) if s else 0 for s in spans]
    body_y = max(range(fh), key=lambda y: widths[y])
    body_x = (spans[body_y][0] + spans[body_y][1]) / 2
    ring_rows = [s for s in spans[fh - fh // 9:] if s]
    ring_w = max(s[1] - s[0] for s in ring_rows)
    ring_x = sum((s[0] + s[1]) / 2 for s in ring_rows) / len(ring_rows)
    bottom = max(y for y in range(fh) if spans[y])

    k = MINE_W / fw
    size = (MINE_W, round(fh * k))
    pair = Image.new('RGBA', (size[0] * 2, size[1]))
    pair.paste(resized(dormant, size), (0, 0))
    pair.paste(resized(armed, size), (size[0], 0))
    out.save(pair, f'mine-{skin}.webp')
    found = {
        'frame': size, 'armed shifted by': (dx, dy),
        'lamp centre': (round((lamp[0] + lamp[2]) / 2 / fw, 3), round((lamp[1] + lamp[3]) / 2 / fh, 3)),
        'lamp size': round(max(lamp[2] - lamp[0], lamp[3] - lamp[1]) / fw, 3),
        'body centre': (round(body_x / fw, 3), round(body_y / fh, 3)),
        'body width': round(widths[body_y] / fw, 3),
        'ring': {'x': round(ring_x / fw, 3), 'bottom': round(bottom / fh, 3), 'width': round(ring_w / fw, 3)},
    }
    return found, ring_w * k  # the ring's width in the served frame, px


def period(widths, low=60):
    """The chain's repeat in rows: the shortest lag where its width profile matches itself
    about as well as anywhere, refined by the longest multiple of it that fits."""
    n = len(widths)
    mean = sum(widths) / n
    d = [v - mean for v in widths]

    def corr(lag):
        return sum(d[i] * d[i + lag] for i in range(n - lag)) / (n - lag)

    scores = {lag: corr(lag) for lag in range(low, n // 3)}
    top = max(scores.values())
    first = min(lag for lag, c in scores.items()
                if c >= 0.9 * top and c >= scores.get(lag - 1, c) and c >= scores.get(lag + 1, c))
    best = float(first)
    for times in range(2, n // first):
        around = range(round(best * times) - 3, round(best * times) + 4)
        lag = max((x for x in around if x < n - 40), key=corr, default=None)
        if lag is None:
            break
        best = lag / times
    return best


def chain(skin, ring_px):
    """A seamless downward-repeating strip of the chain, as wide as CHAIN_OF_RING of the ring."""
    sheet = load(f'mine-chain-{skin}')
    rgba = key(sheet, background(sheet))
    spans = rows(rgba)
    widths = [(s[1] - s[0]) if s else 0 for s in spans]
    p = period(widths)
    times = int((rgba.height - 8) // p)
    # Start at the narrowest row of the first repeat (the middle of an edge-on link), so the
    # strip begins with half a link that hides behind the mine's ring.
    y0 = min(range(2, int(p) + 2), key=lambda y: widths[y])
    y1 = y0 + round(times * p)
    while y1 > rgba.height - 2:
        times -= 1
        y1 = y0 + round(times * p)
    cols = [s for s in spans[y0:y1] if s]
    x0, x1 = min(s[0] for s in cols) - 4, max(s[1] for s in cols) + 4
    strip = rgba.crop((x0, y0, x1, y1))
    seam = ImageStat.Stat(ImageChops.difference(rgba.crop((x0, y0 - 2, x1, y0 + 3)).getchannel('A'),
                                                rgba.crop((x0, y1 - 2, x1, y1 + 3)).getchannel('A'))).mean[0]
    link_w = max(widths[y0:y1])
    k = CHAIN_OF_RING * ring_px / link_w
    size = (max(1, round(strip.width * k)), max(1, round(strip.height * k)))
    out.save(resized(strip, size), f'mine-chain-{skin}.webp')
    return {'size': size, 'links repeat every': round(p, 2), 'repeats': times, 'seam difference': round(seam, 1)}


def blast(skin, on):
    """The 12-frame blast in a 6 x 2 grid of square cells, every frame on the blast's centre."""
    frames = []
    for part in 'ab':
        sheet = load(f'mine-blast-{skin}-{part}')
        bg = background(sheet) if on == 'magenta' else None
        w, h = sheet.size
        for i in range(6):
            r, c = divmod(i, 3)
            cell = sheet.crop((round(c * w / 3), round(r * h / 2), round((c + 1) * w / 3), round((r + 1) * h / 2)))
            frames.append(light(cell) if on == 'black' else key(cell, bg, lo=30, hi=200, despill=True))
    boxes = [bbox(f, 24) for f in frames]
    shifts = []
    for i, (f, b) in enumerate(zip(frames, boxes)):
        cx, cy = f.width / 2, f.height / 2
        dx = cx - (b[0] + b[2]) / 2
        if i in RADIAL:
            dy = cy - (b[1] + b[3]) / 2
        else:
            row = range(i - i % 3, i - i % 3 + 3)
            mates = [j for j in row if j in RADIAL]
            dy = sum(cy - (boxes[j][1] + boxes[j][3]) / 2 for j in mates) / len(mates) if mates else 0.0
        shifts.append((round(dx), round(dy)))
    # The cell holds every frame around the centre, with a margin.
    half = max(max(cx - b[0] - s[0], b[2] + s[0] - cx, cy - b[1] - s[1], b[3] + s[1] - cy)
               for f, b, s in zip(frames, boxes, shifts) for cx, cy in [(f.width / 2, f.height / 2)])
    side = int(-(-(2 * half + 24) // 8) * 8)
    grid = Image.new('RGBA', (side * 6, side * 2))
    for i, (f, b, s) in enumerate(zip(frames, boxes, shifts)):
        piece = f.crop(b)
        x = round(side / 2 - f.width / 2 + b[0] + s[0])
        y = round(side / 2 - f.height / 2 + b[1] + s[1])
        grid.alpha_composite(piece, ((i % 6) * side + x, (i // 6) * side + y))
    out.save(grid, f'mine-blast-{skin}.webp', quality=86)
    flash = boxes[2]
    return {'cell': side, 'frame shifts': shifts,
            'flash width in its cell': round((flash[2] - flash[0]) / side, 3),
            'biggest frame in its cell': round(max(max(b[2] - b[0], b[3] - b[1]) for b in boxes) / side, 3)}


# ---------- The trench (Jackpot Reef) ----------
# The wall tiles, top to bottom of the dive, each in two takes (a, b) the scene alternates.
ZONES = ['reef', 'twilight', 'midnight', 'abyss']
TAKES = ['', '-b']
TILE_W = 1080          # px, a served tile's width: the screen's width in the game
EDGE = 0.05            # of a tile's height: the bare rock at its top and bottom (the edge rule)
# Each start screen's size, and the wall tiles' width on it, as a share of the screen's width. On
# a wide screen a tile as wide as the screen would show its coral twice the start screen's size.
STARTS = {'portrait': ((1080, 1920), 1.0), 'landscape': ((1920, 1080), 0.8)}
START_FADE = 0.06      # of the start screen's height, at most: where it turns into the first tile
START_BEND = 0.15      # of its height: where its cliff faces lean onto the tile's
BG_SPILL = 150         # this magenta and more is background, where it joins the middle ...
POCKET_SPILL = 200     # ... and anywhere at all from here on


def spill(im):
    """How magenta each pixel is: min(r, b) - g."""
    r, g, b = im.split()
    return ImageChops.subtract(ImageChops.darker(r, b), g)


def cut_wall(im):
    """A wall tile on magenta -> its two cliffs on transparent. Only magenta that is the open
    middle (joined to the centre line) or plainly magenta goes, so violet and pink coral stay
    whole; the cliffs' outlines get an alpha from how much magenta is mixed in, and lose it."""
    w, h = im.size
    m = tuple(round(v) for v in ImageStat.Stat(im.crop((w * 2 // 5, 0, w * 3 // 5, h))).median)
    sp = spill(im)
    # The middle, found on a quarter-size copy (fast), then taken at full size.
    q = 4
    coarse = sp.resize((w // q, h // q), Image.BOX).point(lambda v: 255 if v >= BG_SPILL else 0)
    for y in range(0, h // q, 16):
        if coarse.getpixel((w // q // 2, y)) == 255:
            ImageDraw.floodfill(coarse, (w // q // 2, y), 128)
    middle = coarse.point(lambda v: 255 if v == 128 else 0).resize((w, h), Image.NEAREST).filter(ImageFilter.MaxFilter(2 * q + 1))
    bg = ImageChops.darker(sp.point(lambda v: 255 if v >= BG_SPILL else 0), middle)
    bg = ImageChops.lighter(bg, sp.point(lambda v: 255 if v >= POCKET_SPILL else 0))
    rim = ImageChops.subtract(bg.filter(ImageFilter.MaxFilter(5)), bg)
    mixed = sp.point(lambda v: max(0, min(255, round(255 * (1 - v / max(1, spill_of(m)))))))
    alpha = Image.new('L', (w, h), 255)
    alpha.paste(mixed, mask=rim)
    alpha.paste(0, mask=bg)

    def unmix(c, mc):
        return ImageMath.lambda_eval(
            lambda d: (d['float'](d['c']) * 255.0 - (255.0 - d['float'](d['a'])) * mc) / d['max'](d['float'](d['a']), 1.0),
            c=c, a=alpha).convert('L')

    rgb = im.copy()
    rgb.paste(Image.merge('RGB', [unmix(c, mc) for c, mc in zip(im.split(), m)]), mask=rim)
    out_im = rgb.convert('RGBA')
    out_im.putalpha(alpha)
    out_im.paste((0, 0, 0, 0), mask=bg)
    return out_im


def spill_of(c):
    return max(0, min(c[0], c[2]) - c[1])


def smooth(t):
    t = max(0.0, min(1.0, t))
    return t * t * (3 - 2 * t)


def ramp(width, height, top=0.0, bottom=1.0):
    """A mask from `top` at its first row to `bottom` at its last, eased."""
    col = Image.new('L', (1, height))
    for y in range(height):
        col.putpixel((0, y), round(255 * (top + (bottom - top) * smooth((y + 0.5) / height))))
    return col.resize((width, height))


def edges(im, rows_from, rows_to, water=None):
    """Where the cliffs' inner faces are, as fractions of the width from each side, over some
    rows: on a cut-out, the first opaque pixel out from the middle; on a picture, the first
    pixel that is plainly not the water's colour (taken in the middle of each row)."""
    w = im.width
    found = []
    px = im.load()
    for y in range(rows_from, rows_to, max(1, (rows_to - rows_from) // 8)):
        if water is None:
            def solid(x):
                return px[x, y][3] >= 128
        else:
            wc = px[w // 2, y]

            def solid(x):
                return sum(abs(a - b) for a, b in zip(px[x, y][:3], wc)) >= 60
        x = w // 2
        while x > 0 and not solid(x):
            x -= 1
        left = (x + 1) / w
        x = w // 2
        while x < w - 1 and not solid(x):
            x += 1
        found.append((left, (w - x) / w))
    return (sum(f[0] for f in found) / len(found), sum(f[1] for f in found) / len(found))


def lean(im, rows, now, want):
    """The picture's lowest `rows` rows bent sideways, so the cliff faces, at `now` (fractions
    of the width from each side), reach `want` at the bottom edge: the rock is stretched or
    squeezed and the water between takes up the difference. Eased, so the faces lean gently."""
    w, h = im.size
    y0 = h - rows
    mesh = []
    step = 4
    for top in range(y0, h, step):
        bottom = min(h, top + step)

        def xs(y):
            t = smooth((y - y0) / rows)
            return [0, w * (now[0] + (want[0] - now[0]) * t), w / 2, w - w * (now[1] + (want[1] - now[1]) * t), w]

        src = [0, w * now[0], w / 2, w - w * now[1], w]
        dt, db = xs(top), xs(bottom)
        for i in range(4):
            # The destination box, and the source quad it comes from (corners: top left, bottom
            # left, bottom right, top right). The source x's are fixed per segment; where the
            # destination edges move, each row maps its own span onto the same source span.
            box = (round(dt[i]) if i else 0, top, round(dt[i + 1]) if i < 3 else w, bottom)
            # Inverse map at the box's corners: dest x -> source x, per row.
            def back(x, d):
                return src[i] + (x - d[i]) * (src[i + 1] - src[i]) / max(1e-6, d[i + 1] - d[i])
            quad = (back(box[0], dt), top, back(box[0], db), bottom, back(box[2], db), bottom, back(box[2], dt), top)
            mesh.append((box, quad))
    bent = im.transform(im.size, Image.MESH, mesh, Image.BICUBIC)
    out_im = im.copy()
    out_im.paste(bent.crop((0, y0, w, h)), (0, y0))
    return out_im


def trench():
    """Jackpot Reef's trench: the cut wall tiles and their joins, the start screens that turn
    into the first tile, and trench.json. Returns what it measured."""
    tiles = {}
    for zone in ZONES:
        for take in TAKES:
            raw = load(f'wall-jackpot-{zone}{take}')
            cut = cut_wall(raw)
            tiles[(zone, take)] = resized(cut, (TILE_W, round(raw.height * TILE_W / raw.width)))
    tile_h = next(iter(tiles.values())).height
    edge = round(tile_h * EDGE)
    found = {'tile': (TILE_W, tile_h), 'edge rows': edge, 'faces (top, bottom)': {}}
    for (zone, take), t in tiles.items():
        found['faces (top, bottom)'][zone + take] = (
            tuple(round(v, 3) for v in edges(t, 0, edge)), tuple(round(v, 3) for v in edges(t, tile_h - edge, tile_h)))

    # One width per side for every tile: the furthest any ledge reaches, and a little more.
    reach_l = max(t.getchannel('A').crop((0, 0, TILE_W // 2, tile_h)).point(lambda v: 255 if v > 8 else 0).getbbox()[2] for t in tiles.values())
    reach_r = TILE_W - min(t.getchannel('A').crop((TILE_W // 2, 0, TILE_W, tile_h)).point(lambda v: 255 if v > 8 else 0).getbbox()[0] + TILE_W // 2 for t in tiles.values())
    strip = {'left': min(TILE_W // 2, reach_l + 2), 'right': min(TILE_W // 2, reach_r + 2)}

    def side(t, name):
        return t.crop((0, 0, strip['left'], t.height)) if name == 'left' else t.crop((TILE_W - strip['right'], 0, TILE_W, t.height))

    # The bodies: each tile without its top and bottom edges.
    bodies = []
    for zone in ZONES:
        bodies.append([])
        for take in TAKES:
            files = {}
            for name in strip:
                files[name] = out.save(side(tiles[(zone, take)], name).crop((0, edge, strip[name], tile_h - edge)),
                                       f'wall-jackpot-{zone}{take}-{name}.webp', quality=84)
            bodies[-1].append(files)

    # The joins: a tile's bottom edge blending into the next one's top edge. A dive only goes
    # down, so a tile is followed by the other take of its zone, or by take a of a deeper zone.
    order = []
    for zi, zone in enumerate(ZONES):
        for ti, take in enumerate(TAKES):
            for zj in range(zi, len(ZONES)):
                for tj in ([1 - ti] if zj == zi else [0]):
                    order.append([zi, ti, zj, tj])
    joins = {}
    for name in strip:
        sheet = Image.new('RGBA', (strip[name], edge * len(order)))
        for n, (zi, ti, zj, tj) in enumerate(order):
            above = side(tiles[(ZONES[zi], TAKES[ti])], name).crop((0, tile_h - edge, strip[name], tile_h)).convert('RGBa')
            below = side(tiles[(ZONES[zj], TAKES[tj])], name).crop((0, 0, strip[name], edge)).convert('RGBa')
            sheet.paste(Image.composite(below, above, ramp(strip[name], edge)).convert('RGBA'), (0, n * edge))
        joins[name] = out.save(sheet, f'wall-jackpot-joins-{name}.webp', quality=84)

    # The start screens: their cliff faces lean onto the first tile's (reef, take a), and their
    # lowest rows turn into that tile's top over the water's colour, so its body follows on.
    first = tiles[('reef', '')]
    first_face = edges(first, edge, edge + 8)
    starts = {}
    for orient, (size, wide) in STARTS.items():
        pic = resized(load(f'bg-jackpot-{orient}'), size)
        w, h = size
        k = w * wide / TILE_W  # the tile's scale on this start screen
        # Where the tile's faces fall on this screen: its cliffs hug the screen's sides.
        face = tuple(f * wide for f in first_face)
        now = edges(pic, h - round(h * 0.05), h, water=True)
        pic = lean(pic, round(h * START_BEND), now, face)
        water = tuple(round(v) for v in ImageStat.Stat(pic.crop((w * 2 // 5, h - max(2, h // 100), w * 3 // 5, h))).median)
        fade = min(round(edge * k), round(h * START_FADE))
        scaled = resized(first, (round(TILE_W * k), round(tile_h * k)))
        y0, y1 = round(edge * k) - fade, round(edge * k)  # the tile's rows just above its body
        under = Image.new('RGBA', (w, fade), water + (255,))
        for name in strip:
            sw = round(strip[name] * k)
            x = 0 if name == 'left' else scaled.width - sw
            under.alpha_composite(scaled.crop((x, y0, x + sw, y1)), (0 if name == 'left' else w - sw, 0))
        band = Image.composite(under.convert('RGB'), pic.crop((0, h - fade, w, h)), ramp(w, fade))
        pic.paste(band, (0, h - fade))
        starts[orient] = {'file': out.save(pic, f'bg-jackpot-{orient}.jpg'), 'width': w, 'height': h, 'tile': wide,
                          'water': '#%02x%02x%02x' % water}
        found[f'start {orient}'] = {'faces were': tuple(round(v, 3) for v in now), 'now': tuple(round(v, 3) for v in face),
                                     'water': starts[orient]['water'], 'fade rows': fade}

    # Sizes in px of the served pictures. bodies[zone][take][side] and joins[side] are file names
    # in this folder; joins' order lists, per join in the sheet, [zone, take] above and below.
    data = {
        'tile': {'width': TILE_W, 'height': tile_h, 'edge': edge},
        'strip': strip,
        'zones': ZONES,
        'bodies': bodies,
        'joins': joins,
        'order': order,
        'start': starts,
    }
    (OUT / 'trench.json').write_text(json.dumps(data, indent=1) + '\n', encoding='utf-8', newline='\n')
    found['strip'] = strip
    found['joins'] = len(order)
    return found


def main():
    if '--trench' not in sys.argv:
        for skin, opts in SKINS.items():
            found, ring_px = mine(skin)
            print(f'mine-{skin}.webp', found)
            print(f'mine-chain-{skin}.webp', chain(skin, ring_px))
            print(f'mine-blast-{skin}.webp', blast(skin, opts['blast_on']))
    if '--mines' not in sys.argv:
        for key_, value in trench().items():
            print(key_, value)
    for name in sorted(p.name for p in OUT.glob('*') if p.name.startswith(('mine-', 'wall-jackpot-', 'bg-jackpot-', 'trench'))):
        print(f'  {name}: {(OUT / name).stat().st_size // 1024} KB')


if __name__ == '__main__':
    main()
