"""The Titan's poses on a flat key colour, the pictures his motion is drawn on
(docs/art/stones-of-the-titan-frame-prompts.md).

    python -I scripts/art/stones-of-the-titan-video-frames.py

Writes storage/app/art/stones-of-the-titan/video-in/titan-{pose}.png: each pose's picture
(round1/char-titan-{pose}.png, 1120 x 1680 with transparency) scaled to 1080 px wide and stood
BOTTOM px above the foot of a 1080 x 1920 frame of flat chroma-key green. All six poses share one
scale and one feet line, as the art does. The 9:16 frame is the one Gemini handed back pixel for
pixel in Tutti Frutti's drawings, and it leaves room above his halo for a flare or a roar. Green,
not magenta: the violet edges of his cloak sit close to magenta, and nothing of him is green.

Also titan-aim.png: the idle picture again at AIM_SCALE of that size, against the frame's right
edge with his soles on the same line, so there is green to his left for the sceptre he aims at the
reels (the win pose's drawings, titan-aim-N). Its place is exact (aim_place()), so idle's own
drawings line up with it too. Pillow only.
"""

from pathlib import Path

from PIL import Image, ImageChops

REPO = Path(__file__).resolve().parents[2]
ART = REPO / 'storage' / 'app' / 'art' / 'stones-of-the-titan'
OUT = ART / 'video-in'

SIZE = (1080, 1920)
BOTTOM = 100  # px of green below his picture's canvas (its own margin below his soles comes on top)
GREEN = (0, 255, 0)
POSES = ['idle', 'command', 'crush', 'roar', 'summon', 'waiting']
AIM_SCALE = 0.72  # of idle's size on its picture: about 380 px of green left of the sceptre
AIM_RIGHT = 1060  # px: where the right edge of his figure sits


def aim_place(idle):
    """Where the idle picture goes on the aim picture: (scale, x, y), so that a point (px, py) of
    titan-idle.png lands at (x + px * scale, y + py * scale). His figure's right edge comes to
    AIM_RIGHT and its lowest point stays where it is (the same feet line)."""
    r, g, b = idle.convert('RGB').split()
    key = ImageChops.multiply(ImageChops.multiply(g.point(lambda v: 255 if v > 200 else 0), r.point(lambda v: 255 if v < 80 else 0)),
                              b.point(lambda v: 255 if v < 80 else 0))
    _, _, x1, y1 = ImageChops.invert(key).getbbox()
    return AIM_SCALE, round(AIM_RIGHT - x1 * AIM_SCALE), round(y1 - y1 * AIM_SCALE)


def on_aim(picture, place):
    """An idle-sized picture (titan-idle.png or a drawing made from it) placed as on the aim picture."""
    scale, x, y = place
    frame = Image.new('RGB', SIZE, GREEN)
    frame.paste(picture.convert('RGB').resize((round(SIZE[0] * scale), round(SIZE[1] * scale)), Image.LANCZOS), (x, y))
    return frame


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
    idle = Image.open(OUT / 'titan-idle.png')
    place = aim_place(idle)
    on_aim(idle, place).save(OUT / 'titan-aim.png')
    print(f'{OUT.relative_to(REPO) / "titan-aim.png"}: idle at {place[0]} of its size, at ({place[1]}, {place[2]})')


if __name__ == '__main__':
    main()
