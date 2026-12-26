"""Step 2: the two bodies around the muscles.

The core is what shows between and beyond them: just under the muscles along
trunk and limbs, and the body's own outline where it has none, at the head,
the hands and the feet. The shell is the skin over all of it, drawn as glass.

Both come from the scan, and neither is a likeness of the man in it. The two
sides are averaged into each other, the head keeps its size and loses every
feature, and the front of the pelvis is closed off like a shop dummy's.
"""
import re

import numpy as np
from scipy import ndimage as ndi

import zones
from field import (
    FACES,
    MIDDLE,
    ORIGIN,
    SHAPE,
    STEP,
    Form,
    X,
    Y,
    Z,
    blur,
    closing,
    crossed,
    distance,
    easing,
    enclosed,
    full,
    joined,
    mirrored,
    opening,
    ramp,
    solid,
)
from mesh import pieces, read_stl
from work import load, save, say

HALF = SHAPE[0]
# Beyond this the arm hangs beside the body, within the other the neck stands.
ARM = -196
NECK = 120


def jaw(y):
    """The height at which the head begins: a line from under the chin to
    the nape, by how far back a point lies."""
    return 1424 + .33 * (y + 178)


def filled(muscles):
    """Trunk and limbs as one solid each, the gaps between their muscles
    closed. Returns the whole body and the trunk alone."""
    selection, names = zones.resolve()
    unclaimed = selection['NONE'] + selection['FILL'] + selection['BONES']

    def group(parts, others):
        grid = np.zeros(SHAPE, bool)
        for structure in [s for part in parts for s in selection[part]] + [
                s for s in unclaimed if re.search(others, names[s])]:
            vertices, faces = muscles[structure].mesh
            grid |= solid(vertices[faces])

        return grid

    # Apart from each other, because a gap may close within a limb and never
    # between two: the arms would grow onto the ribs and the thighs together.
    arm = group(['FRONT_DELTOIDS', 'BACK_DELTOIDS', 'BICEPS', 'TRICEPS', 'FOREARM'], r'humerus|radius|ulna')
    leg = group(['QUADRICEPS', 'HAMSTRING', 'CALVES', 'ABDUCTORS', 'GLUTEAL'],
                r'sartorius|gracilis|pectineus|adductor|tibialis|fibularis|digitorum|calcaneal'
                r'|femur|tibia$|fibula$|patella|hip bone')
    trunk = mirrored(group(['CHEST', 'ABS', 'OBLIQUES', 'TRAPEZIUS', 'UPPER_BACK', 'LOWER_BACK', 'ABDUCTORS'],
                           r'sternocl|splenius|levator|scalen|sternohy|serratus|iliacus'
                           r'|clavicle|scapula|sacrum|hip bone|pectineus'))

    # The belly is a wall around nothing. Only a slice through both halves
    # shows it as closed, so that is where it gets filled.
    belly = full(closing(trunk, 14.))
    for level in range(SHAPE[2]):
        belly[:, :, level] = ndi.binary_fill_holes(belly[:, :, level])
    belly = belly[:HALF]

    body = mirrored(belly | closing(arm, 8.) | closing(leg, 13.) | closing(mirrored(arm | leg | trunk), 5.))
    # A slice the wall did not close stays empty: bridge it from above.
    slots = np.ix_(np.abs(X[:, 0, 0]) < 26, np.ones(SHAPE[1], bool), (Z[0, 0] > 880) & (Z[0, 0] < 1400))
    body[slots] |= ndi.binary_closing(body[slots], np.ones((1, 1, 13), bool))

    return body, belly


def close_up(skin, inside, low, high, width, gap=None):
    """A box of the skin at one millimetre, for what two would blunt. Returns
    the box on the common grid and the distances in it."""
    low, high = (np.round((np.array(corner, float) - ORIGIN) / STEP).astype(int) for corner in (low, high))
    box = tuple(slice(a, b + 1) for a, b in zip(low, high))
    shape = (high - low) * 2 + 1
    surface = crossed(skin, ORIGIN + low * STEP, shape, 1.)

    # The box cuts through the limb, so nothing in it tells inside from
    # outside. The coarse grid does: a region that mostly lies inside there
    # is inside here.
    coarse = inside[box].astype(np.uint8)
    known = ndi.zoom(coarse, shape / np.array(coarse.shape), order=0).astype(bool)
    label, count = ndi.label(~ndi.binary_dilation(surface, FACES))
    size = np.bincount(label.ravel(), minlength=count + 1)
    within = np.bincount(label.ravel(), known.ravel().astype(float), count + 1) / np.maximum(size, 1) > .5
    within[0] = False
    limb = ndi.binary_dilation(within[label], FACES) | surface
    if gap:
        limb = closing(limb, gap, 1.)

    return box, blur(distance(limb, 1.), width, 1.)[::2, ::2, ::2]


def outline():
    """The skin with head, hands and feet the way the figure wears them.
    Returns the plain skin and the finished outline."""
    corners = read_stl(zones.resolve()[0]['SKIN'][0])
    inside = enclosed(crossed(corners, ORIGIN, np.array([2 * MIDDLE + 1, *SHAPE[1:]]), STEP))
    skin = distance(inside)
    skin = (.5 * (skin + skin[::-1]))[:HALF]
    body = blur(skin, 4.)
    say('skin')

    hand = body.copy()
    box, near = close_up(corners, inside[:HALF], (-344, -240, 590), (-190, -20, 900), 1.7)
    hand[box] = near
    # The gaps between the toes are closed: open they are ten dark slits.
    foot = body.copy()
    box, near = close_up(corners, inside[:HALF], (-200, -260, -28), (0, 20, 190), 2.4, gap=4.)
    foot[box] = near
    say('hands and feet')

    # An egg with a chin. Hollows up to five centimetres across are filled
    # and ridges up to four taken off, and that is what a face consists of.
    head = full(mirrored(skin <= 0))
    head[:, :, Z[0, 0] < 1300] = False
    head = blur(distance(opening(closing(head, 26.), 21.)[:HALF]), 15.) - 2.5
    say('head')

    at_hand = (X < ARM) * (1 - ramp(Z, 840, 880))
    at_foot = 1 - ramp(Z, 130, 170)
    at_head = ramp(Z, jaw(Y) - 34, jaw(Y) - 8) * (np.abs(X) < NECK)
    body = body * (1 - at_hand) + hand * at_hand
    body = body * (1 - at_foot) + foot * at_foot

    return skin, body * (1 - at_head) + head * at_head


def forms(muscles):
    body, belly = filled(muscles)
    say('inside of the muscles')
    skin, drawn = outline()

    # How far under the outline the core stays. At head, hands and feet it is
    # the outline; from the wrist, the ankle and the jaw on it sinks away
    # under the muscles, which take over from there.
    depth = np.where(X < ARM, .4 + easing(Z - 827, 9) * .4, 45.)
    depth = np.minimum(depth, .4 + easing(Z - 104, 14) * .34)
    depth = np.minimum(depth, .6 + easing(jaw(Y) - 6 - Z, 9) * .5 + 45. * (np.abs(X) >= NECK))

    # Between the legs the skin carries on where the muscles leave a hole,
    # a hand's breadth wide and cut off flat towards the front.
    front = np.interp(Z, [760, 800, 850, 905], [-92, -112, -140, -160])
    crotch = np.where((np.abs(X) < 64) & (Z > 765) & (Z < 915),
                      np.maximum(np.maximum(skin, front - Y), Y + 34), 50.)
    crotch = blur(np.maximum(crotch, np.abs(X) - 58), 7.)
    drawn = joined(drawn + depth, crotch + 10., 16.)

    over = mirrored(distance(closing(body, 10.) | closing(full(mirrored(belly)), 24.)[:HALF]))
    under = mirrored(distance(body | (over <= -5.)))
    say('distance to the muscles')

    core = joined(blur(under, 3.) + 5.6, drawn, 11.)
    shell = joined(blur(over, 4.5) - 4.5, drawn - 2.2, 16.)
    # The glass never dips into what it covers.
    shell = blur(np.minimum(shell, core - 1.8), 1.6)

    return core, shell


if __name__ == '__main__':
    core, shell = forms(load('muscles'))
    vertices, faces = pieces(*Form(core[:MIDDLE + 1]).surface(), share=.2)
    say(f'core with {len(faces)} triangles')
    # Half precision is a hundredth of a millimetre near the surface, and
    # nothing asks a field for more than that.
    save('form', {
        'core': core.astype(np.float16),
        'shell': shell.astype(np.float16),
        'body': (vertices.astype(np.float32), faces, Form(core).outward(vertices)),
    })
