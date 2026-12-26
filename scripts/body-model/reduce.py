"""Step 3: every muscle at the density it is seen at.

The fibres leave the form here. As triangles they would take a hundred times
the bytes; step 4 brings them back as relief, out of the same scan.
"""
import numpy as np
from scipy.spatial import cKDTree

import zones
from field import Form
from form import ARM, NECK, jaw
from light import openness, scene
from mesh import Muscle, across, both_sides, cluster, decimate, merged, normals, smooth, unit
from work import load, save, say

# Triangles for all muscles of one side together. The outline of a calf at
# the closest zoom is what sets it, not the middle of a muscle.
BUDGET = 42_000


def weights(muscle, around, shell):
    """How much each vertex is worth: all of it where the eye gets to, a
    third where a muscle steps forward once its neighbour is ghosted, next
    to nothing on the side that faces the inside of the body."""
    seen = openness(around, muscle.vertices, muscle.normal, 24, 2.5)
    facing = (shell.outward(muscle.vertices) * muscle.normal).sum(1)

    return np.where(seen > .04, 1., np.where(facing > .15, .35, .08))


def true_normals(vertices, faces, full):
    """The full form's normals on the reduced one: what a thinned-out mesh
    computes for itself shades every triangle it lost."""
    own = normals(vertices, faces)
    distance, near = cKDTree(full.vertices).query(vertices, k=16)
    # A sheet has two sides a few millimetres apart: only the near one counts.
    same_side = np.einsum('ijk,ik->ij', full.normal[near], own) > .2
    share = same_side / (distance + .3)
    normal = (full.normal[near] * share[..., None]).sum(1)
    lost = share.sum(1) == 0
    normal[lost] = own[lost]

    return unit(normal).astype(np.float32)


def tucked(vertices, core):
    """Where a muscle runs out into the head, a hand or a foot, its last bit
    goes under the surface there instead of ending as a step on it."""
    x, y, z = vertices.T
    end = (x < ARM) & (z < 819) | (z < 97) | (np.abs(x) < NECK) & (z > jaw(y) + 4)
    height = core.height(vertices)
    above = end & (height > -1.2) & (height < 4.5)
    moved = vertices.copy()
    moved[above] -= core.outward(vertices)[above] * (height[above] + 1.2)[:, None]

    return moved.astype(np.float32)


def reduced(muscles, form):
    _, names = zones.resolve()
    core, shell = Form(form['core']), Form(form['shell'])
    shown = {structure: muscle for structure, muscle in muscles.items() if muscle.part not in ('BONES', 'FILL')}
    around = scene(*both_sides(*merged(
        [cluster(muscle.vertices[muscle.faces], 1.5) for muscle in shown.values()] + [form['body'][:2]])))
    say('scene')

    worth = {}
    share = {}
    for structure, muscle in shown.items():
        form_only = smooth(*muscle.mesh, 22)
        muscle = shown[structure] = Muscle(muscle.part, form_only, muscle.faces, normals(form_only, muscle.faces))
        worth[structure] = weights(muscle, around, shell)
        area = np.linalg.norm(across(*muscle.mesh), axis=1) / 2
        share[structure] = (area * worth[structure][muscle.faces].mean(1)).sum()
    say('visibility')

    done = {}
    for structure, muscle in shown.items():
        target = max(int(BUDGET * share[structure] / sum(share.values())), 160)
        vertices, faces = decimate(
            *muscle.mesh, target, np.maximum(worth[structure], .05),
            qualitythr=.35, boundaryweight=4., planarquadric=True, planarweight=.002)
        normal = true_normals(vertices, faces, muscle)
        done[structure] = Muscle(muscle.part, tucked(vertices, core), faces, normal)
        print(f'  {muscle.part:15s} {names[structure]:45s} {len(muscle.faces):7d} -> {len(faces):5d}')

    return done


if __name__ == '__main__':
    result = reduced(load('muscles'), load('form'))
    save('reduced', result)
    say(f'{sum(len(muscle.faces) for muscle in result.values())} triangles')
