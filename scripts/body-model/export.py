"""Step 6: the figure as one glTF, the relief as one grey WebP.

Everything is stored in as few bits as the eye lets it be and then packed
with meshopt, whose decoder the app already ships. The file is written by
hand because it uses little of glTF and all of that in one shape, which the
viewer's own reader (resources/js/body3d/asset.js) relies on.
"""
import json
import struct

import meshoptimizer as meshopt
import numpy as np
from PIL import Image

from mesh import merged
from work import AXIS, BUILD, FLOOR, load
from zones import ZONES

# Sixteenths of a millimetre: the finest unit in which a body still fits
# into sixteen bits.
UNIT = 16
QUALITY = 34

BYTE, UBYTE, SHORT, USHORT, UINT = 5120, 5121, 5122, 5123, 5125
VERTICES, INDICES = 34962, 34963


def placed(vertices):
    """From the scan's frame into the viewer's: y up, facing +z, standing on
    zero and turning about its own axis."""
    return np.stack([vertices[:, 0], vertices[:, 2] - FLOOR, AXIS - vertices[:, 1]], 1)


def octahedral(normal, bits):
    """Directions folded onto a square, the way meshopt's filter reads them."""
    most = (1 << (bits - 1)) - 1
    normal = np.stack([normal[:, 0], normal[:, 2], -normal[:, 1]], 1)
    normal = normal / np.abs(normal).sum(1, keepdims=True)
    folded = (1 - np.abs(normal[:, 1::-1])) * np.where(normal[:, :2] >= 0, 1, -1)
    square = np.where(normal[:, 2:] < 0, folded, normal[:, :2])
    result = np.zeros((len(normal), 4), np.int8 if bits == 8 else np.int16)
    result[:, :2] = np.round(square * most)
    result[:, 2] = most

    return result


def fractions(values, kind):
    """Numbers from 0 to 1 over the whole range of an unsigned type."""
    return np.ascontiguousarray(np.round(np.clip(values, 0, 1) * np.iinfo(kind).max).astype(kind))


def ordered(vertices, faces, *more):
    """Triangles and vertices in the order a graphics card likes to meet
    them, which is also the one that packs best."""
    faces = faces.astype(np.uint32).ravel()
    cached = np.zeros_like(faces)
    meshopt.optimize_vertex_cache(cached, faces, len(faces), len(vertices))
    place = np.full(len(vertices), 0xffffffff, np.uint32)
    count = meshopt.optimize_vertex_fetch_remap(place, cached, len(cached), len(vertices))
    used = np.flatnonzero(place != 0xffffffff)
    source = np.zeros(count, int)
    source[place[used]] = used

    return vertices[source], place[cached].astype(np.uint32), *(values[source] for values in more)


class Figure:
    """The glTF under construction."""

    def __init__(self):
        self.packed = bytearray()
        self.unpacked = 0
        self.views, self.accessors, self.meshes, self.nodes, self.roots = [], [], [], [], []

    def _view(self, data, stride, count, mode, target, **more):
        self.packed += b'\0' * (-len(self.packed) % 4)
        self.views.append({
            'buffer': 1, 'byteOffset': self.unpacked, 'byteLength': stride * count, 'target': target,
            **({'byteStride': stride} if mode == 'ATTRIBUTES' else {}),
            'extensions': {'EXT_meshopt_compression': {
                'buffer': 0, 'byteOffset': len(self.packed), 'byteLength': len(data),
                'byteStride': stride, 'count': count, 'mode': mode, **more,
            }},
        })
        self.packed += data
        self.unpacked += stride * count + -(stride * count) % 4

        return len(self.views) - 1

    def _accessor(self, view, component, count, shape, **more):
        self.accessors.append(
            {'bufferView': view, 'componentType': component, 'count': count, 'type': shape, **more})

        return len(self.accessors) - 1

    def _attribute(self, values, component, shape, view=None, **more):
        stride = values.strides[0]
        data = meshopt.encode_vertex_buffer(values, len(values), stride)
        index = self._view(data, stride, len(values), 'ATTRIBUTES', VERTICES, **(view or {}))

        return self._accessor(index, component, len(values), shape, **more)

    def add(self, name, vertices, faces, normal, baked, uv=None, paired=True, extras=None):
        """One part: its right half as a mesh, the left as the same mesh in a
        mirror."""
        vertices, faces, normal, baked, *uv = ordered(vertices, faces, normal, baked, *([] if uv is None else [uv]))
        position = np.zeros((len(vertices), 4), np.int16)
        position[:, :3] = np.round(placed(vertices) * UNIT)
        # A smooth form shows the steps of an eight-bit normal, relief hides them.
        bits = 8 if uv else 16
        attributes = {
            'POSITION': self._attribute(
                position, SHORT, 'VEC3',
                min=position[:, :3].min(0).tolist(), max=position[:, :3].max(0).tolist()),
            'NORMAL': self._attribute(
                octahedral(normal, bits), BYTE if bits == 8 else SHORT, 'VEC3',
                view={'filter': 'OCTAHEDRAL'}, normalized=True),
            '_BAKED': self._attribute(fractions(baked, np.uint8), UBYTE, 'VEC4', normalized=True),
        }
        if uv:
            attributes['TEXCOORD_0'] = self._attribute(fractions(uv[0], np.uint16), USHORT, 'VEC2', normalized=True)

        narrow = len(vertices) < 65_536
        indices = self._accessor(
            self._view(meshopt.encode_index_buffer(faces, len(faces), len(vertices)),
                       2 if narrow else 4, len(faces), 'TRIANGLES', INDICES),
            USHORT if narrow else UINT, len(faces), 'SCALAR')
        self.meshes.append({'name': name, 'primitives': [{'attributes': attributes, 'indices': indices}]})

        # A unit of the viewer is a decimetre.
        scale = 1 / (100 * UNIT)
        first = len(self.nodes)
        self.nodes.append({'name': f'{name}_R', 'mesh': len(self.meshes) - 1, 'scale': [scale, scale, scale]})
        if paired:
            self.nodes.append({'name': f'{name}_L', 'mesh': len(self.meshes) - 1, 'scale': [-scale, scale, scale]})
        self.roots.append(len(self.nodes))
        self.nodes.append({'name': name, 'children': list(range(first, len(self.nodes))),
                           **({'extras': extras} if extras else {})})
        print(f'  {name:15s} {len(vertices):5d} vertices {len(faces) // 3:6d} triangles')

    def write(self, path):
        used = ['KHR_mesh_quantization', 'EXT_meshopt_compression']
        text = json.dumps({
            'asset': {
                'version': '2.0', 'generator': 'hybridlog scripts/body-model',
                'copyright': 'BodyParts3D, (c) The Database Center for Life Science, CC BY-SA 2.1 JP, modified',
            },
            'extensionsUsed': used, 'extensionsRequired': used,
            'scene': 0, 'scenes': [{'nodes': self.roots}], 'nodes': self.nodes, 'meshes': self.meshes,
            'accessors': self.accessors, 'bufferViews': self.views,
            'buffers': [
                {'byteLength': len(self.packed)},
                {'byteLength': self.unpacked, 'extensions': {'EXT_meshopt_compression': {'fallback': True}}},
            ],
        }, separators=(',', ':')).encode()
        text += b' ' * (-len(text) % 4)
        data = bytes(self.packed) + b'\0' * (-len(self.packed) % 4)
        path.write_bytes(
            struct.pack('<III', 0x46546C67, 2, 28 + len(text) + len(data))
            + struct.pack('<II', len(text), 0x4E4F534A) + text
            + struct.pack('<II', len(data), 0x004E4942) + data)


def measured(view):
    """What the viewer reads beside a zone: its area in sight per side in
    square centimetres, and the points a label can hold on to, each with one
    bit per side it is in sight from."""
    return {
        'area': [round(area) for area in view['area'].tolist()],
        'anchors': [
            [*(placed(point[None])[0] / 100).round(2).tolist(), sum(1 << side for side in sides.tolist())]
            for point, sides in view['anchors']
        ],
    }


if __name__ == '__main__':
    muscles, parts, views = load('baked'), load('parts'), load('views')
    figure = Figure()
    for part in [*ZONES, 'NONE']:
        some = [muscle for muscle in muscles.values() if muscle.part == part]
        light, fibre, normal, uv = (
            np.concatenate([getattr(muscle, name) for muscle in some]) for name in ('light', 'fibre', 'normal', 'uv'))
        figure.add(part, *merged([muscle.mesh for muscle in some]), normal,
                   np.concatenate([light, fibre * .5 + .5], 1), uv,
                   extras=measured(views[part]) if part in views else None)
    for part, (vertices, faces, normal, light) in parts.items():
        no_fibres = np.full((len(vertices), 2), .5)
        figure.add(part, vertices, faces, normal, np.concatenate([light, no_fibres], 1), paired=part != 'HEART')
    figure.write(BUILD / 'body-zones.glb')

    # Two greys side by side rather than two colours of one picture: a lossy
    # picture keeps its colours at half the resolution.
    slopes = [np.clip(np.round(slope * 127 + 128), 0, 255).astype(np.uint8) for slope in load('relief')]
    Image.fromarray(np.concatenate(slopes, 1)).save(BUILD / 'body-relief.webp', quality=QUALITY, method=6)
    for name in ('body-zones.glb', 'body-relief.webp'):
        print(f'{name} {(BUILD / name).stat().st_size:,} bytes')
