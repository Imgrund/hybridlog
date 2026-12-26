"""Rays against the figure: what covers a point, and how much light it gets."""
import numpy as np
from embreex import rtcore_scene
from embreex.mesh_construction import TriangleMesh

BATCH = 400_000


def scene(vertices, faces):
    built = rtcore_scene.EmbreeScene()
    TriangleMesh(built, vertices[faces].astype(np.float32))

    return built


def tangents(normal):
    """Two directions along the surface, the first one level. The shader
    builds the same pair out of the same normal, so what is baked along
    them needs no tangents in the file."""
    level = np.cross(np.array([0, 0, 1.]), normal)
    length = np.linalg.norm(level, axis=1, keepdims=True)
    # Looking straight up or down there is no level direction to take.
    level = np.where(length < 1e-4, np.array([[1., 0, 0]]), level / np.maximum(length, 1e-9))

    return level, np.cross(normal, level)


def hemisphere(normal, count):
    """`count` directions over every point, one array of them at a time,
    spread so that a plain mean weighs each by its cosine."""
    level, up = tangents(normal)
    step = np.arange(count) + .5
    radius = np.sqrt(step / count)
    turn = step * np.pi * (3 - np.sqrt(5))
    for x, y, z in np.stack([radius * np.cos(turn), radius * np.sin(turn), np.sqrt(1 - step / count)], 1):
        yield (level * x + up * y + normal * z).astype(np.float32)


def openness(around, points, normal, count, lift, reach=None):
    """How much of the sky over each point is free, from 0 to 1.

    `lift` starts the rays that many millimetres above the surface, so it
    does not shade itself. With `reach`, what is farther away than that no
    longer counts: the short shadow in a groove rather than the long one
    under an arm.
    """
    start = (points + normal * lift).astype(np.float32)
    free = np.zeros(len(points))
    for ray in hemisphere(normal, count):
        for first in range(0, len(points), BATCH):
            some = slice(first, first + BATCH)
            if reach is None:
                free[some] += around.run(start[some], ray[some]) < 0
            else:
                hit = around.run(start[some], ray[some], output=True)
                free[some] += np.where(hit['primID'] >= 0, np.clip(hit['tfar'] / reach, 0, 1) ** .8, 1)

    return free / count
