import { bodyMap, reducedMotion } from './body-map.js';
import { compose } from './compose.js';

/* The one breakpoint of the body map: below it the detail cannot sit
   beside the figure and becomes a sheet over the page. */
const NARROW = '(max-width: 1023px)';

/* Where the tab row ends once it sticks to the top of the window. */
export function tabsEnd() {
    const tabs = document.querySelector('.tabbar');

    return tabs && getComputedStyle(tabs).position === 'sticky' ? tabs.offsetHeight : 0;
}

/**
 * The body map on the dashboard: its state, and what only the page around
 * it has to deal with. The detail stands beside the figure or in a sheet
 * over it, and a pick may have to be scrolled to.
 */
export function bodyPage(state) {
    /* What was tapped for the pick that is under way. */
    let from = null;
    const map = bodyMap(state);

    return compose(map, {
        /* The pick is one for the figure: made on it, or stepped to from
           the detail. A phone brings the figure up for it. A pick from the
           lists leaves the page where it is, and the sheet shows in small
           where on the body it sits. */
        onStage: false,
        /* One flag drives both the layout and the scrolling, so the two can
           never disagree about which shape is on screen. */
        narrow: window.matchMedia(NARROW).matches,

        init() {
            window.matchMedia(NARROW).addEventListener('change', (e) => {
                this.narrow = e.matches;
                this.onceLaidOut(() => this.reserveSheetRoom());
            });
            // Every path into a selection ends here: the map, the ledger,
            // the findings list, Escape and the back button. The room under
            // the sheet comes first, or the end of the page is as far as
            // the page can move.
            this.$watch('sel', () => this.onceLaidOut(() => {
                this.reserveSheetRoom();
                if (this.sel && from) this.keepInView(from);
                from = null;
            }));
            map.init.call(this);
            this.highlight(new URLSearchParams(window.location.search).get('session'));
        },

        toggle(key, el = null) {
            from = el;
            this.onStage = el === null || el.closest('.stage') !== null;
            map.toggle.call(this, key);
        },
        step(way) {
            this.onStage = true;
            map.step.call(this, way);
        },

        smooth() { return reducedMotion() ? 'auto' : 'smooth' },
        // To a place, not by a distance: Safari adds a distance to the one
        // it is still scrolling.
        scrollPage(by) {
            if (Math.abs(by) < 1) return;
            window.scrollTo({ top: window.scrollY + by, behavior: this.smooth() });
        },
        keepInView(el) {
            // Wide: the detail always lands in the panel card, which sits
            // above the zone list, so a tap in that list can replace
            // content the reader cannot see. 'nearest' alone does not fix
            // it: the panel is tall enough that its tail stays on screen
            // while its head, where the detail begins, is already gone.
            // Aim at the head in that case and let 'nearest' handle the
            // panel-below-the-fold case, where it scrolls the least.
            if (!this.narrow) {
                const panel = this.$refs.panel;
                panel.scrollIntoView({
                    behavior: this.smooth(),
                    block: panel.getBoundingClientRect().top < tabsEnd() ? 'start' : 'nearest',
                });

                return;
            }
            // Narrow: the sheet is the thing that moved, not the page. The
            // page moves only as far as it takes to lift what was tapped
            // out from under the sheet, so the map stays where the reader
            // left it instead of being scrolled away from under them. The
            // sheet is taken by its height, not by where it is: it is
            // still sliding in.
            const sheet = window.innerHeight - this.$refs.detail.offsetHeight;
            const box = el.getBoundingClientRect();
            const gap = 12;
            const highest = tabsEnd() + gap;
            let by = Math.max(0, box.bottom - sheet + gap);
            // Anything taller than the room left over is shown from its
            // top: a zone whose head is off screen cannot be read at all.
            if (box.top - by < highest) by = box.top - highest;
            this.scrollPage(by);
        },
        // The sheet floats over the page, so the page has to end above it:
        // without the room, the last rows of the zone list can never be
        // scrolled out from under it.
        reserveSheetRoom() {
            this.$root.style.paddingBottom = this.narrow && this.sel
                ? this.$refs.detail.offsetHeight + 'px'
                : '';
        },
    });
}
