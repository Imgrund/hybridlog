/* ------------------------------------------------------------------ */
/* The light of the figure.                                            */
/*                                                                      */
/* One studio for everything on the turntable: a soft key from the      */
/* upper left, a cool rim from behind, a restrained fill. The lamps      */
/* belong to the room, so highlights travel over the fibres while the    */
/* body turns.                                                          */
/*                                                                      */
/* Own shaders instead of a physical material for one reason: a load is  */
/* read off its colour. What light may add to a colour is budgeted here  */
/* so that the mean over a muscle stays at the token of the legend.      */
/* ------------------------------------------------------------------ */

/* Colours arrive linear and leave as sRGB. The canvas is premultiplied:
   alpha 0 with a colour adds light, alpha 1 covers. The grain is half a
   step of an 8-bit channel, enough to keep dark gradients from banding. */
const output = /* glsl */ `
vec3 encode(vec3 c) {
    c = clamp(c, 0., 1.);
    return mix(1.055 * pow(c, vec3(1. / 2.4)) - .055, c * 12.92, vec3(lessThan(c, vec3(.0031308))));
}
float grain() {
    return (fract(52.9829189 * fract(dot(gl_FragCoord.xy, vec2(.06711056, .00583715)))) - .5) / 255.;
}
vec4 developed(vec3 colour, float alpha) {
    return vec4((encode(colour) + grain()) * alpha, alpha);
}`;

const lamps = /* glsl */ `
uniform float uDark;
const vec3 KEY = vec3(-.4915, .6703, .5563);
const vec3 RIM = vec3(.7894, .3158, -.5263);
const vec3 KICK = vec3(-.8630, .0986, -.4954);
float wrapped(float d, float w) { return clamp((d + w) / (1. + w), 0., 1.); }`;

/* Fill, key, and what is left of both at the bottom of a crease. */
export const STUDIO = { dark: [.34, 1.5, .06], light: [.72, .62, .24] };
const RECEIVED = /* glsl */ `
uniform vec3 uStudio;
float received(vec3 n, float open) {
    float key = wrapped(dot(n, KEY), .28);
    return mix(uStudio.z, 1., open) * (uStudio.x * (.875 + .375 * n.y) + uStudio.y * key * key);
}`;
/* The same sum on the other side of the bus, for the light meter: normal in
   view space, then the baked openness of the wide and of the near field. */
export function received([fill, key, floor], x, y, z, wide, near) {
    const open = wide ** 1.25 * (.3 + .7 * near);
    const facing = Math.max(0, (-.4915 * x + .6703 * y + .5563 * z + .28) / 1.28);

    return (floor + (1 - floor) * open) * (fill * (.875 + .375 * y) + key * facing * facing);
}

/* A loaded muscle is a lamp. What it sheds on the glass, the core and the
   turntable is the emission made visible without a blur pass. */
const spill = /* glsl */ `
#define LAMPS 8
uniform vec4 uLampAt[LAMPS];
uniform vec3 uLampColour[LAMPS];
vec3 spilled(vec3 at) {
    vec3 sum = vec3(0.);
    for (int i = 0; i < LAMPS; i++) {
        vec3 d = uLampAt[i].xyz - at;
        float q = 1. + dot(d, d) / (uLampAt[i].w * uLampAt[i].w);
        sum += uLampColour[i] / (q * q);
    }
    return sum;
}`;

export const bodyVertex = /* glsl */ `
attribute vec4 baked;
varying vec3 vNormal;
varying vec3 vEye;
varying vec3 vWorld;
varying vec3 vObject;
varying vec4 vBaked;
varying vec2 vUv;
invariant gl_Position;
void main() {
    vNormal = normal;
    vUv = uv;
    vBaked = vec4(baked.xy, baked.zw * 2. - 1.);
    vObject = position;
    vec4 world = modelMatrix * vec4(position, 1.);
    vWorld = world.xyz;
    vec4 view = viewMatrix * world;
    vEye = -view.xyz;
    gl_Position = projectionMatrix * view;
}`;

/* Muscle and core. The fine form of a muscle comes from a relief baked off
   the scan, stored in a frame that hangs from the vertical, so it needs no
   tangents. The fibre direction is stored as a doubled angle: a fibre has
   no front end, and the doubled angle interpolates across that. */
export const bodyFragment = /* glsl */ `
${output}
${lamps}
${RECEIVED}
${spill}
uniform mat3 normalMatrix;
uniform sampler2D uRelief;
uniform float uDetail;
uniform vec3 uColour;
uniform vec3 uNeutral;
uniform float uExposure;
uniform float uGlow;
uniform float uFlare;
uniform float uClaim;
uniform float uRecede;
uniform float uHatch;
uniform vec3 uHatchColour;
uniform vec4 uGhost;
uniform float uGhosted;
varying vec3 vNormal;
varying vec3 vEye;
varying vec3 vWorld;
varying vec3 vObject;
varying vec4 vBaked;
varying vec2 vUv;

/* A shoulder: light above the exposure bends towards a ceiling instead of
   clipping, so a bright muscle keeps its hue and its fibres. */
float held(float light, float ceiling) {
    return light / pow(1. + pow(light / ceiling, 4.), .25);
}

void main() {
    vec3 n = normalize(vNormal);
    vec3 across = normalize(cross(vec3(0., 1., 0.), n) + vec3(1e-5, 0., 0.));
    vec3 along = cross(n, across);
    vec2 fold = vec2(0.);
    vec3 fibre = along;
    float clarity = 0.;
    #ifdef FIBRES
        fold = (texture2D(uRelief, vUv).rg * 255. - 128.) / 127. * uDetail;
        float turn = .5 * atan(vBaked.w, vBaked.z);
        fibre = across * cos(turn) + along * sin(turn);
        clarity = min(1., length(vBaked.zw)) * uDetail;
    #endif
    float flat2 = dot(fold, fold);
    vec3 N = normalize(normalMatrix * (n * sqrt(max(0., 1. - flat2)) + across * fold.x + along * fold.y));
    vec3 smoothN = normalize(normalMatrix * n);
    vec3 T = normalize(normalMatrix * fibre);
    T = normalize(T - N * dot(T, N));
    vec3 V = normalize(vEye);
    float facing = clamp(dot(N, V), 0., 1.);
    float edge = 1. - clamp(dot(smoothN, V), 0., 1.);

    float open = pow(vBaked.x, 1.25) * mix(.3, 1., vBaked.y) * (1. - .7 * flat2);
    float key = wrapped(dot(N, KEY), .28);
    key *= key;
    float light = received(N, open) * uExposure;
    float rim = pow(edge, 2.6) * smoothstep(-.15, .75, dot(smoothN, RIM));
    float kick = pow(edge, 3.2) * smoothstep(-.1, .8, dot(smoothN, KICK));

    /* The highlight of a bundle of threads: it lies across their run, and
       is held inside the lobe an even surface would have. */
    vec3 H = normalize(KEY + V);
    float th = dot(T, H);
    float nh = clamp(dot(N, H), 0., 1.);
    float sheen = mix(pow(nh, 22.) * .7, pow(max(0., 1. - th * th), 34.) * pow(nh, 4.), clarity);

    float load = uGlow * uClaim;
    float claimed = smoothstep(0., .12, load);
    vec3 colour = uColour;
    vec3 lit;
    if (uDark > .5) {
        /* Emission: brightest where the muscle is thickest towards the eye,
           still sunk where its neighbours close in. */
        float inner = (.62 + .5 * facing) * mix(.4, 1., open);
        lit = colour * held(mix(light, .4 * light + .5 * inner, load) * mix(1., 1.27, claimed), mix(2.4, 1.3, load));
        lit += sheen * open * mix(vec3(.085, .096, .112), colour * .16 + .02, claimed);
        lit += (rim * vec3(.115, .145, .19) + kick * vec3(.04, .05, .065)) * mix(1., .3, claimed) * mix(.35, 1., open);
        lit += colour * uFlare * (.35 + .75 * facing);
    } else {
        /* Plaster and ink: light can only take away from white, and where
           ink pools it grows deeper instead of greyer. */
        float shade = mix(.42, 1., open);
        vec3 pooled = pow(colour, vec3(1. + .4 * (1. - shade) * load));
        vec3 tint = mix(vec3(.80, .85, .93), vec3(1.04, 1.01, .96), clamp(key * 1.25, 0., 1.));
        lit = pooled * tint * held(light * mix(1., 1.3, claimed), 1.35);
        lit += sheen * shade * mix(.05, .07, load);
        lit -= rim * lit * .25;
        lit = mix(lit, pow(colour, vec3(1.35)), uFlare * .8);
    }
    #ifndef FIBRES
        lit += colour * spilled(vWorld) * open * 3.;
    #endif

    if (uHatch > .5) {
        float band = abs(fract((vObject.x + vObject.y) / 260.) - .5);
        float soft = fwidth((vObject.x + vObject.y) / 260.);
        lit = mix(lit, uHatchColour * held(light * mix(1.05, 1.5, uDark), 1.8), smoothstep(.17 + soft, .17 - soft, band));
    }

    /* Stepping back keeps the form and gives up the claim. */
    float grey = dot(lit, vec3(.2126, .7152, .0722));
    vec3 quiet = uNeutral * light;
    lit = mix(lit, mix(quiet, vec3(grey), .15), uRecede);

    /* The ghost: one flat tone with a breath of edge, so nothing but the
       picked muscle can be taken for part of the answer. */
    vec3 ghost = uGhost.rgb * (.75 + .5 * key);
    float veil = uGhost.a * (.85 + .7 * pow(edge, 2.));
    gl_FragColor = developed(mix(lit, ghost, uGhosted), mix(1., veil, uGhosted));
}`;

/* Which zone is where, and which of them wears an edge: read by the
   outline and by the finger. */
export const maskFragment = /* glsl */ `
uniform vec3 uMask;
void main() { gl_FragColor = vec4(uMask, 1.); }`;

export const depthFragment = /* glsl */ `
void main() { gl_FragColor = vec4(0.); }`;

/* The skin around the muscles, as dark glass: nothing where one looks
   straight through it, an edge where it turns away. */
export const glassFragment = /* glsl */ `
${output}
${lamps}
${spill}
uniform mat3 normalMatrix;
uniform vec3 uInk;
uniform float uGlass;
varying vec3 vNormal;
varying vec3 vEye;
varying vec3 vWorld;
varying vec4 vBaked;
void main() {
    vec3 N = normalize(normalMatrix * normalize(vNormal));
    vec3 V = normalize(vEye);
    float edge = 1. - clamp(dot(N, V), 0., 1.);
    float lobe = pow(edge, 3.4);
    float right = smoothstep(-.3, .8, dot(N, RIM));
    float left = smoothstep(-.2, .8, dot(N, KICK));
    float top = smoothstep(.1, 1., N.y);
    float shine = pow(clamp(dot(N, normalize(KEY + V)), 0., 1.), 70.);
    if (uDark > .5) {
        vec3 light = vec3(.50, .62, .80) * lobe * (.10 + .75 * right + .34 * left + .28 * top) * mix(.4, 1., vBaked.x);
        light += vec3(.75, .85, 1.) * shine * .05;
        light += spilled(vWorld) * (.05 + 1.7 * pow(edge, 2.2));
        /* The glass darkens what lies behind its edge a little, which is
           what makes it a body and not a halo. */
        gl_FragColor = vec4((encode(light) + grain()) * uGlass, .30 * pow(edge, 2.) * uGlass);
    } else {
        /* On paper the skin is frosted: it fills the gap between muscle and
           outline with the tone of plaster, and only its last grazing bit
           draws the contour. */
        float key = wrapped(dot(N, KEY), .4);
        float veil = smoothstep(.12, .85, edge) * .62;
        float line = pow(edge, 7.) * .5 * (.5 + .7 * right);
        vec3 frost = mix(vec3(.36, .40, .47), vec3(.80, .81, .82), key * key) * mix(.75, 1., vBaked.x);
        vec3 tone = mix(frost, vec3(.13, .16, .21), line);
        float body = clamp(veil + line, 0., 1.) * uGlass;
        float glint = shine * .30 * uGlass;
        gl_FragColor = vec4(encode(tone) * body + glint, body + glint);
    }
}`;

/* The heart, seen the way a chest film shows it: thin where one looks
   straight through, dense where its walls turn away. That is what gives a
   shape its volume without a single opaque pixel over the muscle. */
export const heartFragment = /* glsl */ `
${output}
${lamps}
uniform mat3 normalMatrix;
uniform vec3 uColour;
uniform float uAlpha;
varying vec3 vNormal;
varying vec3 vEye;
varying vec4 vBaked;
void main() {
    vec3 N = normalize(normalMatrix * normalize(vNormal));
    vec3 V = normalize(vEye);
    float edge = 1. - clamp(dot(N, V), 0., 1.);
    float key = wrapped(dot(N, KEY), .3);
    float shine = pow(clamp(dot(N, normalize(KEY + V)), 0., 1.), 28.);
    float wall = pow(edge, 1.7);
    float depth = 1. - vBaked.x * vBaked.y;
    vec3 lit = uColour * (.32 + 1.05 * key * key + .9 * wall) * mix(1., .45, depth);
    lit += shine * vec3(.34, .26, .25);
    float seen = clamp(.5 + .75 * wall + .35 * depth + .6 * shine, 0., 1.35);
    gl_FragColor = developed(lit, min(1., uAlpha * seen));
}`;

export const floorVertex = /* glsl */ `
varying vec3 vWorld;
varying vec3 vLocal;
varying vec3 vNormal;
varying vec3 vEye;
void main() {
    vLocal = position;
    vNormal = normal;
    vec4 world = modelMatrix * vec4(position, 1.);
    vWorld = world.xyz;
    vec4 view = viewMatrix * world;
    vEye = -view.xyz;
    gl_Position = projectionMatrix * view;
}`;

/* The turntable. Its rim is a measuring tape wrapped around a disc: marks
   every five degrees, longer at fifteen, and one strip of blue tape at the
   front of the body, which is what tells front from back in any view. */
export const floorFragment = /* glsl */ `
${output}
${lamps}
${spill}
uniform sampler2D uShadow;
uniform float uShadowSpan;
uniform float uRadius;
uniform float uDepth;
uniform float uTall;
uniform vec3 uCard;
uniform vec3 uInk;
uniform vec3 uTape;
uniform mat3 normalMatrix;
varying vec3 vWorld;
varying vec3 vLocal;
varying vec3 vNormal;
varying vec3 vEye;
float line(float d, float half_) {
    float w = max(fwidth(d), 1e-4);
    return smoothstep(half_ + w * .75, half_ - w * .25, abs(d)) * min(1., half_ * 2.4 / w + .25);
}
void main() {
    float r = length(vLocal.xz);
    float angle = degrees(atan(vLocal.x, vLocal.z));
    #ifdef GROUND
        /* What the disc itself does to the room: a pool of light it stands
           in, and the shadow it throws. */
        float pool = exp(-pow(r / (uRadius * 1.75), 2.) * 1.6);
        float thrown = exp(-pow(max(0., r - uRadius * .96) / (uRadius * .24), 1.35));
        vec3 light = uDark > .5 ? vec3(.030, .034, .040) * pool + spilled(vWorld) * .10 * pool : vec3(0.);
        float dark = uDark > .5 ? .62 * thrown : .24 * thrown;
        /* The stage ends below the turntable, the light on its floor must
           not end with an edge. */
        float low = smoothstep(0., .13, gl_FragCoord.y / uTall);
        gl_FragColor = vec4(encode(light) * pool, dark) * low;
    #else
        vec3 V = normalize(vEye);
        float front = smoothstep(9.4, 9., abs(angle));
        float five = abs(fract(angle / 5. + .5) - .5) * 5.;
        float fifteen = abs(fract(angle / 15. + .5) - .5) * 15.;
        vec3 lit;
        #ifdef RIM_WALL
            float up = vLocal.y / uDepth + 1.;
            vec3 N = normalize(normalMatrix * vNormal);
            float key = wrapped(dot(N, KEY), .45);
            float edge = pow(1. - clamp(dot(N, V), 0., 1.), 3.);
            float grazing = smoothstep(.06, .4, dot(N, V));
            float mark = max(line(radians(five) * uRadius, .012) * step(.52, up), line(radians(fifteen) * uRadius, .02) * step(.2, up));
            vec3 base = uDark > .5 ? uCard * (.75 + 2.6 * key) : uCard * (.60 + .34 * key);
            vec3 ink = uDark > .5 ? uInk * (.30 + .35 * key) : uInk * 1.6;
            lit = mix(base, ink, mark * grazing * (1. - front) * (uDark > .5 ? .85 : .7));
            lit = mix(lit, uTape * (.62 + .62 * key), front);
            lit += uDark > .5 ? edge * vec3(.10, .125, .16) * smoothstep(-.2, .8, dot(N, RIM)) : vec3(0.);
        #else
            float shade = texture2D(uShadow, vLocal.xz / uShadowSpan + .5).r;
            float lamp = exp(-dot(vWorld.xz - vec2(-.9, .8), vWorld.xz - vec2(-.9, .8)) / (uRadius * uRadius * .85));
            float mark = max(
                line(radians(fifteen) * r, .014) * step(uRadius * .925, r),
                line(r - uRadius * .905, .012)
            ) * step(r, uRadius * .985);
            float strip = front * step(uRadius * .9, r);
            float lip = smoothstep(uRadius * .992, uRadius, r);
            if (uDark > .5) {
                lit = uCard * (1.15 + 2.1 * lamp) * mix(.1, 1., shade);
                lit = mix(lit, uInk * .42, mark * .55);
                lit = mix(lit, uTape * .95, strip);
                lit += lip * vec3(.10, .115, .135);
                lit += spilled(vWorld) * .55 * mix(.35, 1., shade);
            } else {
                lit = uCard * (.86 + .14 * lamp) * mix(vec3(.38, .40, .46), vec3(1.), shade);
                lit = mix(lit, uInk * 2., mark * .5);
                lit = mix(lit, uTape, strip);
            }
        #endif
        gl_FragColor = developed(lit, 1.);
    #endif
}`;

/* Covers the canvas with one triangle. */
export const screenVertex = /* glsl */ `
varying vec2 vUv;
void main() {
    vUv = position.xy * .5 + .5;
    gl_Position = vec4(position.xy, 0., 1.);
}`;

/* An edge around the zones that need one, in the mask's own pixels: the
   coverage found around a point, less what the zone covers itself. */
export const edgeFragment = /* glsl */ `
${output}
uniform sampler2D uMask;
uniform vec2 uTexel;
uniform float uWidth;
uniform vec3 uFlag;
uniform vec3 uLight;
uniform vec2 uShown;
varying vec2 vUv;
void main() {
    vec2 around = vec2(0.);
    vec2 sum = vec2(0.);
    for (int i = 0; i < 12; i++) {
        float a = float(i) * .5235988;
        vec2 there = texture2D(uMask, vUv + vec2(cos(a), sin(a)) * uTexel * uWidth).gb;
        around = max(around, there);
        sum += there;
    }
    if (max(around.x, around.y) < .01) discard;
    /* The value in the mask is how strongly the edge is drawn. It ends one
       pixel inside the zone: the outermost pixels of the muscle are half
       background and would show as a dotted line between the two. */
    vec2 own = min(
        min(texture2D(uMask, vUv + uTexel * .5).gb, texture2D(uMask, vUv - uTexel * .5).gb),
        min(texture2D(uMask, vUv + uTexel * vec2(.5, -.5)).gb, texture2D(uMask, vUv + uTexel * vec2(-.5, .5)).gb)
    );
    vec2 inside = smoothstep(vec2(.4), vec2(.9), own / max(around, .01));
    /* A slit between two heads of the same muscle is no edge of the zone. */
    vec2 slit = smoothstep(vec2(.66), vec2(.84), sum / 12. / max(around, .01));
    vec2 rim = smoothstep(.2, .45, around) * (1. - inside) * (1. - slit) * around * uShown;
    float a = max(rim.x, rim.y);
    if (a < .004) discard;
    vec3 colour = mix(uFlag, uLight, rim.y / (rim.x + rim.y));
    gl_FragColor = vec4(encode(colour) * a, a);
}`;

/* Two halves of one grey picture become the two channels of one texture,
   so a muscle costs one fetch and mip levels cannot mix the halves. */
export const packFragment = /* glsl */ `
uniform sampler2D uSource;
varying vec2 vUv;
void main() {
    gl_FragColor = vec4(
        texture2D(uSource, vec2(vUv.x * .5, vUv.y)).r,
        texture2D(uSource, vec2(vUv.x * .5 + .5, vUv.y)).r, 0., 1.
    );
}`;
