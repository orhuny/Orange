"""Start (and end) frames for Tutti Frutti's girl videos (docs/art/tutti-frutti-video-prompts.md).

    python -I scripts/art/tutti-frutti-video-frames.py

Writes storage/app/art/tutti-frutti/video-in/{girl}-{role}.png: each pose of each girl at
1080 x 1920 (9:16, the shape video tools make) on her key colour, a flat backdrop that is keyed out
again once the clip comes back. Every frame of a girl has the same scale and feet line as the game
draws her (the deliveries are all 1024 x 1536 at one scale), so a clip that starts and ends on its
frame can take the place of the still without a jump. The roles and their sources are the game's
(scripts/art/process-tutti-frutti.py GIRLS), plus `reveal`, the end frame of the 18+ reveal clip.
Pillow only.
"""

from pathlib import Path

from PIL import Image

REPO = Path(__file__).resolve().parents[2]
ART = REPO / 'storage' / 'app' / 'art' / 'tutti-frutti'
OUT = ART / 'video-in'

SIZE = (1080, 1920)
TOP, BOTTOM = 220, 80  # room above her raised arms, and below her soles
GREEN, MAGENTA = (0, 255, 0), (255, 0, 255)
# Her key colour: as far from her outfit as it gets (lime, turquoise and yellow would key out on green).
KEY = {'jade': MAGENTA, 'marina': MAGENTA, 'stella': MAGENTA}

ROLES = ['idle', 'win', 'kiss', 'tease', 'dance', 'party', 'waiting']
GIRLS = ['bella', 'marina', 'aurora', 'stella', 'rosa', 'gemma', 'jade', 'celeste', 'luna', 'perla']
# Bella's and Marina's poses from round 1 under their own names (process-tutti-frutti.py GIRLS).
OWN = {
    'bella': {'idle': ('round1', 'char-bella-idle'), 'win': ('round1', 'char-bella-wink'), 'kiss': ('round1', 'char-bella-kiss'),
              'tease': ('round2', 'char-bella-tease'), 'dance': ('round1', 'char-bella-dance'), 'party': ('round1', 'char-bella-party'),
              'waiting': ('round1', 'char-bella-waiting')},
    'marina': {'idle': ('round1', 'char-marina-idle'), 'win': ('round1', 'char-marina-cheer'), 'kiss': ('round2', 'char-marina-kiss'),
               'tease': ('round1', 'char-marina-shake'), 'dance': ('round1', 'char-marina-dance'), 'party': ('round1', 'char-marina-party'),
               'waiting': ('round1', 'char-marina-waiting')},
}


def frame(source: Path, key: tuple[int, int, int]) -> Image.Image:
    im = Image.open(source).convert('RGBA')
    w = SIZE[0]
    h = SIZE[1] - TOP - BOTTOM
    if abs(im.width / im.height - w / h) > 0.01:
        raise SystemExit(f'{source}: {im.width} x {im.height} is not 2:3 like the other poses')
    im = im.resize((w, h), Image.LANCZOS)
    out = Image.new('RGBA', SIZE, (*key, 255))
    out.alpha_composite(im, (0, TOP))
    return out.convert('RGB')


def main() -> None:
    OUT.mkdir(parents=True, exist_ok=True)
    made = 0
    for girl in GIRLS:
        sources = {role: OWN.get(girl, {}).get(role, ('round2', f'char-{girl}-{role}')) for role in ROLES}
        sources['reveal'] = ('round3', f'char-{girl}-reveal')
        for role, (round_, name) in sources.items():
            path = ART / round_ / f'{name}.png'
            if not path.exists():
                print(f'skip {girl}-{role}: no {path.relative_to(ART)}')
                continue
            frame(path, KEY.get(girl, GREEN)).save(OUT / f'{girl}-{role}.png', optimize=True)
            made += 1
    print(f'{made} frames in {OUT}')


if __name__ == '__main__':
    main()
