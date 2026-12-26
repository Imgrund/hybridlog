"""Triangles: reading, joining, cutting, smoothing and thinning them out.

A mesh is a pair everywhere in this folder: vertices as (n, 3) floats in the
scan's millimetres, faces as (m, 3) indices, counter-clockwise from outside.
"""
import struct
from dataclasses import dataclass

import numpy as np
import pymeshlab
import scipy.sparse as sp
from scipy.sparse import csgraph

from work import SOURCE


@dataclass
class Muscle:
    """One structure on its way from the scan to the file. Every step fills
    in what the next one needs."""
    part: str
    vertices: np.ndarray
    faces: np.ndarray
    normal: np.ndarray = None
    uv: np.ndarray = None
    light: np.ndarray = None
    fibre: np.ndarray = None

    @property
    def mesh(self):
        return self.vertices, self.faces


def read_stl(structure):
    """The corners of one structure, as (triangles, 3, 3)."""
    raw = (SOURCE / f'{structure}.stl').read_bytes()
    count = struct.unpack('<I', raw[80:84])[0]
    # 50 bytes per facet: a normal, three corners and a two-byte attribute
    # that has to go before the rest can be read as a block of floats.
    facets = np.frombuffer(raw, np.uint8, count * 50, 84).reshape(count, 50)

    return facets[:, 12:48].copy().view(np.float32).reshape(count, 3, 3)


def whole(faces):
    """Without the triangles that lost a corner."""
    a, b, c = faces.T

    return faces[(a != b) & (b != c) & (a != c)].astype(np.int32)


def weld(corners, within):
    """Triangle soup with its shared corners joined."""
    flat = corners.reshape(-1, 3)
    _, first, index = np.unique(
        np.round(flat / within).astype(np.int64), axis=0, return_index=True, return_inverse=True)

    return flat[first].astype(np.float32), whole(index.reshape(-1, 3))


def cluster(corners, cell):
    """A coarse copy, one vertex per cell of a grid. It sits at the mean of
    what fell into the cell, which keeps the surface where it was."""
    flat = corners.reshape(-1, 3)
    _, index = np.unique(np.floor(flat / cell).astype(np.int64), axis=0, return_inverse=True)
    index = index.reshape(-1)
    mean = np.stack([np.bincount(index, flat[:, k]) for k in range(3)], 1) / np.bincount(index)[:, None]

    return mean.astype(np.float32), whole(index.reshape(-1, 3))


def compact(vertices, faces, *more):
    """Only the vertices still in use, and whatever else is kept per vertex."""
    used, index = np.unique(faces, return_inverse=True)

    return vertices[used], index.reshape(-1, 3).astype(np.int32), *(values[used] for values in more)


def pieces(vertices, faces, share=.03):
    """Without the crumbs: what hangs together with less than this share of
    all triangles goes."""
    a, b, c = faces.T
    links = sp.coo_matrix((np.ones(len(faces) * 2), (np.r_[a, b], np.r_[b, c])), shape=(len(vertices),) * 2)
    count, label = csgraph.connected_components(links, directed=False)
    size = np.bincount(label[a], minlength=count)

    return compact(vertices, faces[(size > share * len(faces))[label[a]]])


def merged(meshes):
    start = np.cumsum([0] + [len(vertices) for vertices, _ in meshes])

    return (np.concatenate([vertices for vertices, _ in meshes]),
            np.concatenate([faces + first for (_, faces), first in zip(meshes, start)]))


def both_sides(vertices, faces):
    """The right half together with its mirror image."""
    left = vertices * np.array([-1, 1, 1], np.float32)

    return (np.concatenate([vertices, left]).astype(np.float32),
            np.concatenate([faces, faces[:, ::-1] + len(vertices)]))


def unit(vectors):
    return vectors / np.maximum(np.linalg.norm(vectors, axis=-1, keepdims=True), 1e-9)


def across(vertices, faces):
    """The outward vector of every triangle, as long as twice its area."""
    a, b, c = (vertices[faces[:, k]] for k in range(3))

    return np.cross(b - a, c - a)


def normals(vertices, faces):
    """The outward direction of every vertex, large triangles counting more."""
    vectors = across(vertices, faces)
    total = np.zeros_like(vertices)
    for k in range(3):
        np.add.at(total, faces[:, k], vectors)

    return unit(total)


def shared(count, faces):
    """How many triangles meet at each edge, as a symmetrical sparse matrix:
    two inside a surface, one along an open end of it."""
    a, b, c = faces.T
    ones = np.ones(len(faces) * 6)

    return sp.coo_matrix((ones, (np.r_[a, b, b, c, c, a], np.r_[b, a, c, b, a, c])), shape=(count,) * 2).tocsr()


def neighbours(count, faces):
    """Which vertices share an edge, as ones."""
    links = shared(count, faces)
    links.data[:] = 1

    return links


def smooth(vertices, faces, rounds):
    """Takes the fibres out of a form and keeps its volume (Taubin)."""
    links = shared(len(vertices), faces)
    # Where a muscle was cut, the edge is a line of its own and only follows
    # itself. The surface pulls at it from one side, and it would fray.
    edge = links == 1
    inside = np.asarray(edge.sum(1)).ravel() == 0
    links = sp.diags(inside.astype(float)) @ (links > 0) + edge
    mean = sp.diags(1 / np.maximum(np.asarray(links.sum(1)).ravel(), 1)) @ links
    moved = vertices.astype(np.float64)
    for _ in range(rounds):
        # In by a half, out by a little more: the ripples go, the size stays.
        for step in (.5, -.53):
            moved = moved + step * (mean @ moved - moved)

    return moved.astype(np.float32)


def clip(vertices, faces, height):
    """The part of a mesh where `height` is below zero, cut along the zero
    line itself rather than along the nearest edges."""
    below = height[faces] < 0
    count = below.sum(1)
    points = [vertices]
    triangles = [faces[count == 3]]

    def crossing(a, b):
        t = (height[a] / (height[a] - height[b]))[:, None]
        first = sum(map(len, points))
        points.append(vertices[a] * (1 - t) + vertices[b] * t)

        return np.arange(first, first + len(a))

    # Every cut triangle once with each of its corners in front.
    for turn in range(3):
        turned = np.roll(faces, -turn, 1)
        front = np.roll(below, -turn, 1)[:, 0]

        a, b, c = turned[(count == 1) & front].T
        triangles.append(np.stack([a, crossing(a, b), crossing(a, c)], 1))

        a, b, c = turned[(count == 2) & ~front].T
        ab, ac = crossing(b, a), crossing(c, a)
        triangles += [np.stack([ab, b, c], 1), np.stack([ab, c, ac], 1)]

    return weld(np.concatenate(points)[np.concatenate(triangles)].astype(np.float32), 1e-3)


def decimate(vertices, faces, target, weight=None, **rules):
    """Down to `target` triangles by collapsing the edges that cost the form
    the least. Where `weight` is low, an edge counts as cheaper. An open edge
    may be thinned out like the rest: `boundaryweight` keeps it in place, and
    locking it would spend half the triangles of a muscle on its cut."""
    given = {} if weight is None else {'v_scalar_array': weight.astype(np.float64)}
    meshes = pymeshlab.MeshSet()
    meshes.add_mesh(pymeshlab.Mesh(vertices.astype(np.float64), faces, **given))
    meshes.meshing_decimation_quadric_edge_collapse(
        targetfacenum=target, preservenormal=True, optimalplacement=True,
        qualityweight=weight is not None, **rules)
    result = meshes.current_mesh()
    faces = result.face_matrix().astype(np.int32)
    # A collapse can fold two triangles onto the same three corners, back to
    # back. They enclose nothing and their corners have no direction.
    _, corners, count = np.unique(np.sort(faces, 1), axis=0, return_inverse=True, return_counts=True)

    return compact(result.vertex_matrix().astype(np.float32), faces[count[corners.ravel()] == 1])
