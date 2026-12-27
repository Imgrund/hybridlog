/* ------------------------------------------------------------------ */
/* The body map as a solid.                                            */
/*                                                                      */
/* Loaded on demand and never from the main bundle. The flat map is the */
/* surface that always works; what arrives here is a second rendering of */
/* the same state, so anything that cannot run it loses a view, never a   */
/* feature.                                                             */
/*                                                                      */
/* Model: BodyParts3D, rebuilt by scripts/body-model. CC BY-SA 2.1       */
/* Japan, credit and terms: resources/models/CREDITS.md.                 */
/* ------------------------------------------------------------------ */

import {
    BufferAttribute, BufferGeometry, CircleGeometry, CylinderGeometry, EqualStencilFunc, Group, LinearFilter,
    LinearMipmapLinearFilter, Mesh, OrthographicCamera, PerspectiveCamera, PlaneGeometry, ReplaceStencilOp, RGFormat,
    Scene, ShaderMaterial, Vector2, Vector3, Vector4, WebGLRenderer, WebGLRenderTarget,
} from 'three';
import { loadModel, loadRelief, loadShadow } from './asset.js';
import { bindGestures } from './gestures.js';
import { createHeartbeat } from './heart.js';
import { meter, readMeter } from './meter.js';
import { readPalette } from './palette.js';
import { createRig, PITCH } from './rig.js';
import {
    bodyFragment, bodyVertex, depthFragment, edgeFragment, floorFragment, floorVertex, glassFragment, heartFragment,
    maskFragment, packFragment, screenVertex, STUDIO,
} from './shaders.js';

/* What a tap on the heart selects. Not a mesh name but the key of the
   cardiovascular system in the findings list, which is what the marker on
   the flat map selects too, so both end in the same panel. */
export const ORGAN_PICK = 'heart';

/* Parts that make no claim about load, so none of them ever takes a colour
   off the ramp: muscles no zone answers for, the inside of the figure, its
   skin, its heart. */
const INERT = 'NONE';
const CORE = 'CORE';
const SHELL = 'SHELL';
const HEART = 'HEART';

/* One pass per layer, see draw(). */
const FLOOR = 0;
const BODY = 1;
const ORGAN = 2;
const GLASS = 3;
const PICK = 4;

/* What everything else turns into once a muscle is picked: faint enough
   that a covered pick reads straight through it, present enough that the
   body is still there to place the pick in.

   The two themes need opposite recipes and the numbers are measured, not
   guessed. Against the dark card a pale ghost at low opacity separates by
   0.21 in OKLab lightness. The same recipe against the light card measured
   0.028, which is nothing. So the light theme gets a genuinely dark ghost
   and roughly twice the opacity. Linear colours, alpha last. */
const GHOST = { dark: [0.071, 0.074, 0.083, 0.16], light: [0.05, 0.053, 0.06, 0.3] };

/* The heart gets a colour the ramp cannot lend it: the ramp is blue and
   means load. Warm and desaturated at a third of full strength is what an
   organ showing through a chest looks like; a solid red one would read as
   an alarm. `picked` stays short of opaque for the same reason. */
const HEART_TONE = {
    dark: { colour: [0.6, 0.12, 0.13], alpha: 0.5, picked: 0.9 },
    light: { colour: [0.42, 0.045, 0.055], alpha: 0.42, picked: 0.92 },
};

/* The turntable, in the units of the model: a unit is a decimetre. */
const DISC = { radius: 4.3, depth: 0.34 };
const DISTANCE = 52;
/* What the mean over a muscle is exposed to, so that its middle tone is the
   colour the legend prints. Measured, see scripts/body-model/README.md. */
const EXPOSURE = { dark: 0.82, light: 0.95 };
const LAMPS = 8;
const DEGREE = Math.PI / 180;
const BIN = 15;

const ease = (value, goal, tau, dt) => {
    const next = goal + (value - goal) * Math.exp(-dt / tau);

    return Math.abs(next - goal) < 0.002 ? goal : next;
};
const smooth = (t) => t * t * (3 - 2 * t);

/**
 * @param {HTMLElement} host     the element the canvas fills
 * @param {object} options
 * @param {{steps: number, bands: object}} options.scale
 * @param {boolean} options.organ  whether there is something to say about the
 *     heart; without it the chest is all muscle
 * @param {(key: string|null, open?: boolean) => void} options.onPick
 *     a zone key or ORGAN_PICK, null beside the body; `open` never closes it again
 * @param {(key: string|null) => void} options.onHover
 * @param {(share: number) => void} options.onProgress
 * @param {() => void} options.onTurn                  turned by hand
 * @param {(view: object) => void} options.onFrame     after every drawn frame
 * @param {() => void} options.onLost                  the graphics context is gone
 */
export async function mount(host, { scale, organ: told, onPick, onHover, onProgress, onTurn, onFrame, onLost }) {
    // Everything that can fail comes before anything is built.
    const [model, shadow] = await Promise.all([loadModel(), loadShadow()]);
    onProgress(0.7);

    const renderer = new WebGLRenderer({ alpha: true, antialias: true, stencil: true, powerPreference: 'high-performance' });
    // Two is the point past which retina costs pixels without showing
    // more; phones with a DPR of 3 would pay 2.25x for nothing.
    const density = Math.min(window.devicePixelRatio || 1, 2);
    renderer.setPixelRatio(density);
    renderer.setClearAlpha(0);
    renderer.autoClear = false;
    renderer.domElement.setAttribute('aria-hidden', 'true');

    const scene = new Scene();
    const camera = new PerspectiveCamera(20, 1, 20, 90);
    const turntable = new Group();
    scene.add(turntable);

    const scheme = window.matchMedia('(prefers-color-scheme: dark)');
    const lessMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    let palette = null;
    let dark = true;

    /* ------------------------------------------------------ materials */

    const shared = {
        uDark: { value: 1 },
        uStudio: { value: new Vector3() },
        uDetail: { value: 0 },
        uRelief: { value: null },
        uGhost: { value: new Vector4() },
        uNeutral: { value: new Vector3() },
        uHatchColour: { value: new Vector3() },
        uLampAt: { value: Array.from({ length: LAMPS }, () => new Vector4(0, 0, 0, 1)) },
        uLampColour: { value: Array.from({ length: LAMPS }, () => new Vector3()) },
    };
    const material = (options) => new ShaderMaterial({ transparent: true, premultipliedAlpha: true, ...options });
    const bodyMaterial = (claims) => material({
        vertexShader: bodyVertex,
        fragmentShader: bodyFragment,
        defines: claims === null ? {} : { FIBRES: '' },
        // Every muscle leaves behind whether it carries a load, see `glass`.
        stencilWrite: true, stencilZPass: ReplaceStencilOp,
        uniforms: {
            ...shared,
            uColour: { value: new Vector3() },
            uExposure: { value: 1 },
            uGlow: { value: 0 },
            uFlare: { value: 0 },
            uClaim: { value: claims ? 1 : 0 },
            uRecede: { value: 0 },
            uHatch: { value: 0 },
            uGhosted: { value: 0 },
        },
    });
    const depthOnly = material({ vertexShader: bodyVertex, fragmentShader: depthFragment, colorWrite: false });
    const maskMaterial = new ShaderMaterial({
        vertexShader: bodyVertex, fragmentShader: maskFragment, uniforms: { uMask: { value: new Vector3() } },
    });
    // The skin shines less over a loaded muscle than beside it: what it adds
    // there would be read as load.
    const [glass, glassOverLoad] = [0, 1].map((stencilRef) => material({
        vertexShader: bodyVertex, fragmentShader: glassFragment, depthWrite: false,
        stencilWrite: true, stencilFunc: EqualStencilFunc, stencilRef,
        uniforms: { ...shared, uGlass: { value: 1 } },
    }));
    const organTone = material({
        vertexShader: bodyVertex, fragmentShader: heartFragment,
        uniforms: { ...shared, uColour: { value: new Vector3() }, uAlpha: { value: 0 } },
    });
    const floorUniforms = {
        ...shared,
        uShadow: { value: shadow },
        uShadowSpan: { value: 11 },
        uTall: { value: 1 },
        uRadius: { value: DISC.radius },
        uDepth: { value: DISC.depth },
        uCard: { value: new Vector3() },
        uInk: { value: new Vector3() },
        uTape: { value: new Vector3() },
    };
    const floorMaterial = (define) => material({
        vertexShader: floorVertex, fragmentShader: floorFragment, uniforms: floorUniforms,
        defines: define ? { [define]: '' } : {}, depthTest: false, depthWrite: false,
    });

    /* --------------------------------------------------------- figure */

    /* A part is its right half and the mirror image of it. */
    function build(name, tone, layer, order = 0, pivot = new Group()) {
        const part = model.get(name);
        (part.paired ? [1, -1] : [1]).forEach((side) => {
            const mesh = new Mesh(part.geometry, tone);
            mesh.scale.set(side * part.scale, part.scale, part.scale);
            mesh.frustumCulled = false;
            mesh.renderOrder = order;
            mesh.layers.set(layer);
            mesh.onBeforeRender = (r, s, c, g, used) => {
                if (used !== maskMaterial) return;
                maskMaterial.uniforms.uMask.value.set(...(part.mask ?? [0, 0, 0]));
                maskMaterial.uniformsNeedUpdate = true;
            };
            pivot.add(mesh);
        });
        turntable.add(pivot);

        return pivot;
    }

    const names = [...model.keys()].filter((name) => ![INERT, CORE, SHELL, HEART].includes(name));
    const zones = new Map(names.map((name, i) => {
        const part = model.get(name);
        const tone = bodyMaterial(true);
        part.index = i + 1;

        return [name, {
            ...part,
            tone,
            pivot: build(name, tone, BODY),
            // Two arms stand far apart; a chest is one thing. What is
            // looked at is one of the two, or both at once.
            lateral: part.min[0] > -part.max[0] ? part.min[0] > 1.15 : part.max[0] < -1.15,
            ramp: 0, goal: 0, flare: 0, solid: 0, recede: 0, hatched: false,
        }];
    }));
    const inert = bodyMaterial(false);
    build(INERT, inert, BODY);
    const core = bodyMaterial(null);
    build(CORE, core, BODY);
    const exposed = [...zones.values(), { ...model.get(INERT), tone: inert }, { ...model.get(CORE), tone: core }];
    build(SHELL, depthOnly, GLASS, 0);
    build(SHELL, glass, GLASS, 1);
    build(SHELL, glassOverLoad, GLASS, 1);

    // A beat is a scale about the heart's own middle.
    const organ = model.get(HEART);
    const organAt = organ.min.map((v, i) => (v + organ.max[i]) / 2);
    const heart = build(HEART, depthOnly, ORGAN, 0);
    build(HEART, organTone, ORGAN, 1, heart);
    heart.visible = told;
    heart.position.set(...organAt);
    heart.children.forEach((mesh) => mesh.position.set(...organAt.map((v) => -v)));

    const skin = model.get(SHELL);
    const height = skin.max[1];
    const halfWidth = Math.max(-skin.min[0], skin.max[0]);

    /* ------------------------------------------------------ turntable */

    const ground = new Mesh(new PlaneGeometry(40, 40).rotateX(-Math.PI / 2), floorMaterial('GROUND'));
    ground.position.y = -DISC.depth;
    const wall = new Mesh(
        new CylinderGeometry(DISC.radius, DISC.radius, DISC.depth, 160, 1, true).translate(0, -DISC.depth / 2, 0),
        floorMaterial('RIM_WALL'),
    );
    const top = new Mesh(new CircleGeometry(DISC.radius, 160).rotateX(-Math.PI / 2), floorMaterial(null));
    scene.add(ground);
    turntable.add(wall, top);
    [ground, wall, top].forEach((mesh, order) => {
        mesh.frustumCulled = false;
        mesh.renderOrder = order;
        mesh.layers.set(FLOOR);
    });

    /* ------------------------------------------------- mask and edges */

    const screen = new Scene();
    const flat = new OrthographicCamera(-1, 1, 1, -1, 0, 1);
    const triangle = new BufferGeometry();
    triangle.setAttribute('position', new BufferAttribute(new Float32Array([-1, -1, 0, 3, -1, 0, -1, 3, 0]), 3));
    const mask = new WebGLRenderTarget(1, 1, { minFilter: LinearFilter, magFilter: LinearFilter });
    const edges = material({
        vertexShader: screenVertex, fragmentShader: edgeFragment, depthTest: false, depthWrite: false,
        uniforms: {
            uMask: { value: mask.texture },
            uTexel: { value: new Vector2() },
            uWidth: { value: 1.7 * density - 0.5 },
            uFlag: { value: new Vector3() },
            uLight: { value: new Vector3() },
            uShown: { value: new Vector2(1, 1) },
        },
    });
    const cover = new Mesh(triangle, edges);
    cover.frustumCulled = false;
    screen.add(cover);
    let maskStale = true;

    /* ----------------------------------------------------------- view */

    const rig = createRig({ middle: (height - DISC.depth - DISC.radius * Math.sin(PITCH)) / 2, height, halfWidth });
    const view = { width: 0, height: 0, scale: 1, x: 0, y: 0, goalX: 0, goalY: 0 };
    let insets = { top: 0, right: 0, bottom: 0, left: 0 };
    let clear = null;

    /* The figure fills what the stage leaves free, head to turntable. */
    function fit() {
        const tall = view.height - insets.top - insets.bottom;
        const wide = view.width - insets.left - insets.right;
        const figure = height + DISC.depth + DISC.radius * Math.sin(PITCH) + 0.1;
        view.scale = Math.max(1, Math.min(tall / figure, wide / (2 * halfWidth)));
        camera.fov = 2 * Math.atan(view.height / view.scale / 2 / DISTANCE) / DEGREE;
        camera.aspect = view.width / view.height;
        aim();
    }
    /* Where the point looked at lands: the middle of the free part. */
    function aim() {
        const free = clear ?? insets;
        view.goalX = (free.left - free.right) / 2;
        view.goalY = (free.top - free.bottom) / 2;
    }

    function resize() {
        const width = host.clientWidth;
        const tall = host.clientHeight;
        if (!width || !tall || (width === view.width && tall === view.height)) return;
        const first = view.width === 0;
        Object.assign(view, { width, height: tall });
        renderer.setSize(width, tall, false);
        mask.setSize(width * density, tall * density);
        edges.uniforms.uTexel.value.set(1 / mask.width, 1 / mask.height);
        floorUniforms.uTall.value = mask.height;
        fit();
        if (first) Object.assign(view, { x: view.goalX, y: view.goalY });
        if (selected) travel(true);
        request();
    }

    const spot = new Vector3();
    const up = new Vector3(0, 1, 0);
    /* Where a point of the body is on the stage, in its CSS pixels. */
    function place(point) {
        spot.set(...point).applyAxisAngle(up, rig.yaw).project(camera);

        return [(spot.x * 0.5 + 0.5) * view.width, (0.5 - spot.y * 0.5) * view.height];
    }

    const bin = (yaw) => ((Math.round(yaw / DEGREE / BIN) % 24) + 24) % 24;
    /* Seen area per direction, for the right side, the left one, or both. */
    const seen = (zone, side, k) => (side > 0 ? zone.area[k] : zone.area[(24 - k) % 24]);

    /* The journey to a zone: from where it shows most, as close as the
       free part of the stage allows, by the shortest way from here. */
    function travel(resized = false) {
        const free = clear ?? insets;
        const wide = view.width - free.left - free.right;
        const tall = view.height - free.top - free.bottom;
        if (selected === ORGAN_PICK) {
            rig.travel({ yaw: 0, zoom: nearer * Math.min(3.2, 0.42 * tall / ((organ.max[1] - organ.min[1]) * view.scale)), target: organAt });

            return;
        }
        const zone = zones.get(selected);
        const half = { x: (zone.max[0] - zone.min[0]) / 2, y: (zone.max[1] - zone.min[1]) / 2, z: (zone.max[2] - zone.min[2]) / 2 };
        const mid = zone.min.map((v, i) => (v + zone.max[i]) / 2);
        const reach = Math.max(-zone.min[0], zone.max[0]);
        const views = (zone.lateral ? [1, -1] : [0]).flatMap((side) => Array.from({ length: 24 }, (_, k) => {
            const area = side === 0 ? seen(zone, 1, k) + seen(zone, -1, k) : seen(zone, side, k);
            const yaw = k * BIN * DEGREE;
            const way = Math.abs(Math.atan2(Math.sin(yaw - rig.yaw), Math.cos(yaw - rig.yaw)));

            return { side, yaw, area, way };
        }));
        const most = Math.max(...views.map((v) => v.area));
        const rank = (v) => v.area / most - 0.12 * v.way / Math.PI;
        const best = resized
            ? views.reduce((a, b) => (Math.abs(Math.sin((b.yaw - rig.goal.yaw) / 2)) < Math.abs(Math.sin((a.yaw - rig.goal.yaw) / 2)) ? b : a))
            : views.reduce((a, b) => (rank(b) > rank(a) ? b : a));
        const at = [best.side === 0 ? 0 : mid[0] * best.side, mid[1], mid[2]];
        const width = best.side === 0 ? reach : Math.hypot(half.x, half.z);
        rig.travel({
            yaw: best.yaw,
            zoom: nearer * Math.max(1.15, Math.min(3, 0.36 * wide / (width * view.scale), 0.4 * tall / (half.y * view.scale))),
            target: [
                at[0] * Math.cos(best.yaw) + at[2] * Math.sin(best.yaw),
                at[1],
                -at[0] * Math.sin(best.yaw) + at[2] * Math.cos(best.yaw),
            ],
        });
    }

    /* --------------------------------------------------------- state */

    let selected = null;
    let nearer = 1;
    let focus = 0;
    let group = null;
    let lit = null;
    let flow = 1;
    let follow = 0.05;
    let shown = false;
    let frame = null;
    let last = 0;
    let disposed = false;

    const beat = createHeartbeat({
        interval: Number(host.dataset.beatInterval) || 0,
        sway: Number(host.dataset.beatSway) || 0,
    }, () => request());
    const breathe = () => beat.run(shown && !document.hidden && !lessMotion.matches && (!selected || selected === ORGAN_PICK));

    function theme() {
        palette = readPalette(host, scale.steps);
        // As the stylesheet has it: a chat picks its theme without asking
        // the system for one.
        dark = getComputedStyle(host).colorScheme !== 'light';
        const key = dark ? 'dark' : 'light';
        shared.uDark.value = dark ? 1 : 0;
        shared.uStudio.value.set(...STUDIO[key]);
        exposed.forEach((part) => { part.metered = meter(part, key).map((light) => EXPOSURE[key] / light); });
        shared.uGhost.value.set(...GHOST[key]);
        shared.uNeutral.value.set(...palette.neutral);
        shared.uHatchColour.value.set(...palette.hatch);
        inert.uniforms.uColour.value.set(...palette.neutral.map((v) => v * (dark ? 0.86 : 0.9)));
        core.uniforms.uColour.value.set(...palette.neutral.map((v) => v * (dark ? 0.72 : 0.84)));
        organTone.uniforms.uColour.value.set(...HEART_TONE[key].colour);
        floorUniforms.uCard.value.set(...palette.card);
        floorUniforms.uInk.value.set(...palette.ink);
        floorUniforms.uTape.value.set(...palette.tape);
        edges.uniforms.uFlag.value.set(...palette.flag);
        edges.uniforms.uLight.value.set(...palette.ink);
        request();
    }

    /* The four most loaded zones shine on what surrounds them. */
    function lightLamps() {
        const strongest = [...zones.values()]
            .filter((zone) => zone.light > 0.12)
            .sort((a, b) => b.light - a.light).slice(0, LAMPS / 2);
        const [cos, sin] = [Math.cos(rig.yaw), Math.sin(rig.yaw)];
        for (let i = 0; i < LAMPS; i++) {
            const zone = strongest[i >> 1];
            const colour = shared.uLampColour.value[i];
            if (!zone || !dark) {
                colour.set(0, 0, 0);
                continue;
            }
            const side = i % 2 ? -1 : 1;
            const [x, y, z] = zone.min.map((v, axis) => (v + zone.max[axis]) / 2);
            const size = Math.max(0.8, 0.34 * (zone.max[1] - zone.min[1]));
            shared.uLampAt.value[i].set(side * x * cos + z * sin, y, -side * x * sin + z * cos, size);
            const strength = zone.light ** 1.6 * (1 - focus * (1 - zone.solid)) * 0.5;
            colour.set(...zone.colour).multiplyScalar(strength);
        }
    }

    function advance(now) {
        const dt = Math.min(0.05, Math.max(0.001, (now - last) / 1000));
        last = now;
        const still = lessMotion.matches;
        rig.still = still;
        rig.advance(dt);
        const to = (value, goal, tau) => (still ? goal : ease(value, goal, tau, dt));

        view.x = to(view.x, view.goalX, 0.14);
        view.y = to(view.y, view.goalY, 0.14);
        focus = to(focus, selected ? 1 : 0, 0.11);
        flow = still ? 1 : Math.min(1, flow + dt / 1.15);
        shared.uDetail.value = shared.uRelief.value ? to(shared.uDetail.value, 1, 0.12) : 0;
        let moving = !rig.resting || view.x !== view.goalX || view.y !== view.goalY
            || focus !== (selected ? 1 : 0) || flow < 1 || (shared.uRelief.value && shared.uDetail.value < 1);

        zones.forEach((zone, name) => {
            zone.ramp = to(zone.ramp, zone.goal, follow);
            zone.flare = still ? 0 : ease(zone.flare, 0, 0.34, dt);
            zone.solid = to(zone.solid, selected === name ? 1 : 0, 0.11);
            const back = group && !group.has(name) && !selected ? 1 : 0;
            zone.recede = to(zone.recede, back, 0.09);
            moving ||= zone.ramp !== zone.goal || zone.flare > 0 || zone.solid !== (selected === name ? 1 : 0) || zone.recede !== back;

            // The entrance pours the load in from the feet up.
            const rise = (zone.min[1] + zone.max[1]) / 2 / height;
            const poured = flow === 1 ? 1 : smooth(Math.max(0, Math.min(1, flow * 1.9 - rise * 0.9)));
            zone.light = zone.ramp * poured;
            zone.colour = palette.ramp(zone.light);
            const { uniforms } = zone.tone;
            uniforms.uColour.value.set(...zone.colour);
            uniforms.uGlow.value = smooth(Math.min(1, zone.light / 0.85));
            uniforms.uFlare.value = zone.flare;
            uniforms.uRecede.value = zone.recede;
            uniforms.uHatch.value = zone.hatched ? 1 : 0;
            zone.tone.stencilRef = zone.light > 0 ? 1 : 0;
            uniforms.uGhosted.value = focus * (1 - zone.solid);
            const layer = focus > 0 && zone.solid > 0 ? PICK : BODY;
            zone.pivot.children.forEach((mesh) => mesh.layers.set(layer));
        });
        exposed.forEach((part) => { part.tone.uniforms.uExposure.value = readMeter(part.metered, rig.yaw); });
        inert.uniforms.uGhosted.value = core.uniforms.uGhosted.value = focus;
        inert.uniforms.uRecede.value = core.uniforms.uRecede.value = group && !selected ? 0.6 : 0;
        glass.uniforms.uGlass.value = 1 - 0.4 * focus;
        glassOverLoad.uniforms.uGlass.value = 0.35 * (1 - 0.4 * focus);

        const tone = HEART_TONE[dark ? 'dark' : 'light'];
        // From behind there is a spine in front of it.
        const facing = smooth(Math.max(0, Math.min(1, (Math.cos(rig.yaw) + 0.1) / 0.5)));
        organTone.uniforms.uAlpha.value = selected === ORGAN_PICK
            ? tone.alpha + (tone.picked - tone.alpha) * focus
            : tone.alpha * facing * (1 - focus);
        heart.scale.setScalar(beat.scale(now));
        lightLamps();

        return moving || beat.beating;
    }

    function setCamera() {
        const [x, y, z] = rig.target;
        turntable.rotation.y = rig.yaw;
        camera.position.set(x, y + DISTANCE * Math.sin(rig.pitch), z + DISTANCE * Math.cos(rig.pitch));
        camera.lookAt(x, y, z);
        camera.zoom = rig.zoom;
        camera.setViewOffset(view.width, view.height, -view.x, -view.y, view.width, view.height);
        scene.updateMatrixWorld();
    }

    function draw(layer, override = null) {
        camera.layers.set(layer);
        scene.overrideMaterial = override;
        renderer.render(scene, camera);
        scene.overrideMaterial = null;
    }

    function drawMask() {
        renderer.setRenderTarget(mask);
        renderer.clear();
        draw(BODY, maskMaterial);
        renderer.clearDepth();
        draw(PICK, maskMaterial);
        renderer.setRenderTarget(null);
        maskStale = false;
    }

    /* Passes, most of them on an empty depth buffer. The body writes its
       depth first while it is a ghost, so it reads as one veil instead of
       as every layer behind the next. The heart and a picked muscle each
       draw into a cleared buffer: that is the only way something deep in
       the body can be shown at all, and it still occludes itself. */
    function render(now) {
        frame = null;
        if (disposed || !view.width) return;
        const moving = advance(now);
        setCamera();
        maskStale = true;

        const edged = [...zones.values()].some((zone) => zone.mask[1] || zone.mask[2]);
        if (edged) drawMask();

        renderer.clear();
        draw(FLOOR);
        if (focus > 0) draw(BODY, depthOnly);
        draw(BODY);
        if (edged) {
            edges.uniforms.uShown.value.set(1 - focus, 1);
            renderer.render(screen, flat);
        }
        if (organTone.uniforms.uAlpha.value > 0.01) {
            renderer.clearDepth();
            draw(ORGAN);
        }
        renderer.clearDepth();
        draw(GLASS);
        if (focus > 0) {
            renderer.clearDepth();
            draw(PICK);
        }

        onFrame({ yaw: rig.yaw, turning: rig.turning, zoom: rig.zoom, resting: !moving, place });
        if (moving) request();
    }

    /* On demand only. A loop that never stops is the largest battery cost a
       page like this can carry, and the figure is still most of the time. */
    function request() {
        if (disposed || frame !== null) return;
        if (performance.now() - last > 100) last = performance.now() - 16;
        frame = requestAnimationFrame(render);
    }

    /* -------------------------------------------------------- picking */

    const block = new Uint8Array(4 * 29 * 29);
    /* The zone under a point, or the nearest one a fingertip away. */
    function zoneAt(event, reach) {
        if (maskStale) drawMask();
        const box = host.getBoundingClientRect();
        const size = 2 * reach + 1;
        const x = Math.round((event.clientX - box.left) * density) - reach;
        const y = Math.round((box.height - (event.clientY - box.top)) * density) - reach;
        block.fill(0);
        renderer.readRenderTargetPixels(mask, x, y, size, size, block);
        let best = null;
        for (let i = 0; i < size * size; i++) {
            const index = block[i * 4];
            if (!index) continue;
            const off = Math.hypot((i % size) - reach, Math.floor(i / size) - reach);
            if (off <= reach && (best === null || off < best.off)) best = { index, off };
        }

        return best && names[best.index - 1];
    }
    /* The heart answers before the muscles in front of it: a tap has to go
       to what the reader sees, and it is drawn over them. */
    function heartAt(event) {
        if (!heart.visible || (selected && selected !== ORGAN_PICK)) return false;
        const box = host.getBoundingClientRect();
        const [x, y] = place(organAt);
        const reach = Math.max(12, 0.42 * (organ.max[1] - organ.min[1]) * view.scale * rig.zoom);

        return Math.cos(rig.yaw) > 0.25 && Math.hypot(event.clientX - box.left - x, event.clientY - box.top - y) < reach;
    }
    const pick = (event) => (heartAt(event) ? ORGAN_PICK : zoneAt(event, event.pointerType === 'mouse' ? 4 : 14));

    let tapped = null;
    let hovered = null;
    let pointerAt = null;
    const release = bindGestures(host, rig, {
        unitsPerPixel: () => 1 / (view.scale * rig.zoom),
        turnPerPixel: () => Math.PI / (0.62 * Math.min(view.width, 620)) / rig.zoom ** 0.6,
        centre: () => [view.width / 2 + view.x, view.height / 2 + view.y],
        onTap(event) {
            tapped = pick(event);
            nearer = 1;
            if (tapped) onPick(tapped);
        },
        // The second tap goes closer to what the first one picked, or keeps
        // it open where the first one closed it. Beside the body it leads
        // back out.
        onDoubleTap() {
            if (tapped) {
                nearer = 1.55;
                if (selected === tapped) travel(true);
                else onPick(tapped, true);
            } else {
                onPick(null);
                rig.home();
            }
            request();
        },
        onHover(event) {
            const waiting = pointerAt !== null;
            pointerAt = event;
            if (waiting && event) return;
            requestAnimationFrame(() => {
                const key = pointerAt && !disposed ? zoneAt(pointerAt, 2) : null;
                pointerAt = null;
                if (key !== hovered) onHover(hovered = key);
            });
        },
        onChange: () => request(),
        onTurn,
    });

    /* ------------------------------------------------------ lifecycle */

    const watcher = new IntersectionObserver(([entry]) => {
        shown = entry.isIntersecting;
        breathe();
    });
    const measure = new ResizeObserver(resize);
    const lifetime = new AbortController();
    document.addEventListener('visibilitychange', breathe, { signal: lifetime.signal });
    lessMotion.addEventListener('change', () => { breathe(); request(); }, { signal: lifetime.signal });
    scheme.addEventListener('change', theme, { signal: lifetime.signal });
    const themed = new MutationObserver(theme);
    renderer.domElement.addEventListener('webglcontextlost', (event) => {
        event.preventDefault();
        onLost();
    }, { signal: lifetime.signal });

    function remask() {
        zones.forEach((zone, name) => {
            zone.mask = model.get(name).mask = [
                zone.index / 255, zone.flagged ? 1 : 0, lit === name ? 1 : group?.has(name) || selected === name ? 0.55 : 0,
            ];
        });
        request();
    }

    remask();
    theme();
    host.append(renderer.domElement);
    watcher.observe(host);
    measure.observe(host);
    themed.observe(document.documentElement, { attributeFilter: ['data-theme'] });

    /* The fine form arrives last and fades in: the figure is complete
       without it, and it is half of what there is to load. */
    loadRelief().then((source) => {
        if (disposed) return;
        const size = source.image.height;
        const relief = new WebGLRenderTarget(size, size, {
            format: RGFormat, depthBuffer: false, generateMipmaps: true,
            minFilter: LinearMipmapLinearFilter, magFilter: LinearFilter, anisotropy: 4,
        });
        cover.material = new ShaderMaterial({
            vertexShader: screenVertex, fragmentShader: packFragment, uniforms: { uSource: { value: source } }, depthTest: false,
        });
        renderer.setRenderTarget(relief);
        renderer.render(screen, flat);
        renderer.setRenderTarget(null);
        cover.material.dispose();
        cover.material = edges;
        source.dispose();
        source.image.close();
        shared.uRelief.value = relief.texture;
        request();
    }).catch(() => { /* A smoother body is still the body. */ });

    return {
        /** The reading of every zone; `soft` lets a change of lens flow. */
        read(readings, { soft = false } = {}) {
            follow = soft ? 0.16 : 0.035;
            zones.forEach((zone, name) => {
                const reading = readings[name];
                zone.hatched = !reading;
                zone.goal = reading?.ramp ?? 0;
                zone.flagged = Boolean(reading) && reading.freshness < scale.bands.worked;
            });
            remask();
        },
        /** Zones a session has just struck, 0..1 each. */
        strike(struck) {
            Object.entries(struck).forEach(([name, force]) => {
                const zone = zones.get(name);
                if (zone) zone.flare = Math.max(zone.flare, force);
            });
            request();
        },
        mark(next) {
            lit = next.lit;
            group = next.group?.length ? new Set(next.group) : null;
            remask();
        },
        /** `free` is what a sheet over the page leaves of the stage. */
        select(key, free = null) {
            const closing = selected && !key;
            const changed = key !== selected;
            if (key !== tapped) nearer = 1;
            selected = key;
            clear = free;
            aim();
            if (key) {
                if (changed || free) travel(!changed);
            } else if (closing) {
                rig.home(Math.cos(rig.yaw) < 0 ? Math.PI : 0);
            }
            breathe();
            remask();
        },
        inset(next) {
            insets = next;
            if (view.width) fit();
            request();
        },
        turnTo(yaw) { rig.turnTo(yaw); request(); },
        turnBy(angle) { rig.turnBy(angle); request(); },
        zoomBy(factor) { rig.step(factor); request(); },
        home() { rig.home(); request(); },
        get goal() { return rig.goal },
        get zones() { return zones },
        enter() {
            flow = 0;
            rig.enter();
            request();
        },
        destroy() {
            disposed = true;
            cancelAnimationFrame(frame);
            beat.run(false);
            release();
            lifetime.abort();
            watcher.disconnect();
            measure.disconnect();
            themed.disconnect();
            model.forEach((part) => part.geometry.dispose());
            [mask, shadow].forEach((texture) => texture.dispose());
            renderer.dispose();
            renderer.domElement.remove();
        },
    };
}
