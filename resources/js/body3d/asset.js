import { BufferAttribute, BufferGeometry, LinearFilter, NoColorSpace, RedFormat, Texture } from 'three';
// Meshopt rather than Draco: its decoder is a plain ES module the bundler can
// swallow, so the model needs no second asset path to survive a deploy.
import { MeshoptDecoder } from 'three/examples/jsm/libs/meshopt_decoder.module.js';
import modelUrl from '../../models/body-zones.glb?url';
import reliefUrl from '../../models/body-relief.webp?url';
import shadowUrl from '../../models/body-shadow.webp?url';

/* The file is written by scripts/body-model and has one shape: a node per
   part, its right half as one mesh, everything meshopt-packed. Reading that
   takes a page of code; the general loader is a hundred kilobytes of
   materials, animations and extensions this file cannot contain. */
const ARRAYS = { 5120: Int8Array, 5121: Uint8Array, 5122: Int16Array, 5123: Uint16Array, 5125: Uint32Array };
const NAMES = { POSITION: 'position', NORMAL: 'normal', _BAKED: 'baked', TEXCOORD_0: 'uv' };

async function fetched(url) {
    const response = await fetch(url);
    if (!response.ok) throw new Error(`${response.status} ${url}`);

    return response;
}

/**
 * Every part of the figure by node name: its geometry (right half, the left
 * one is its mirror image), the scale that turns stored units into
 * decimetres, and what the build measured about it.
 */
export async function loadModel() {
    const [file] = await Promise.all([fetched(modelUrl).then((r) => r.arrayBuffer()), MeshoptDecoder.ready]);
    const jsonLength = new DataView(file).getUint32(12, true);
    const gltf = JSON.parse(new TextDecoder().decode(new Uint8Array(file, 20, jsonLength)));
    const packed = new Uint8Array(file, 28 + jsonLength);

    const attribute = (index) => {
        const { bufferView, componentType, count, normalized } = gltf.accessors[index];
        const view = gltf.bufferViews[bufferView].extensions.EXT_meshopt_compression;
        const bytes = new Uint8Array(view.count * view.byteStride);
        MeshoptDecoder.decodeGltfBuffer(
            bytes, view.count, view.byteStride,
            packed.subarray(view.byteOffset, view.byteOffset + view.byteLength), view.mode, view.filter,
        );
        const values = new ARRAYS[componentType](bytes.buffer);

        return new BufferAttribute(values, values.length / count, normalized === true);
    };

    return new Map(gltf.scenes[0].nodes.map((index) => {
        const node = gltf.nodes[index];
        const right = gltf.nodes[node.children[0]];
        const [primitive] = gltf.meshes[right.mesh].primitives;
        const geometry = new BufferGeometry();
        Object.entries(primitive.attributes).forEach(([name, at]) => geometry.setAttribute(NAMES[name], attribute(at)));
        geometry.setIndex(attribute(primitive.indices));
        const { min, max } = gltf.accessors[primitive.attributes.POSITION];
        const scale = right.scale[0];

        return [node.name, {
            geometry,
            scale,
            paired: node.children.length > 1,
            min: min.map((v) => v * scale),
            max: max.map((v) => v * scale),
            ...node.extras,
        }];
    }));
}

/* Measurements, not pictures: a browser that colour-manages the file on
   its way in would bend every normal in it. */
async function loadGrey(url) {
    const blob = await fetched(url).then((r) => r.blob());
    const image = await createImageBitmap(blob, { colorSpaceConversion: 'none', premultiplyAlpha: 'none' });
    const texture = new Texture(image);
    texture.format = RedFormat;
    texture.colorSpace = NoColorSpace;
    texture.flipY = false;
    texture.generateMipmaps = false;
    texture.minFilter = texture.magFilter = LinearFilter;
    texture.needsUpdate = true;

    return texture;
}

export const loadRelief = () => loadGrey(reliefUrl);
export const loadShadow = () => loadGrey(shadowUrl);
