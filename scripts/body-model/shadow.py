"""Step 7: what the body keeps from the floor it stands on.

The figure turns and its lamps do not, but a shadow this close under the
soles comes from the whole sky and turns with the figure. So one picture is
enough: how much sky each point of the turntable sees past the body.
"""
import numpy as np
from PIL import Image
from scipy import ndimage as ndi

from light import openness, scene
from mesh import both_sides, merged
from work import AXIS, BUILD, FLOOR, load

# Pixels along a side, and the millimetres they cover.
PIXELS = 112
SPAN = 1100.

if __name__ == '__main__':
    around = scene(*both_sides(*merged(
        [muscle.mesh for muscle in load('baked').values()] + [load('parts')['CORE'][:2]])))
    # A row is one depth, the first one behind the body.
    x, z = np.meshgrid(*[((np.arange(PIXELS) + .5) / PIXELS - .5) * SPAN] * 2)
    points = np.stack([x.ravel(), AXIS - z.ravel(), np.full(x.size, FLOOR - 1.5)], 1)
    up = np.repeat(np.array([[0, 0, 1.]]), len(points), 0)
    light = openness(around, points, up, 2048, 0.).reshape(PIXELS, PIXELS)
    light = ndi.gaussian_filter((light + light[:, ::-1]) / 2, .7)
    target = BUILD / 'body-shadow.webp'
    Image.fromarray(np.round(light * 255).astype(np.uint8)).save(target, quality=100, method=6)
    print(f'{target.name} {target.stat().st_size:,} bytes')
