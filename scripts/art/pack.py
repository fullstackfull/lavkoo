"""Turns the rendered scenes into the files the shop serves: WebP and AVIF, at full size and at the narrower widths the pages ask for.

usage: pack.py <folder of SCENE-CUT.png> <public/assets/lavkoo/beauty>
"""
import sys
from pathlib import Path

from PIL import Image

LADDER = (480, 960, 1600)

source, target = Path(sys.argv[1]), Path(sys.argv[2])
target.mkdir(parents=True, exist_ok=True)
for file in sorted(source.glob('[a-z]*-*.png')):
    picture = Image.open(file).convert('RGB')
    name = f'{file.stem}-{picture.width}x{picture.height}'
    if (target / f'{name}.avif').exists() and (target / f'{name}.avif').stat().st_mtime > file.stat().st_mtime:
        continue
    for width in [step for step in LADDER if step < picture.width] + [picture.width]:
        copy = picture if width == picture.width else picture.resize((width, round(picture.height * width / picture.width)), Image.LANCZOS)
        base = target / (name if width == picture.width else f'{name}.w{width}')
        copy.save(f'{base}.webp', quality=80, method=6)
        copy.save(f'{base}.avif', quality=62, speed=5)
