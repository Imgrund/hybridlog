"""The heart: the outside of its wall, with the vessels it hangs from.

The wall has an inner surface too, and the chamber walls between the two.
Nothing of that is ever seen, so the organ is filled first and only then
turned into a mesh. The grooves between the chambers stay: they are what
makes it a heart and not a potato.
"""
import numpy as np
from scipy import ndimage as ndi

from field import Form, blur, closing, distance, opening, solid
from mesh import read_stl

STEP = 1.2
LOW = np.array([-132., -196., 1124.])
HIGH = np.array([132., -12., 1376.])
# Where the trunk of the pulmonary artery parts, and how far around that it
# still belongs to the figure. The rest of it branches out into the lungs.
PARTING = np.array([30, -122, 1284])
REACH = 31


def heart(selection, names):
    shape = np.ceil((HIGH - LOW) / STEP).astype(int)
    x, y, z = np.meshgrid(*[LOW[k] + STEP * np.arange(shape[k]) for k in range(3)], indexing='ij', sparse=True)

    def grid(structure):
        return solid(read_stl(structure), LOW, shape, STEP)

    wall = grid(selection['HEART'][0])
    chambers = ndi.binary_fill_holes(closing(wall, 9., STEP))
    organ = closing(wall, 5., STEP) | (distance(chambers, STEP) < -5.)
    for structure in selection['VESSELS']:
        vessel = ndi.binary_fill_holes(closing(grid(structure), 3., STEP))
        if names[structure] == 'pulmonary artery':
            near = (x - PARTING[0]) ** 2 + (y - PARTING[1]) ** 2 + (z - PARTING[2]) ** 2 < REACH ** 2
            vessel = opening(vessel & near, 5., STEP)
        organ |= vessel

    return Form(blur(distance(ndi.binary_fill_holes(organ), STEP), 2., STEP), LOW, STEP)
