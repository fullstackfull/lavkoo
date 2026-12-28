"""Gives a rendered cloth more colour than its render had: its light and shade are kept and laid along a row of LAVKOO's own colours, from the shade to the light.

usage: tone.py sage <SCENE-CUT-WIDTHxHEIGHT.webp> … <folder for the .png that pack.py packs>
"""
import sys
from pathlib import Path

import numpy
from PIL import Image

TONES = {'sage': [(0, '#7ca588'), (.3, '#a2c2a6'), (.62, '#c7dac2'), (.86, '#ecebd3'), (1, '#fbf0d9')]}
SMOOTH = 5

tone, *pictures, target = sys.argv[1:]
places = [place for place, _ in TONES[tone]]
colours = numpy.array([[int(colour[at:at + 2], 16) for at in (1, 3, 5)] for _, colour in TONES[tone]], float)
for file in map(Path, pictures):
    light = numpy.asarray(Image.open(file).convert('RGB')).astype(float) @ [.2126, .7152, .0722]
    for axis in (0, 1, 0, 1):
        light = numpy.apply_along_axis(lambda line: numpy.convolve(numpy.pad(line, SMOOTH, 'edge'), numpy.ones(2 * SMOOTH + 1) / (2 * SMOOTH + 1), 'valid'), axis, light)
    low, high = numpy.percentile(light, [1, 99.5])
    light = numpy.clip((light - low) / (high - low), 0, 1)
    light = light * light * (3 - 2 * light) * .55 + light * .45
    toned = numpy.stack([numpy.interp(light, places, colours[:, part]) for part in range(3)], -1)
    Image.fromarray(toned.round().astype('uint8')).save(Path(target) / f"{file.stem.rsplit('-', 1)[0]}.png")
