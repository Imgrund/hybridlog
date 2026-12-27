/* What scripts/body-model packed with meshopt, unpacked again.

   The decoder that comes with three is WebAssembly, and whether a page may
   compile any is up to whoever shows it: a chat that keeps to the letter of
   the MCP Apps specification allows a page its scripts and nothing else. The
   body has to stand there as well, and in plain JavaScript all of it takes
   some hundredths of a second, once.

   It reads what the model is made of and no more: vertices in version 0 of
   the format, triangles in version 1, directions folded onto a square.

   After the reference decoder of meshoptimizer by Jasper St. Pierre, which
   is distributed under the terms of the MIT License.
   Copyright (C) 2016-2026, by Arseny Kapoulkine. */
const VERTICES = 0xa0;
const TRIANGLES = 0xe1;

/* Differences of either sign are stored as 0, -1, 1, -2, 2 and so on. */
const signed = (value) => (value >>> 1) ^ -(value & 1);

/* Each byte of a vertex is a column of its own, kept as the differences from
   one row to the next. Sixteen of them share a width of zero, two, four or
   eight bits. One that needs more has all its bits set and stands in full
   behind the sixteen. */
function vertices(target, count, stride, source) {
    const most = Math.min((8192 / stride) & ~15, 256);
    const row = source.slice(source.length - stride);
    let at = 1;

    for (let first = 0; first < count; first += most) {
        const rows = Math.min(count - first, most);
        const groups = Math.ceil(rows / 16);

        for (let column = 0; column < stride; column++) {
            const widths = at;
            let value = row[column];
            let behind = at + Math.ceil(groups / 4);

            for (let i = 0, bits = 0; i < groups * 16; i++) {
                const place = i & 15;
                if (place === 0) {
                    bits = [0, 2, 4, 8][(source[widths + (i >> 6)] >> ((i >> 3) & 6)) & 3];
                    at = behind;
                    behind += bits * 2;
                }
                const bit = place * bits;
                const full = (1 << bits) - 1;
                let difference = (source[at + (bit >> 3)] >> (8 - bits - (bit & 7))) & full;
                if (difference === full && (bits === 2 || bits === 4)) difference = source[behind++];
                if (i < rows) target[(first + i) * stride + column] = value = (value + signed(difference)) & 255;
            }
            at = behind;
            row[column] = value;
        }
    }
}

/* A byte per triangle says where its corners come from: most triangles share
   an edge with one of the last sixteen, and most corners are the next new one
   or were in use a moment ago. Only the others are stored. */
function triangles(target, source) {
    const edges = new Uint32Array(32);
    const corners = new Uint32Array(16);
    const usual = source.length - 16;
    let at = 1 + target.length / 3;
    let edge = 0;
    let corner = 0;
    let next = 0;
    let last = 0;

    const share = (from, to) => {
        edges[edge] = from;
        edges[edge + 1] = to;
        edge = (edge + 2) & 31;
    };
    const keep = (index) => {
        corners[corner] = index;
        corner = (corner + 1) & 15;

        return index;
    };
    const recent = (back) => corners[(corner - back) & 15];
    const stored = () => {
        let value = 0;
        for (let shift = 0; ; shift += 7) {
            const byte = source[at++];
            value |= (byte & 127) << shift;
            if (byte < 128) return (last += signed(value));
        }
    };
    const find = (code) => {
        if (code === 0) return next++;

        return code === 15 ? stored() : recent(code);
    };

    for (let i = 0; i < target.length; i += 3) {
        const code = source[1 + i / 3];
        const from = code >> 4;
        const how = code & 15;
        let a, b, c;

        if (from < 15) {
            const shared = (edge - 2 - from * 2) & 31;
            a = edges[shared + 1];
            b = edges[shared];
            if (how === 0) c = keep(next++);
            else if (how < 13) c = recent(how + 1);
            else if (how === 13) c = keep(--last);
            else if (how === 14) c = keep(++last);
            else c = keep(stored());
        } else {
            // On its own. Two corners in one byte, and the usual pairs of
            // them in a table at the end.
            const both = how < 14 ? source[usual + how] : source[at++];
            if (how > 13 && both === 0) next = 0;
            a = how === 15 ? stored() : next++;
            b = find(both >> 4);
            c = find(both & 15);
            keep(a);
            if ((both >> 4) % 15 === 0) keep(b);
            if ((both & 15) % 15 === 0) keep(c);
            share(a, b);
        }
        share(b, c);
        share(c, a);
        target[i] = a;
        target[i + 1] = b;
        target[i + 2] = c;
    }
}

/* Two numbers and the length one stands for, back to three of that length. */
function directions(target, most) {
    for (let i = 0; i < target.length; i += 4) {
        let x = target[i] / target[i + 2];
        let y = target[i + 1] / target[i + 2];
        const z = 1 - Math.abs(x) - Math.abs(y);
        const under = Math.max(-z, 0);
        x -= x < 0 ? -under : under;
        y -= y < 0 ? -under : under;
        const length = most / Math.sqrt(x * x + y * y + z * z);
        target[i] = Math.round(x * length);
        target[i + 1] = Math.round(y * length);
        target[i + 2] = Math.round(z * length);
    }
}

/** The bytes of one view, from its EXT_meshopt_compression entry and what that points at. */
export function unpack({ count, byteStride, mode, filter }, source) {
    const wide = byteStride > 4;
    const { buffer } = new Uint8Array(count * byteStride);

    if (source[0] === VERTICES && mode === 'ATTRIBUTES') vertices(new Uint8Array(buffer), count, byteStride, source);
    else if (source[0] === TRIANGLES && mode === 'TRIANGLES') triangles(new (byteStride > 2 ? Uint32Array : Uint16Array)(buffer), source);
    else throw new Error(`${mode} packed as ${source[0]}`);

    if (filter === 'OCTAHEDRAL') directions(new (wide ? Int16Array : Int8Array)(buffer), wide ? 32767 : 127);

    return buffer;
}
