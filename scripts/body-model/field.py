"""Distance fields: forms as numbers on a grid, negative inside.

The two bodies around the muscles are computed rather than modelled, and in
a distance field that is arithmetic: a form grows by subtracting, two forms
merge by taking the smaller value, a gap closes by growing and shrinking.

The common grid covers the right half of the body and a hand's breadth past
its middle, so that nothing computed on it knows where the middle is.
"""
from functools import cached_property

import numpy as np
from edt import edt
from scipy import ndimage as ndi
from skimage import measure

from mesh import unit

STEP = 2.0
ORIGIN = np.array([-346., -262., -30.])
SHAPE = np.array([200, 170, 890])
# The layer at x = 0, and the coordinates of all layers, ready to compute with.
MIDDLE = 173
X = (ORIGIN[0] + STEP * np.arange(SHAPE[0]))[:, None, None]
Y = (ORIGIN[1] + STEP * np.arange(SHAPE[1]))[None, :, None]
Z = (ORIGIN[2] + STEP * np.arange(SHAPE[2]))[None, None, :]

FACES = ndi.generate_binary_structure(3, 1)


def crossed(corners, origin, shape, step):
    """The cells a surface runs through."""
    grid = np.zeros(shape, bool)
    corners = np.asarray(corners, np.float32)
    longest = np.max([np.linalg.norm(corners[:, k] - corners[:, (k + 1) % 3], axis=1) for k in range(3)], 0)
    # Every triangle is sampled as densely as its longest edge needs. At one
    # density for all of them the large ones leave gaps, and a form with a
    # gap has no inside.
    density = np.maximum(np.ceil(longest / (.6 * step)).astype(int), 1)
    for count in np.unique(density):
        some = corners[density == count]
        i, j = np.meshgrid(np.arange(count + 1), np.arange(count + 1))
        inside = i + j <= count
        i, j = i[inside] / count, j[inside] / count
        weights = np.stack([1 - i - j, i, j], 1).astype(np.float32)
        for first in range(0, len(some), 200_000):
            points = np.einsum('kc,tcx->ktx', weights, some[first:first + 200_000]).reshape(-1, 3)
            cells = np.floor((points - origin) / step + .5).astype(int)
            cells = cells[((cells >= 0) & (cells < shape)).all(1)]
            grid[cells[:, 0], cells[:, 1], cells[:, 2]] = True

    return grid


def enclosed(surface):
    """What a surface closes off from the outside, with the surface itself.
    It is thickened for the test and thinned again, so that a hairline gap
    does not let the outside in."""
    label, _ = ndi.label(~np.pad(ndi.binary_dilation(surface, FACES), 1))
    inside = (label != label[0, 0, 0])[1:-1, 1:-1, 1:-1]

    return ndi.binary_erosion(inside, FACES, border_value=1) | surface


def solid(corners, origin=ORIGIN, shape=SHAPE, step=STEP):
    """The inside of one structure, with its surface."""
    points = corners.reshape(-1, 3)
    low = np.maximum(np.floor((points.min(0) - origin) / step).astype(int) - 4, 0)
    high = np.minimum(np.ceil((points.max(0) - origin) / step).astype(int) + 5, shape)
    grid = np.zeros(shape, bool)
    if (high <= low).any():
        return grid

    grid[tuple(map(slice, low, high))] = enclosed(crossed(corners, origin + low * step, high - low, step))

    return grid


def distance(inside, step=STEP):
    """Millimetres to the surface of a solid, negative inside it."""
    inside = np.ascontiguousarray(inside)

    return (edt(~inside, anisotropy=(step,) * 3, parallel=8)
            - edt(inside, anisotropy=(step,) * 3, parallel=8))


def closing(inside, radius, step=STEP):
    """Gaps narrower than twice the radius filled."""
    return distance(distance(inside, step) <= radius, step) <= -radius


def opening(inside, radius, step=STEP):
    """Anything thinner than twice the radius gone."""
    return distance(distance(inside, step) <= -radius, step) <= radius


def blur(field, width, step=STEP):
    return ndi.gaussian_filter(np.asarray(field, np.float32), width / step, mode='nearest', truncate=3)


def joined(a, b, width):
    """Two forms as one, the crease between them filled over this width."""
    share = np.clip(.5 + .5 * (b - a) / width, 0, 1)

    return b * (1 - share) + a * share - width * share * (1 - share)


def ramp(value, start, end):
    return np.clip((value - start) / (end - start), 0, 1)


def easing(value, width):
    """Zero below zero and rising after it, without a crease in between."""
    return width * np.logaddexp(0, value / width)


def mirrored(field):
    """The layers past the middle, filled from the ones before it."""
    field = field.copy()
    past = SHAPE[0] - 1 - MIDDLE
    field[MIDDLE + 1:] = field[MIDDLE - 1:MIDDLE - 1 - past:-1]

    return field


def full(field):
    """Both halves, for what has to see the body from side to side."""
    return np.concatenate([field[:MIDDLE + 1], field[MIDDLE - 1::-1]], 0)


class Form:
    """A field that can be asked: how far off is the surface, and which way
    is out."""

    def __init__(self, values, origin=ORIGIN, step=STEP):
        self.values = np.asarray(values, np.float32)
        self.origin = origin
        self.step = step

    @cached_property
    def slopes(self):
        return np.gradient(self.values, self.step)

    def _at(self, values, points):
        return ndi.map_coordinates(values, ((points - self.origin) / self.step).T, order=1, mode='nearest')

    def height(self, points):
        """Millimetres above the surface, negative inside."""
        return self._at(self.values, points)

    def slope(self, points):
        return np.stack([self._at(slope, points) for slope in self.slopes], 1)

    def outward(self, points):
        """The normal of the form, on its surface and off it."""
        vectors = self.slope(points)
        # On the middle the two halves have to agree.
        vectors[np.abs(points[:, 0]) < 1e-3, 0] = 0

        return unit(vectors)

    def surface(self):
        """The mesh along the zero of the field."""
        vertices, faces, _, _ = measure.marching_cubes(self.values, 0., spacing=(self.step,) * 3)

        return vertices + self.origin, faces.astype(np.int32)
