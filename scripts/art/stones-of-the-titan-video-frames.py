"""The Titan's poses on a flat key colour, the pictures his motion is drawn on
(docs/art/stones-of-the-titan-frame-prompts.md).

    python -I scripts/art/stones-of-the-titan-video-frames.py

Writes storage/app/art/stones-of-the-titan/video-in/titan-{pose}.png: each pose's picture
(round1/char-titan-{pose}.png, 1120 x 1680 with transparency) scaled to 1080 px wide and stood
BOTTOM px above the foot of a 1080 x 1920 frame of flat chroma-key green. All six poses share one
scale and one feet line, as the art does. The 9:16 frame is the one Gemini handed back pixel for
pixel in Tutti Frutti's drawings, and it leaves room above his halo for a flare or a roar. Green,
not magenta: the violet edges of his cloak sit close to magenta, and nothing of him is green.
Pillow only.
"""

from pathlib import Path

from PIL import Image

REPO = Path(__file__).resolve().parents[2]
ART = REPO / 'storage' / 'app' / 'art' / 'stones-of-the-titan'
OUT = ART / 'video-in'

SIZE = (1080, 1920)
BOTTOM = 100  # px of green below his picture's canvas (its own margin below his soles comes on top)
GREEN = (0, 255, 0)
POSES = ['idle', 'command', 'crush', 'roar', 'summon', 'waiting']


def main():
    OUT.mkdir(parents=True, exist_ok=True)
    for pose in POSES:
        im = Image.open(ART / 'round1' / f'char-titan-{pose}.png').convert('RGBA')
        top = im.getchannel('A').getextrema()[1]
        if 0 < top < 255:  # the tool's alpha tops out at 254: solid stone would let a trace of green through
            im.putalpha(im.getchannel('A').point(lambda v: min(255, round(v * 255 / top))))
        im = im.resize((SIZE[0], round(im.height * SIZE[0] / im.width)), Image.LANCZOS)
        frame = Image.new('RGBA', SIZE, GREEN + (255,))
        frame.alpha_composite(im, (0, SIZE[1] - BOTTOM - im.height))
        frame.convert('RGB').save(OUT / f'titan-{pose}.png')
        print(f'{OUT.relative_to(REPO) / f"titan-{pose}.png"}: {SIZE[0]} x {SIZE[1]}')


if __name__ == '__main__':
    main()
