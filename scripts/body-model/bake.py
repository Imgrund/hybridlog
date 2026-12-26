"""Step 4: what the reduced muscles lost, written down beside them.

Three things, each where it is cheapest: the fibres as a relief in one
texture, the light a point gets as two numbers per vertex, and the way the
fibres run as two more. The highlights of the viewer stretch along that last
one, which is what makes a surface look like muscle rather than like clay.
"""
import numpy as np
import scipy.sparse as sp
import xatlas
from scipy import ndimage as ndi
from scipy.sparse import csgraph
from scipy.spatial import cKDTree

from field import Form
from light import hemisphere, openness, scene, tangents
from mesh import Muscle, across, both_sides, compact, merged, neighbours, normals, unit
from work import load, save, say

# Texels along each side of the relief, and the square in its first corner
# that stays flat for everything without one.
SIZE = 1536
CORNER = 8
# How far around a point its fibres are looked for, in millimetres.
STRAND = 11.


def coherent(faces, chosen, rounds=6):
    """A choice of triangles without single ones in it or missing from it, so
    that the unwrapping gets whole pieces."""
    edges = np.sort(np.concatenate([faces[:, [0, 1]], faces[:, [1, 2]], faces[:, [2, 0]]]), 1)
    face = np.tile(np.arange(len(faces)), 3)
    order = np.lexsort((edges[:, 1], edges[:, 0]))
    edges, face = edges[order], face[order]
    shared = (edges[1:] == edges[:-1]).all(1)
    a, b = face[:-1][shared], face[1:][shared]
    beside = sp.coo_matrix((np.ones(len(a) * 2), (np.r_[a, b], np.r_[b, a])), shape=(len(faces),) * 2).tocsr()

    # The majority among the three neighbours, the own vote breaking a tie.
    for _ in range(rounds):
        chosen = beside @ chosen.astype(float) + chosen * 1.01 >= 2.

    links = beside.tocoo()
    alike = chosen[links.row] == chosen[links.col]
    _, label = csgraph.connected_components(
        sp.coo_matrix((links.data[alike], (links.row[alike], links.col[alike])), shape=links.shape), directed=False)

    return np.where(np.bincount(label)[label] < 14, ~chosen, chosen)


def unwrapped(muscles, around, shell):
    """The muscles laid out flat on one square. What is seen gets the texels,
    what only a ghosted neighbour would uncover less than half as many, and
    the side that faces the inside of the body none at all."""
    atlas = xatlas.Atlas()
    sheets = []
    hidden = {}
    for structure, muscle in muscles.items():
        vertices, faces, normal = muscle.vertices, muscle.faces, muscle.normal
        seen = coherent(faces, openness(around, vertices, normal, 32, 2.)[faces].max(1) > .05)
        slope = shell.slope(vertices)
        facing = (slope * normal).sum(1)[faces].mean(1)
        inward = ~seen & coherent(faces, facing < .12 * np.linalg.norm(slope, axis=1)[faces].mean(1))
        hidden[structure] = compact(vertices, faces[inward], normal)
        for some, scale in ((seen, 1.), (~seen & ~inward, .45)):
            if some.any():
                sheet = compact(vertices, faces[some], normal)
                atlas.add_mesh((sheet[0] * scale).astype(np.float32), sheet[1].astype(np.uint32), sheet[2])
                sheets.append((structure, sheet))

    charts = xatlas.ChartOptions()
    charts.max_cost = 9.
    charts.normal_deviation_weight = .7
    charts.normal_seam_weight = 0.
    charts.straightness_weight = 8.
    charts.max_iterations = 4
    pack = xatlas.PackOptions()
    pack.resolution = 0
    pack.padding = 2
    pack.bilinear = True
    pack.rotate_charts = True
    pack.bruteForce = False

    # The density at which everything just fits.
    fits, bursts = .2, 2.5
    for _ in range(9):
        pack.texels_per_unit = (fits + bursts) / 2
        atlas.generate(charts, pack, verbose=False)
        if max(atlas.width, atlas.height) <= SIZE and atlas.atlas_count == 1:
            fits = pack.texels_per_unit
        else:
            bursts = pack.texels_per_unit
    pack.texels_per_unit = fits
    atlas.generate(charts, pack, verbose=False)
    say(f'{atlas.chart_count} charts, {1 / fits:.2f} mm per texel, {atlas.utilization:.0%} of the square in use')

    pieces = {structure: [] for structure in muscles}
    for index, (structure, (vertices, _, normal)) in enumerate(sheets):
        source, faces, uv = atlas[index]
        uv = uv * np.array([atlas.width, atlas.height]) / SIZE
        pieces[structure].append((vertices[source], faces.reshape(-1, 3).astype(np.int32), normal[source], uv))
    for structure, (vertices, faces, normal) in hidden.items():
        if len(faces):
            pieces[structure].append((vertices, faces, normal, np.full((len(vertices), 2), CORNER / 2 / SIZE)))

    return {
        structure: Muscle(
            muscles[structure].part, *merged([piece[:2] for piece in some]),
            normal=np.concatenate([piece[2] for piece in some]), uv=np.concatenate([piece[3] for piece in some]))
        for structure, some in pieces.items()
    }


def texels(muscles):
    """For every texel in use the point it stands for: where it lies in the
    square, whose it is, its position and its normal."""
    vertices, faces = merged([muscle.mesh for muscle in muscles.values()])
    normal = np.concatenate([muscle.normal for muscle in muscles.values()])
    uv = np.concatenate([muscle.uv for muscle in muscles.values()])
    owner = np.concatenate([np.full(len(muscle.faces), k) for k, muscle in enumerate(muscles.values())])

    # The square is a flat mesh like any other: look down on every texel.
    x, y = np.meshgrid(np.arange(SIZE) + .5, np.arange(SIZE) + .5)
    flat = np.concatenate([uv * SIZE, np.zeros((len(uv), 1))], 1).astype(np.float32)
    eye = np.stack([x, y, np.full_like(x, 5)], -1).reshape(-1, 3).astype(np.float32)
    hit = scene(flat, faces).run(eye, np.repeat(np.array([[0, 0, -1]], np.float32), len(eye), 0), output=True)
    used = (hit['primID'] >= 0) & ((x > CORNER) | (y > CORNER)).ravel()
    face, u, v = hit['primID'][used], hit['u'][used][:, None], hit['v'][used][:, None]

    def there(values):
        a, b, c = (values[faces[face, k]] for k in range(3))

        return a * (1 - u - v) + b * u + c * v

    return used, owner[face], there(vertices), unit(there(normal))


def scanned(muscle, points, normal, above=6.):
    """The normal of the scan where each point of the reduced form lies over
    it, and how many points had to look around for one."""
    own = normals(*muscle.mesh)
    hit = scene(*muscle.mesh).run(
        (points + normal * above).astype(np.float32), (-normal).astype(np.float32), output=True)
    found = np.flatnonzero(hit['primID'] >= 0)
    u, v = hit['u'][found][:, None], hit['v'][found][:, None]
    a, b, c = (own[muscle.faces[hit['primID'][found], k]] for k in range(3))
    direction = unit(a * (1 - u - v) + b * u + c * v)
    # The other side of a thin sheet, or another fold of it, is not the answer.
    right = ((direction * normal[found]).sum(1) > .15) & (np.abs(hit['tfar'][found] - above) < 5.)

    result = normal.copy()
    result[found[right]] = direction[right]
    lost = np.ones(len(points), bool)
    lost[found[right]] = False
    if lost.any():
        # Past an edge: the nearest points that face the same way.
        distance, near = cKDTree(muscle.vertices).query(points[lost], k=6)
        share = ((own[near] * normal[lost][:, None]).sum(-1) > .15) / (distance + .2)
        mean = (own[near] * share[..., None]).sum(1)
        length = np.linalg.norm(mean, axis=1, keepdims=True)
        result[lost] = np.where(length > 1e-6, mean / np.maximum(length, 1e-6), normal[lost])

    return result, lost.sum()


def laid_out(values, used):
    """Numbers back on their square. Between the pieces they run out softly,
    which costs the picture little and lets nothing bleed in from the side
    when a distant view averages its texels."""
    square = np.zeros(SIZE * SIZE, np.float32)
    square[used] = values
    square = square.reshape(SIZE, SIZE)
    used = used.reshape(SIZE, SIZE)
    distance, nearest = ndi.distance_transform_edt(~used, return_indices=True)
    spread = square[nearest[0], nearest[1]]
    fading = ndi.gaussian_filter(spread, 2.) * np.exp(-np.maximum(distance - 2, 0) / 5.)

    return np.where(used, square, np.where(distance <= 2, spread, fading)).astype(np.float32)


def relief(muscles, scan):
    """The scan's normals on the reduced form, as slopes along the two
    tangents the shader can work out for itself."""
    used, owner, points, normal = texels(muscles)
    direction = normal.copy()
    lost = 0
    for index, structure in enumerate(muscles):
        own = owner == index
        direction[own], missed = scanned(scan[structure], points[own], normal[own])
        lost += missed
    say(f'relief of {len(points)} texels, {lost / len(points):.1%} from the nearest point')

    return [laid_out((direction * along).sum(1), used) for along in tangents(normal)]


def buried(around, facing, points, normal, count=24, lift=.4):
    """Points inside another body: what their rays meet first, they meet from
    its back."""
    behind = np.zeros(len(points))
    start = (points + normal * lift).astype(np.float32)
    for ray in hemisphere(normal, count):
        face = around.run(start, ray)
        behind += (face >= 0) & ((facing[np.maximum(face, 0)] * ray).sum(1) > 0)

    return behind >= count / 2


def carried_on(vertices, faces, values, known, rounds=60):
    """The values of the known vertices handed on to the others, across the
    seams of the unwrapping too. The end of a muscle inside the head or a
    hand would otherwise drag its darkness out over the last triangle that
    still shows."""
    _, place = np.unique(np.round(vertices / .05).astype(np.int64), axis=0, return_inverse=True)
    place = place.ravel()
    count = place.max() + 1
    links = neighbours(count, place[faces])

    total = np.zeros((count, values.shape[1]))
    votes = np.zeros(count)
    np.add.at(total, place[known], values[known])
    np.add.at(votes, place[known], 1)
    has = votes > 0
    total[has] /= votes[has, None]
    for _ in range(rounds):
        votes = links @ has.astype(float)
        new = ~has & (votes > 0)
        if not new.any():
            break
        total[new] = (links @ (total * has[:, None]))[new] / votes[new, None]
        has |= new

    result = values.copy()
    gained = ~known & has[place]
    result[gained] = total[place[gained]]

    return result


def fibres(muscle, scan):
    """Which way the fibres run past each vertex.

    Along a fibre the scan's normal keeps its direction, across it tips from
    side to side. So where the normals around a point differ most is across.
    The angle is stored doubled: a fibre has no front and no back, and only
    doubled do the two ways to name one direction average to it instead of to
    nothing. The length of the result says how clear the direction is.
    """
    vertices, normal = muscle.vertices, muscle.normal
    level, up = tangents(normal)
    direction = normals(*scan.mesh)
    distance, near = cKDTree(scan.vertices).query(vertices, k=220, distance_upper_bound=STRAND * 1.6)
    found = np.isfinite(distance)
    near = np.where(found, near, 0)
    around = direction[near]
    found &= (around * normal[:, None]).sum(-1) > .45
    share = np.exp(-(np.where(np.isfinite(distance), distance, 99) / STRAND * 1.6) ** 2) * found

    # The belly of a muscle tips its normals as well, only steadily. The
    # plane through all slopes is that part, and what is left are fibres.
    offset = scan.vertices[near] - vertices[:, None]
    plane = np.stack([np.ones(near.shape, offset.dtype), (offset * level[:, None]).sum(-1),
                      (offset * up[:, None]).sum(-1)], -1)
    weighted = plane * share[..., None]
    normal_equations = np.einsum('nki,nkj->nij', weighted, plane) + np.eye(3) * 1e-3

    def without_the_form(slope):
        fit = np.linalg.solve(normal_equations, np.einsum('nki,nk->ni', weighted, slope)[..., None])[..., 0]

        return slope - np.einsum('nki,ni->nk', plane, fit)

    x = without_the_form((around * level[:, None]).sum(-1))
    y = without_the_form((around * up[:, None]).sum(-1))
    total = np.maximum(share.sum(1), 1e-9)
    xx, yy, xy = ((share * product).sum(1) / total for product in (x * x, y * y, x * y))
    # Turned by a right angle, which doubled is a change of sign.
    along = -np.stack([xx - yy, 2 * xy], 1) / (xx + yy + 1e-5)[:, None]

    links = neighbours(len(vertices), muscle.faces)
    degree = np.asarray(links.sum(1)).ravel() + 1.
    for _ in range(4):
        along = (along + links @ along) / degree[:, None]

    return along.astype(np.float32)


if __name__ == '__main__':
    muscles, form = load('reduced'), load('form')
    scan = load('muscles')
    everything = both_sides(*merged([muscle.mesh for muscle in muscles.values()] + [form['body'][:2]]))
    around, facing = scene(*everything), across(*everything)

    muscles = unwrapped(muscles, around, Form(form['shell']))
    save('relief', relief(muscles, scan))

    for structure, muscle in muscles.items():
        light = np.stack([openness(around, muscle.vertices, muscle.normal, 96, 1.6, 150.),
                          openness(around, muscle.vertices, muscle.normal, 64, .8, 26.)], 1)
        inside = buried(around, facing, muscle.vertices, muscle.normal)
        muscle.light = carried_on(*muscle.mesh, light, ~inside).astype(np.float32)
        muscle.fibre = fibres(muscle, scan[structure])
    save('baked', muscles)
    say('light and fibres')
