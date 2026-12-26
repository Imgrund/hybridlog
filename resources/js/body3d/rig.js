/* ------------------------------------------------------------------ */
/* Where the reader stands.                                            */
/*                                                                      */
/* Six numbers describe the view: the turn of the body, the height of    */
/* the eye, the zoom, and the point looked at. Each follows its goal as   */
/* a critically damped spring, so a drag has mass, a journey can be       */
/* interrupted at any moment without a jump, and everything ends at rest. */
/* ------------------------------------------------------------------ */

const TAU = 2 * Math.PI;
export const ZOOM = { min: 1, max: 3.6 };
export const PITCH = 0.14;
const PITCH_REACH = 0.3;

/* Springs by stiffness, in 1/s. A hand is followed closely, a journey to
   a muscle takes about 0.8 s, the entrance about 1.3. */
const HAND = 26;
const JOURNEY = 7.4;
const ENTRANCE = 4.6;

class Spring {
    constructor(value, tolerance) {
        this.value = this.goal = this.home = value;
        this.speed = 0;
        this.tolerance = tolerance;
    }

    step(stiffness, dt) {
        const gap = this.value - this.goal;
        const pull = (this.speed + stiffness * gap) * dt;
        const decay = Math.exp(-stiffness * dt);
        this.value = this.goal + (gap + pull) * decay;
        this.speed = (this.speed - stiffness * pull) * decay;
        if (Math.abs(this.value - this.goal) < this.tolerance && Math.abs(this.speed) < this.tolerance * 12) {
            this.settle();
        }
    }

    settle() {
        this.value = this.goal;
        this.speed = 0;
    }

    get resting() { return this.value === this.goal && this.speed === 0 }
}

/** The angle equal to `angle` that lies closest to `near`. */
const closest = (angle, near) => angle + TAU * Math.round((near - angle) / TAU);
const clamp = (v, lo, hi) => Math.max(lo, Math.min(hi, v));

export function createRig({ middle, height, halfWidth }) {
    const springs = {
        yaw: new Spring(0, 0.0004),
        pitch: new Spring(PITCH, 0.0004),
        // As a logarithm: equal steps of it are equal steps to the eye.
        zoom: new Spring(0, 0.0008),
        x: new Spring(0, 0.001),
        y: new Spring(middle, 0.001),
        z: new Spring(0, 0.001),
    };
    const all = Object.values(springs);
    let stiffness = HAND;
    let fling = 0;
    let still = false;

    /* The closer the view, the further it may leave the middle; at full
       size there is nothing to look for beside the figure. */
    function keepOnBody() {
        const room = 1 - 1 / Math.exp(springs.zoom.goal);
        springs.x.goal = clamp(springs.x.goal, -halfWidth * room, halfWidth * room);
        springs.y.goal = clamp(springs.y.goal, middle - middle * room, middle + (height - middle) * room);
        if (room === 0) springs.z.goal = 0;
    }

    return {
        get yaw() { return springs.yaw.value },
        get pitch() { return springs.pitch.value },
        get zoom() { return Math.exp(springs.zoom.value) },
        get target() { return [springs.x.value, springs.y.value, springs.z.value] },
        get goal() { return { yaw: springs.yaw.goal, zoom: Math.exp(springs.zoom.goal) } },
        get turning() { return Math.abs(springs.yaw.speed) },
        get resting() { return fling === 0 && all.every((spring) => spring.resting) },

        /* No motion asked for: every journey arrives at once. */
        set still(value) { still = value },

        advance(dt) {
            if (fling !== 0) {
                springs.yaw.goal += fling * dt;
                fling *= Math.exp(-dt / 0.42);
                if (Math.abs(fling) < 0.04) fling = 0;
            }
            all.forEach((spring) => (still ? spring.settle() : spring.step(stiffness, dt)));
        },

        /* ------------------------------------------------- by hand */
        grab() {
            stiffness = HAND;
            fling = 0;
            all.forEach((spring) => { spring.goal = spring.value; });
            springs.pitch.goal = PITCH;
        },
        drag(turn, tilt = 0) {
            springs.yaw.goal += turn;
            springs.pitch.goal = clamp(springs.pitch.goal + tilt, PITCH - PITCH_REACH, PITCH + PITCH_REACH);
        },
        release(speed) {
            // The hardest throw is just under half a turn.
            fling = still ? 0 : clamp(speed, -7, 7);
            // A body map has an up. It may be looked at from above for a
            // moment, it never stays tilted.
            springs.pitch.goal = PITCH;
        },
        zoomBy(factor, x = null, y = null) {
            const before = Math.exp(springs.zoom.goal);
            springs.zoom.goal = clamp(springs.zoom.goal + Math.log(factor), 0, Math.log(ZOOM.max));
            // What lies under the fingers stays under them.
            const share = 1 - before / Math.exp(springs.zoom.goal);
            if (x !== null) {
                springs.x.goal += x * share;
                springs.y.goal += y * share;
            }
            keepOnBody();
        },
        shift(x, y) {
            springs.x.goal += x;
            springs.y.goal += y;
            keepOnBody();
        },

        /* ------------------------------------------------- journeys */
        turnTo(yaw) {
            stiffness = JOURNEY;
            fling = 0;
            springs.yaw.goal = closest(yaw, springs.yaw.goal);
        },
        turnBy(turn) {
            stiffness = JOURNEY;
            fling = 0;
            springs.yaw.goal += turn;
        },
        step(factor) {
            stiffness = JOURNEY;
            this.zoomBy(factor);
        },
        travel({ yaw, zoom, target }) {
            stiffness = JOURNEY;
            fling = 0;
            springs.yaw.goal = closest(yaw, springs.yaw.value);
            springs.pitch.goal = PITCH;
            springs.zoom.goal = Math.log(clamp(zoom, ZOOM.min, ZOOM.max));
            [springs.x.goal, springs.y.goal, springs.z.goal] = target;
        },
        home(yaw = 0) {
            this.travel({ yaw, zoom: 1, target: [0, middle, 0] });
        },
        enter() {
            if (still) return;
            stiffness = ENTRANCE;
            springs.yaw.value = -Math.PI / 2;
        },
    };
}
