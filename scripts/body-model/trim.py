"""Step 1: the structures of the right side as a body shows them.

Crumbs off, everything that belongs into a hand or a foot cut at the wrist
and the ankle, and two sheets cut back that hide the muscle under them.
"""
import numpy as np
from scipy import ndimage as ndi

import zones
from mesh import Muscle, clip, pieces, read_stl, weld
from work import save, say

WRIST = 804.
ANKLE = 78.


def rectus_edge(vertices):
    """How far out the straight abdominal muscle reaches, height by height."""
    heights = np.arange(vertices[:, 2].min(), vertices[:, 2].max(), 6.)
    edge = [np.percentile(vertices[np.abs(vertices[:, 2] - height) < 7, 0], 1.5) for height in heights]

    return heights, ndi.gaussian_filter1d(np.array(edge), 3, mode='nearest')


def trimmed():
    selection, names = zones.resolve()
    muscles = {
        structure: Muscle(part, *pieces(*weld(read_stl(structure), 1e-2)))
        for part, structures in selection.items() if part not in ('SKIN', 'HEART', 'VESSELS')
        for structure in structures
    }
    say(f'{len(muscles)} structures, {sum(len(muscle.faces) for muscle in muscles.values())} triangles')

    def cut(structure, height):
        muscle = muscles[structure]
        kept = clip(*muscle.mesh, height(*muscle.vertices.T))
        muscles[structure] = Muscle(muscle.part, *pieces(*kept, share=.05))

    # The oblique goes on as a tendon sheet over the whole rectus. Left there,
    # it paints the abdomen in its own load and hides the abdominals'.
    heights, edge = rectus_edge(muscles[selection['ABS'][0]].vertices)
    front = -90
    cut(selection['OBLIQUES'][0], lambda x, y, z: np.maximum(
        np.where(y > front, -50, x - (np.interp(z, heights, edge) + 5.)), -50))

    # The lat's sheet does the same to the erectors beside the lower spine.
    lat = next(s for s in selection['UPPER_BACK'] if 'latissimus' in names[s])
    cut(lat, lambda x, y, z: x + np.interp(z, [900, 960, 1010, 1165, 1190], [80, 80, 72, 8, 0]))

    for structure in selection['FOREARM']:
        if muscles[structure].vertices[:, 2].min() < WRIST:
            cut(structure, lambda x, y, z: WRIST - z)
    for structure in selection['NONE'] + selection['FILL']:
        if muscles[structure].vertices[:, 2].min() < 60:
            cut(structure, lambda x, y, z: ANKLE - z)

    return muscles


if __name__ == '__main__':
    save('muscles', trimmed())
    say('trimmed')
