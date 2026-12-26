/* The stroke, in milliseconds and as a fraction of the heart's own size.
   The reach is measured: on a phone the heart is some twenty pixels tall,
   and below a seventh of that a beat reads as a shimmer. It happens to be
   honest as well: a real ventricle shortens along its long axis by roughly
   that much. Systole keeps a fixed length because it has one; a slow heart
   is a longer gap between beats, never a longer squeeze.

   BREATH_MS is where the reading lives. The interval between strokes
   swings over this cycle, and how far it swings is the HRV. See
   App\View\Heartbeat, which computes both numbers and is where the
   exaggeration is argued. */
const BEAT_MS = 260;
const BEAT_PEAK = 0.22;
const BEAT_REACH = 0.16;
const BREATH_MS = 5000;

/**
 * The pulse of the figure. `interval` and `sway` were measured; without an
 * interval nothing beats, because a rhythm invented here would animate a
 * measurement nobody took.
 *
 * Timers rather than a fixed animation: a beat that decides its own next
 * interval cannot be written as a curve, and that swing is the reading.
 */
export function createHeartbeat({ interval, sway }, onBeat) {
    let stroke = null;
    let phase = 0;
    let timer = null;

    function pump() {
        stroke = performance.now();
        onBeat();
        const gap = interval * (1 + sway * Math.sin((2 * Math.PI * phase) / BREATH_MS));
        phase = (phase + gap) % BREATH_MS;
        timer = setTimeout(pump, gap);
    }

    return {
        /** Runs or rests; asking twice for the same thing changes nothing. */
        run(on) {
            if (on && interval) {
                if (timer === null) pump();

                return;
            }
            clearTimeout(timer);
            timer = null;
            stroke = null;
        },
        get beating() { return stroke !== null },
        /* How far into the stroke the heart is, as a scale. Eased up and
           down: a linear ramp reads as a twitch, not as a squeeze. */
        scale(now) {
            if (stroke === null) return 1;
            const t = (now - stroke) / BEAT_MS;
            if (t >= 1) {
                stroke = null;

                return 1;
            }
            const ramp = t < BEAT_PEAK ? Math.max(0, t) / BEAT_PEAK : (1 - t) / (1 - BEAT_PEAK);

            return 1 + BEAT_REACH * (ramp * ramp * (3 - 2 * ramp));
        },
    };
}
