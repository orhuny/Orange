"""Poseidon's and the Queen Bee's poses on a flat key colour: the pictures their motion is drawn on
(docs/art/trident-of-poseidon-frame-prompts.md, docs/art/sugar-orchard-frame-prompts.md).

    python -I scripts/art/host-video-frames.py [poseidon] [queen]

Writes storage/app/art/{game}/video-in/{host}-{pose}.png: each pose's raw picture (1024 x 1536
with transparency) at one scale, at one place, in a 1080 x 1920 frame of flat key colour. The
9:16 frame is the one Gemini hands back pixel for pixel (Tutti Frutti's and the Titan's drawings).
All of a host's poses share the scale and the place, as the art does, so a drawing of one pose
lines up with the others.

- Poseidon on magenta (#FF00FF): his water, tattoos and scales run through cyan into green, and
  nothing of him is near magenta. His picture fills its canvas from edge to edge (his open palm
  touches the right edge), so it goes in smaller, with magenta room to his right for a pointing
  finger and above him for a lifted trident.
- The Queen on green (#00FF00): nothing of her is green or magenta, and green keeps clear of her
  pink lips. Her picture has room around her already: full width, with BOTTOM px below it, as the
  Titan's.

place(host) is where the raw picture goes: (scale, x, y), so a point (px, py) of the raw picture
lands at (x + px * scale, y + py * scale). The combiner reads it from here. Pillow only.
"""

import sys
from pathlib import Path

from PIL import Image

REPO = Path(__file__).resolve().parents[2]
SIZE = (1080, 1920)
BOTTOM = 100  # px of key colour below the Queen's canvas (her own margin below her comes on top)

HOSTS = {
    'poseidon': {
        'art': REPO / 'storage' / 'app' / 'art' / 'trident-of-poseidon',
        'raw': 'round1',
        'key': (255, 0, 255),
        'poses': ['idle', 'point', 'strike', 'roar', 'summon', 'waiting'],
        # 960 px wide (of 1024): about 100 px of magenta right of his palm and 360 above his trident.
        'scale': 960 / 1024, 'x': 20, 'top': 360,
    },
    'queen': {
        'art': REPO / 'storage' / 'app' / 'art' / 'sugar-orchard',
        'raw': 'round4',
        'key': (0, 255, 0),
        'poses': ['idle', 'waiting', 'cheer', 'wow', 'honey', 'kiss'],
        'scale': SIZE[0] / 1024, 'x': 0, 'top': None,
    },
}


def place(host):
    """(scale, x, y) of the raw 1024 x 1536 picture on the frame."""
    h = HOSTS[host]
    s = h['scale']
    y = h['top'] if h['top'] is not None else SIZE[1] - BOTTOM - round(1536 * s)
    return s, h['x'], y


def solid(im):
    """The tool's alpha tops out at 254: solid parts would let a trace of the key through."""
    top = im.getchannel('A').getextrema()[1]
    if 0 < top < 255:
        im.putalpha(im.getchannel('A').point(lambda v: min(255, round(v * 255 / top))))
    return im


def main():
    hosts = [a for a in sys.argv[1:] if a in HOSTS] or list(HOSTS)
    for host in hosts:
        h = HOSTS[host]
        out = h['art'] / 'video-in'
        out.mkdir(parents=True, exist_ok=True)
        s, x, y = place(host)
        for pose in h['poses']:
            raw = h['art'] / h['raw'] / f'char-{host}-{pose}.png'
            im = solid(Image.open(raw).convert('RGBA'))
            im = im.resize((round(im.width * s), round(im.height * s)), Image.LANCZOS)
            frame = Image.new('RGBA', SIZE, h['key'] + (255,))
            frame.alpha_composite(im, (x, y))
            frame.convert('RGB').save(out / f'{host}-{pose}.png')
            print(f'{(out / f"{host}-{pose}.png").relative_to(REPO)}: {SIZE[0]} x {SIZE[1]}, at {s:.4f} of its size, at ({x}, {y})')


if __name__ == '__main__':
    main()
