"""The pictures of the letters: the lit grounds a letter opens on, our own things on them, and the torn edge of its receipt.

    python3 scripts/art/letters.py        writes public/assets/lavkoo/mail/{ground-*.jpg,scene-*.png,edge*.png}

Mail programs draw no SVG and the older ones no WebP: hence JPEG grounds that end in the exact green under them, and the still scenes as small PNG.
"""
import os
import subprocess
from pathlib import Path

import numpy as np
from PIL import Image, ImageDraw, ImageFilter

ROOT = Path(__file__).resolve().parents[2]
OUT, SCENES = ROOT / 'public/assets/lavkoo/mail', ROOT / 'public/assets/lavkoo/scenes'
WIDTH, HEIGHT = 1200, 500
NIGHT, LEAF, SAND, IVORY = (5, 42, 28), (24, 96, 68), (236, 205, 152), (247, 244, 234)
UNDER = (28, 88, 62)
SHELF = 424
THINGS = ['bag_full', 'bell', 'candle_out', 'card', 'chat', 'door', 'gift', 'hourglass', 'lock', 'megaphone', 'parcel', 'parcel_open', 'receipt', 'rings', 'rings_apart', 'shelf', 'ticket', 'van']


def blank():
    return np.ones((HEIGHT, WIDTH, 3)) * np.array(NIGHT)


def mask(draw, blur=0.0):
    big = Image.new('L', (WIDTH * 2, HEIGHT * 2), 0)
    draw(ImageDraw.Draw(big))
    small = big.resize((WIDTH, HEIGHT), Image.LANCZOS)
    return np.asarray(small.filter(ImageFilter.GaussianBlur(blur)) if blur else small, float)[..., None] / 255


def lay(ground, shape, colour, strength=1.0):
    return ground + (np.array(colour) - ground) * shape * strength


def arch(x, top, half, foot=SHELF):
    def draw(pen):
        pen.ellipse([2 * (x - half), 2 * top, 2 * (x + half), 2 * (top + 2 * half)], fill=255)
        pen.rectangle([2 * (x - half), 2 * (top + half), 2 * (x + half), 2 * foot], fill=255)
    return draw


def rim(shape_of, x, top, half, line):
    outer, inner = mask(shape_of(x, top, half)), mask(shape_of(x, top + line, half - line))
    return np.clip(outer - inner, 0, 1)


def down(start, stop):
    return np.clip((np.arange(HEIGHT)[:, None, None] - start) / (stop - start), 0, 1)


def cone(ground, strength, spread=330, colour=SAND):
    beam = mask(lambda pen: pen.polygon([(2 * 560, 0), (2 * 640, 0), (2 * (600 + spread), 2 * SHELF), (2 * (600 - spread), 2 * SHELF)], fill=255), 26)
    return lay(ground, beam * (1 - .72 * down(0, SHELF)), colour, strength)


def shelf(ground, strength=1.0, half=300):
    pool = mask(lambda pen: pen.ellipse([2 * (600 - half), 2 * (SHELF - 26), 2 * (600 + half), 2 * (SHELF + 34)], fill=255), 14)
    ground = lay(ground, pool, SAND, .34 * strength)
    line = mask(lambda pen: pen.rounded_rectangle([2 * (600 - half), 2 * SHELF, 2 * (600 + half), 2 * (SHELF + 5)], 5, fill=255), .6)
    return lay(ground, line, SAND, .82 * strength)


def write(name, ground):
    ground = lay(ground, down(SHELF + 14, HEIGHT - 6), NIGHT)
    ground = lay(ground, 1 - down(0, 40), NIGHT, .9)
    grain = np.random.default_rng(7).normal(0, .9, (HEIGHT, WIDTH, 1))
    grain[-6:] = 0
    Image.fromarray(np.clip(ground + grain, 0, 255).astype('uint8')).save(OUT / f'ground-{name}.jpg', quality=80, optimize=True, progressive=True)


def niche():
    """One arch, lit from above: something of the shop's stands in it."""
    g = lay(blank(), mask(arch(600, 60, 176)), LEAF, .75)
    g = lay(g, mask(arch(600, 60, 176)) * (1 - down(60, SHELF)), SAND, .20)
    g = lay(g, rim(arch, 600, 60, 176, 3), SAND, .7)
    return shelf(cone(g, .26))


def round_():
    """Rings around the one thing that opens something: a code, a new password."""
    g = blank()
    ring = lambda half: (lambda x, top, h: (lambda pen: pen.ellipse([2 * (600 - half + 190 - h), 2 * (236 - half + 190 - h), 2 * (600 + half - 190 + h), 2 * (236 + half - 190 + h)], fill=255)))
    g = lay(g, mask(ring(190)(0, 0, 190)), LEAF, .8)
    g = lay(g, mask(ring(190)(0, 0, 190)) * (1 - down(40, 400)), SAND, .18)
    for half, strength in ((190, .8), (238, .36), (292, .2), (352, .11)):
        g = lay(g, np.clip(mask(ring(half)(0, 0, 190)) - mask(ring(half - 2.5)(0, 0, 190)), 0, 1), SAND, strength)
    for turn in range(48):
        angle = turn * np.pi / 24
        x, y = 600 + 214 * np.cos(angle), 236 + 214 * np.sin(angle)
        g = lay(g, mask(lambda pen: pen.ellipse([2 * (x - 2.2), 2 * (y - 2.2), 2 * (x + 2.2), 2 * (y + 2.2)], fill=255)), SAND, .55 if turn % 4 else 1)
    return cone(g, .16, 240)


def dusk():
    """The arch when its lamp is out: only its line is left."""
    g = lay(blank(), mask(arch(600, 60, 176)), LEAF, .18)
    g = lay(g, rim(arch, 600, 60, 176, 2.5), IVORY, .34)
    g = lay(g, mask(lambda pen: pen.ellipse([2 * 430, 2 * 250, 2 * 770, 2 * 470], fill=255), 60), LEAF, .5)
    return shelf(g, .5)


def lamp():
    """All the light there is, for what was given: rays from behind the thing."""
    g = blank()
    y, x = np.mgrid[0:HEIGHT, 0:WIDTH]
    angle, far = np.arctan2(y - 270, x - 600), np.hypot(x - 600, y - 270)
    rays = (np.clip(np.cos(angle * 26), 0, 1) ** 1.4)[..., None] * np.clip(1 - far / 620, 0, 1)[..., None]
    glow = np.clip(1 - far / 430, 0, 1)[..., None] ** 1.5
    g = lay(g, np.clip(1 - far / 640, 0, 1)[..., None], LEAF, .75)
    g = lay(g, rays, SAND, .2)
    g = lay(g, glow, SAND, .62)
    return shelf(g, 1, 260)


def street():
    """Arches side by side, the middle one open: the shops of the house."""
    g = blank()
    for x, half, strength in ((96, 82, .28), (292, 96, .46), (908, 96, .46), (1104, 82, .28)):
        top = SHELF - 110 - 2 * half
        g = lay(g, mask(arch(x, top, half)), LEAF, strength)
        g = lay(g, rim(arch, x, top, half, 2.5), SAND, strength)
    g = lay(g, mask(arch(600, 52, 178)), LEAF, .85)
    g = lay(g, mask(arch(600, 52, 178)) * (1 - down(60, SHELF)), SAND, .3)
    g = lay(g, rim(arch, 600, 52, 178, 3), SAND, .8)
    return shelf(cone(g, .14, 200), 1, 590)


def things():
    """Laid on the green of the arch where they are translucent, so that eight bits a point are enough (needs ImageMagick's convert)."""
    for name in THINGS:
        picture = Image.open(SCENES / f'{name}.webp').convert('RGBA')
        picture = picture.crop(picture.getbbox())
        picture.thumbnail((360, 292), Image.LANCZOS)
        place = Image.new('RGBA', (360, 292), (0, 0, 0, 0))
        place.alpha_composite(picture, ((360 - picture.width) // 2, 292 - picture.height - (56 if name.startswith('rings') else 0)))
        picture = place
        flat = Image.alpha_composite(Image.new('RGBA', picture.size, (*UNDER, 255)), picture)
        flat.putalpha(picture.getchannel('A').point(lambda alpha: 255 if alpha > 24 else 0))
        rough = OUT / f'scene-{name}-rough.png'
        flat.save(rough)
        subprocess.run(['convert', rough, '-strip', '-dither', 'FloydSteinberg', '-colors', '255', f"PNG8:{OUT / f'scene-{name}.png'}"], check=True)
        rough.unlink()


def edge(name, colour):
    """The torn foot of a paper receipt, one tile that repeats."""
    tile = Image.new('RGBA', (24 * 4, 12 * 4), (*colour, 0))
    ImageDraw.Draw(tile).polygon([(0, 0), (96, 0), (96, 4), (48, 46), (0, 4)], fill=(*colour, 255))
    tile.resize((24, 12), Image.LANCZOS).save(OUT / f'{name}.png', optimize=True)


for name, ground in {'niche': niche, 'round': round_, 'dusk': dusk, 'lamp': lamp, 'street': street}.items():
    write(name, ground())
things()
example = Image.open(ROOT / 'public/assets/lavkoo/beauty/skincare-square-800x800.webp').convert('RGB')
example.resize((160, 160), Image.LANCZOS).crop((8, 8, 152, 152)).resize((144, 144), Image.LANCZOS).save(OUT / 'example.jpg', quality=82, optimize=True)
edge('edge', (247, 243, 231))
edge('edge-night', (18, 58, 42))
print(sum(os.path.getsize(f) for f in OUT.glob('*')) // 1024, 'KB')
