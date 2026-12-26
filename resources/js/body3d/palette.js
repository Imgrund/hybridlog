import { Color } from 'three';

/* CSS owns the palette. The solid reads the computed tokens, so it stands
   on exactly the ramp the flat map and the legend use, in both themes. */
const linear = (host, token) => new Color(getComputedStyle(host).getPropertyValue(token).trim()).toArray();

/* Between two steps the colour travels through OKLab, where the ramp was
   spaced: a mix in RGB would sag in lightness half way and put a dent into
   an order the legend promises to be even. */
const cbrt = Math.cbrt;
function toLab([r, g, b]) {
    const l = cbrt(0.4122214708 * r + 0.5363325363 * g + 0.0514459929 * b);
    const m = cbrt(0.2119034982 * r + 0.6806995451 * g + 0.1073969566 * b);
    const s = cbrt(0.0883024619 * r + 0.2817188376 * g + 0.6299787005 * b);

    return [
        0.2104542553 * l + 0.793617785 * m - 0.0040720468 * s,
        1.9779984951 * l - 2.428592205 * m + 0.4505937099 * s,
        0.0259040371 * l + 0.7827717662 * m - 0.808675766 * s,
    ];
}
function fromLab([L, a, b]) {
    const l = (L + 0.3963377774 * a + 0.2158037573 * b) ** 3;
    const m = (L - 0.1055613458 * a - 0.0638541728 * b) ** 3;
    const s = (L - 0.0894841775 * a - 1.291485548 * b) ** 3;

    return [
        4.0767416621 * l - 3.3077115913 * m + 0.2309699292 * s,
        -1.2684380046 * l + 2.6097574011 * m - 0.3413193965 * s,
        -0.0041960863 * l - 0.7034186147 * m + 1.707614701 * s,
    ].map((v) => Math.max(0, v));
}
const mix = (a, b, t) => a.map((v, i) => v + (b[i] - v) * t);

/**
 * The tokens of the theme on screen, as linear colours.
 *
 * `ramp(position)` is continuous over the same 0..1 the reading carries.
 * A step of the legend covers a tenth of it and shows its own colour at
 * its middle, so the solid passes through every colour the legend prints.
 */
export function readPalette(host, steps) {
    const neutral = toLab(linear(host, '--map-neutral'));
    const load = Array.from({ length: steps }, (_, i) => toLab(linear(host, `--load-${i}`)));
    const edge = 0.5 / steps;

    return {
        neutral: fromLab(neutral),
        hatch: linear(host, '--map-hatch'),
        flag: linear(host, '--map-flag'),
        ink: linear(host, '--text-primary'),
        tape: linear(host, '--tape-blue'),
        card: linear(host, '--card'),
        ramp(position) {
            if (position <= 0) return fromLab(neutral);
            if (position < edge) return fromLab(mix(neutral, load[0], position / edge));
            const at = Math.min(steps - 1, position * steps - 0.5);
            const step = Math.min(steps - 2, Math.floor(at));

            return fromLab(mix(load[step], load[step + 1], at - step));
        },
    };
}
