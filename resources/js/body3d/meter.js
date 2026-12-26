import { PITCH } from './rig.js';
import { received, STUDIO } from './shaders.js';

const BINS = 12;
const EVERY = 5;

/* A light meter. A chest faces the lamp and a belly does not, so the same
   load would reach the eye as two different colours, and the legend could
   be read off neither. What a zone catches on average is taken out of its
   shading again; its own form, the fibres and the light travelling over
   them stay.

   Measured once per theme over every fifth triangle: for each of twelve
   directions, the light on what faces the eye. What lies deep between its
   neighbours is rarely seen and counts for little. */
export function meter({ geometry }, theme) {
    const { position, normal, baked } = geometry.attributes;
    const index = geometry.index.array;
    const [cos, sin] = [Math.cos(PITCH), Math.sin(PITCH)];
    const light = new Float32Array(BINS);
    const seen = new Float32Array(BINS);
    const turns = Array.from({ length: BINS }, (_, i) => [Math.cos((2 * Math.PI * i) / BINS), Math.sin((2 * Math.PI * i) / BINS)]);

    for (let t = 0; t < index.length; t += 3 * EVERY) {
        const [a, b, c] = [index[t], index[t + 1], index[t + 2]];
        const area = triangle(position, a, b, c);
        const x = normal.getX(a);
        const y = normal.getY(a);
        const z = normal.getZ(a);
        const wide = baked.getX(a);
        const near = baked.getY(a);
        for (const side of [1, -1]) {
            turns.forEach(([co, si], bin) => {
                const across = side * x * co + z * si;
                const depth = z * co - side * x * si;
                const up = y * cos - depth * sin;
                const out = y * sin + depth * cos;
                if (out <= 0) return;
                seen[bin] += out * area * wide;
                light[bin] += out * area * wide * received(STUDIO[theme], across, up, out, wide, near);
            });
        }
    }

    return light.map((sum, bin) => sum / seen[bin]);
}

function triangle(at, a, b, c) {
    const [ux, uy, uz] = [at.getX(b) - at.getX(a), at.getY(b) - at.getY(a), at.getZ(b) - at.getZ(a)];
    const [vx, vy, vz] = [at.getX(c) - at.getX(a), at.getY(c) - at.getY(a), at.getZ(c) - at.getZ(a)];

    return Math.hypot(uy * vz - uz * vy, uz * vx - ux * vz, ux * vy - uy * vx);
}

/** The reading for a direction between two measured ones. */
export function readMeter(light, yaw) {
    const at = (((yaw / (2 * Math.PI)) % 1) + 1) % 1 * BINS;
    const low = Math.floor(at);

    return light[low % BINS] + (light[(low + 1) % BINS] - light[low % BINS]) * (at - low);
}
