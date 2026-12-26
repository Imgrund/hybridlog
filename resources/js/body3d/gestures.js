/* ------------------------------------------------------------------ */
/* Fingers, mouse and trackpad.                                        */
/*                                                                      */
/* One finger sideways turns, and the page keeps every vertical swipe    */
/* (`touch-action: pan-y` on the host). Two fingers zoom and shift. A     */
/* drag never counts as a tap.                                           */
/* ------------------------------------------------------------------ */

const TAP_REACH = 7;
const TAP_MS = 420;
const DOUBLE_MS = 320;
const DOUBLE_REACH = 30;

export function bindGestures(host, rig, { unitsPerPixel, turnPerPixel, centre, onTap, onDoubleTap, onHover, onChange, onTurn }) {
    const pointers = new Map();
    const listeners = new AbortController();
    const on = (type, handler, options = {}) => host.addEventListener(type, handler, { signal: listeners.signal, ...options });
    let moved = 0;
    let started = 0;
    let speed = 0;
    let stamp = 0;
    let spread = 0;
    let lastTap = null;
    let swallow = -Infinity;

    const second = (event) => lastTap && event.timeStamp - lastTap.at < DOUBLE_MS
        && Math.hypot(event.clientX - lastTap.x, event.clientY - lastTap.y) < DOUBLE_REACH;
    const pair = () => {
        const [a, b] = [...pointers.values()];

        return { x: (a.x + b.x) / 2, y: (a.y + b.y) / 2, spread: Math.hypot(a.x - b.x, a.y - b.y) };
    };
    /* From the middle of the view, in the units of the body, y up. */
    const under = (x, y) => {
        const box = host.getBoundingClientRect();
        const [cx, cy] = centre();
        const scale = unitsPerPixel();

        return [(x - box.left - cx) * scale, -(y - box.top - cy) * scale];
    };

    on('pointerdown', (event) => {
        if (event.pointerType === 'mouse' && event.button > 1) return;
        host.setPointerCapture?.(event.pointerId);
        pointers.set(event.pointerId, { x: event.clientX, y: event.clientY });
        if (pointers.size === 1) {
            moved = 0;
            started = event.timeStamp;
        } else {
            moved = Infinity;
            spread = pair().spread;
        }
        speed = 0;
        stamp = event.timeStamp;
        rig.grab();
        onChange();
    });

    on('pointermove', (event) => {
        const last = pointers.get(event.pointerId);
        if (!last) {
            if (event.pointerType === 'mouse') onHover(event);

            return;
        }
        const before = pointers.size === 2 ? pair() : null;
        const dx = event.clientX - last.x;
        const dy = event.clientY - last.y;
        last.x = event.clientX;
        last.y = event.clientY;
        moved += Math.hypot(dx, dy);

        if (before) {
            const now = pair();
            const scale = unitsPerPixel();
            rig.shift(-(now.x - before.x) * scale, (now.y - before.y) * scale);
            rig.zoomBy(now.spread / Math.max(1, spread), ...under(now.x, now.y));
            spread = now.spread;
        } else if (pointers.size === 1) {
            if (moved < TAP_REACH) return;
            const mouse = event.pointerType === 'mouse';
            if (mouse && (event.shiftKey || event.buttons & 4)) {
                const scale = unitsPerPixel();
                rig.shift(-dx * scale, dy * scale);
            } else {
                const turn = dx * turnPerPixel();
                rig.drag(turn, mouse ? dy * 0.0035 : 0);
                const dt = Math.max(1, event.timeStamp - stamp) / 1000;
                speed += (turn / dt - speed) * Math.min(1, dt / 0.04);
                onTurn();
            }
            stamp = event.timeStamp;
        }
        onChange();
    });

    const up = (event) => {
        if (!pointers.delete(event.pointerId)) return;
        if (pointers.size > 0) return;
        const quick = event.timeStamp - started < TAP_MS;
        if (event.type === 'pointerup' && moved < TAP_REACH && quick) {
            const double = second(event);
            lastTap = double ? null : { at: event.timeStamp, x: event.clientX, y: event.clientY };
            (double ? onDoubleTap : onTap)(event);
        }
        // A finger that rested before it left has stopped the body.
        rig.release(event.type === 'pointerup' && event.timeStamp - stamp < 90 ? speed : 0);
        onChange();
    };
    on('pointerup', up);
    on('pointercancel', up);
    on('pointerleave', () => onHover(null));

    // The first tap may have brought a sheet up under the finger, or moved
    // the page. A second one in the same place still means the body, and
    // must not press what has come between.
    const anywhere = { signal: listeners.signal, capture: true };
    window.addEventListener('pointerup', (event) => {
        if (host.contains(event.target) || !second(event)) return;
        lastTap = null;
        swallow = event.timeStamp;
        onDoubleTap(event);
    }, anywhere);
    window.addEventListener('click', (event) => {
        if (event.timeStamp - swallow > TAP_MS) return;
        swallow = -Infinity;
        event.preventDefault();
        event.stopPropagation();
    }, anywhere);

    // Two fingers belong to the figure even where they move upwards; one
    // finger keeps belonging to the page.
    on('touchmove', (event) => {
        if (event.touches.length > 1 && event.cancelable) event.preventDefault();
    }, { passive: false });

    // A pinch on a trackpad arrives as a wheel with ctrl held, in small
    // steps; a notch of a real wheel is one large one. A plain wheel is the
    // page's.
    on('wheel', (event) => {
        if (!event.ctrlKey && !event.metaKey) return;
        event.preventDefault();
        const step = Math.max(-24, Math.min(24, event.deltaY * (event.deltaMode ? 16 : 1)));
        rig.zoomBy(Math.exp(-step * 0.01), ...under(event.clientX, event.clientY));
        onChange();
    }, { passive: false });

    // Desktop Safari reports the same pinch as a gesture of its own.
    if (!navigator.maxTouchPoints) {
        let scale = 1;
        on('gesturestart', (event) => { event.preventDefault(); scale = 1; });
        on('gesturechange', (event) => {
            event.preventDefault();
            rig.zoomBy(event.scale / scale, ...under(event.clientX, event.clientY));
            scale = event.scale;
            onChange();
        });
    }

    return () => listeners.abort();
}
