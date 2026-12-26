"""Step 5: core, shell and heart at the density they are drawn at, and from
where each zone is seen."""
import numpy as np

import zones
from field import MIDDLE, ORIGIN, STEP, Form
from heart import heart
from light import openness, scene
from mesh import across, both_sides, decimate, merged, pieces, shared, unit
from work import load, save, say

CORE, SHELL, HEART = 9_000, 12_000, 5_200
# The figure is measured from 24 sides, a step every fifteen degrees.
SIDES = 24
ANCHORS = 5


def beneath(vertices, faces, muscles, core, clear=1.6, reach=5., rounds=5):
    """The core pushed back under every muscle it broke through when it lost
    its triangles.

    A muscle lying flat and just below the core belongs above it. One whose
    flank dives past the core is a gap between two muscles, and there the
    core is meant to show.
    """
    around = scene(*muscles)
    facing = unit(across(*muscles))
    # Corners, middles of edges and points across each triangle.
    spots = [(1, 1, 1), (1, 1, 0), (0, 1, 1), (1, 0, 1), (4, 1, 1), (1, 4, 1), (1, 1, 4),
             (2, 2, 1), (1, 2, 2), (2, 1, 2)]
    vertices = vertices.copy()
    for _ in range(rounds):
        normal = core.outward(vertices)
        flat = unit(across(vertices, faces))
        a, b, c = (vertices[faces[:, k]] for k in range(3))
        points = np.concatenate([vertices] + [(a * i + b * j + c * k) / (i + j + k) for i, j, k in spots])
        out = np.concatenate([normal] + [flat] * len(spots)).astype(np.float32)

        hit = around.run(points.astype(np.float32), -out, output=True)
        found = (hit['primID'] >= 0) & (hit['tfar'] < reach)
        level = (facing[np.maximum(hit['primID'], 0)] * out).sum(1) > .75
        push = np.where(found & level, hit['tfar'] + clear, 0.)
        if not push.any():
            break

        need = push[:len(vertices)].copy()
        for spot in np.split(push[len(vertices):], len(spots)):
            for k in range(3):
                np.maximum.at(need, faces[:, k], spot)
        vertices -= normal * need[:, None].astype(np.float32)
        vertices[np.abs(vertices[:, 0]) < 1., 0] = 0

    return vertices


def closed(vertices, faces):
    """The open edge back on the middle, where the mirror image takes over."""
    edge = np.asarray((shared(len(vertices), faces) == 1).sum(1)).ravel() > 0
    vertices[edge, 0] = 0

    return vertices, faces


def bodies(form, muscles):
    """Vertices, faces, normals and light of the three parts without a zone."""
    core, shell = Form(form['core']), Form(form['shell'])
    done = {}

    vertices, faces, normal = form['body']
    around = scene(*both_sides(*merged([muscles, (vertices, faces)])))
    # Under the muscles the core is never seen and may be as coarse as it likes.
    worth = np.where(openness(around, vertices, normal, 24, 1.5) > .02, 1., .02)
    vertices, faces = closed(*decimate(vertices, faces, CORE, worth, qualitythr=.3, boundaryweight=4.))
    vertices = beneath(vertices, faces, muscles, core)
    normal = core.outward(vertices)
    around = scene(*both_sides(*merged([muscles, (vertices, faces)])))
    light = [openness(around, vertices, normal, 128, 1.5, 150.), openness(around, vertices, normal, 96, .8, 26.)]
    done['CORE'] = vertices, faces, normal, np.stack(light, 1)
    say('core')

    # Every second layer of the grid is plenty for a form without detail, as
    # long as the one in the middle is among them.
    skip = MIDDLE % 2
    thinned = Form(form['shell'][skip:MIDDLE + 1:2, ::2, ::2], ORIGIN + [skip * STEP, 0, 0], 2 * STEP)
    vertices, faces = thinned.surface()
    vertices, faces = closed(*decimate(
        *pieces(vertices.astype(np.float32), faces, .2), SHELL, qualitythr=.3, boundaryweight=4.))
    normal = shell.outward(vertices)
    light = openness(scene(*both_sides(vertices, faces)), vertices, normal, 96, 1.5, 220.)
    done['SHELL'] = vertices, faces, normal, np.stack([light, np.ones_like(light)], 1)
    say('shell')

    organ = heart(*zones.resolve())
    vertices, faces = organ.surface()
    vertices, faces = decimate(
        *pieces(vertices.astype(np.float32), faces, .2), HEART, qualitythr=.3, boundaryweight=4.)
    normal = organ.outward(vertices)
    light = openness(scene(vertices, faces), vertices, normal, 96, 1., 45.)
    done['HEART'] = vertices, faces, normal, np.stack([light, light], 1)
    say('heart')

    return done


def views(muscles, around):
    """Per zone what the viewer needs to turn towards it and to label it: the
    area in sight from each side, and a few points to hold a label, each with
    the sides it is in sight from."""
    turns = np.radians(np.arange(SIDES) * 360 / SIDES)
    done = {}
    for zone in zones.ZONES:
        some = [muscle for muscle in muscles.values() if muscle.part == zone]
        vertices, faces = merged([muscle.mesh for muscle in some])
        normal = unit(np.concatenate([muscle.normal for muscle in some])[faces].mean(1))
        area = np.linalg.norm(across(vertices, faces), axis=1) / 2
        middle = vertices[faces].mean(1)

        # The figure turned by an angle is the eye walking around it the
        # other way, a little above the middle.
        seen = np.zeros((SIDES, len(faces)))
        for side, turn in enumerate(turns):
            eye = unit(np.array([-np.sin(turn), -np.cos(turn), .06]))
            slant = normal @ eye
            rays = np.repeat(eye[None].astype(np.float32), len(faces), 0)
            free = around.run((middle + normal * 2.2).astype(np.float32), rays) < 0
            seen[side] = np.where(free & (slant > .12), slant, 0)
        visible = seen * area
        total = visible.sum(1)

        # A good hold faces the eye and lies in the middle of what is in sight.
        score = np.zeros_like(seen)
        for side in np.flatnonzero(total >= 1):
            centre = (middle * visible[side][:, None]).sum(0) / total[side]
            off = np.linalg.norm(middle - centre, axis=1)
            root = np.sqrt(visible[side])
            size = (off * root).sum() / max(root.sum(), 1e-6) + 15
            score[side] = np.where(seen[side] > .3, seen[side] * np.exp(-(off / (1.2 * size)) ** 2), 0)

        anchors = []
        left = total > .12 * total.max()
        while left.any() and len(anchors) < ANCHORS:
            best = (score * left[:, None]).sum(0).argmax()
            holds = score[:, best] > .05
            if not (holds & left).any():
                break
            anchors.append((middle[best], np.flatnonzero(holds)))
            left &= ~holds
        done[zone] = {'area': total / 100, 'anchors': anchors}
        turn = total.argmax() * 360 // SIDES
        print(f'  {zone:15s} up to {total.max() / 100:4.0f} cm² at {turn:3d}°, {len(anchors)} holds')

    return done


if __name__ == '__main__':
    muscles = load('baked')
    skins = merged([muscle.mesh for muscle in muscles.values()])
    parts = bodies(load('form'), skins)
    save('parts', parts)
    save('views', views(muscles, scene(*both_sides(*merged([skins, parts['CORE'][:2]])))))
    say('views')
