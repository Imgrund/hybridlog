import Alpine from 'alpinejs';
import { bodyInsights } from './body-insights.js';
import { bodyPage } from './body-page.js';
import { body3d } from './body-stage.js';
import { rangeSwitch } from './charts.js';

window.Alpine = Alpine;

Alpine.data('bodyInsights', bodyInsights);
Alpine.data('bodyMap', bodyPage);
Alpine.data('body3d', body3d);
Alpine.data('rangeSwitch', rangeSwitch);

/* ------------------------------------------------------------------ */
/* Area tabs: one panel per area under the fixed answer zone. A URL   */
/* hash wins over the remembered tab, the selection survives reloads, */
/* and arrows / Home / End drive the tablist per the ARIA pattern.    */
/* ------------------------------------------------------------------ */

const TAB_STORE_KEY = 'dashboard.activeTab';

Alpine.data('dashTabs', (tabs, legacy = {}) => ({
    tabs,
    active: tabs[0],

    init() {
        // A renamed tab keeps its old links: the legacy map turns the
        // retired id into the current one and the address bar is
        // rewritten, so the old anchor never opens the wrong panel and
        // never gets re-shared onward.
        let fromHash = window.location.hash.slice(1);
        if (legacy[fromHash] && this.tabs.includes(legacy[fromHash])) {
            fromHash = legacy[fromHash];
            history.replaceState(null, '', '#' + fromHash);
        }
        const remembered = legacy[localStorage.getItem(TAB_STORE_KEY)] ?? localStorage.getItem(TAB_STORE_KEY);
        // A hash may name an element inside a panel (the redirect anchor
        // after a log). The panel is x-cloak-hidden while the browser
        // attempts its native jump, so the element's panel wins the tab
        // choice and the jump is repeated once the panel is visible.
        const anchor = fromHash && !this.tabs.includes(fromHash) ? document.getElementById(fromHash) : null;
        const anchorTab = anchor?.closest('[role="tabpanel"]')?.id.replace(/^panel-/, '');
        if (this.tabs.includes(fromHash)) {
            this.active = fromHash;
        } else if (anchorTab && this.tabs.includes(anchorTab)) {
            this.active = anchorTab;
        } else if (this.tabs.includes(remembered)) {
            this.active = remembered;
        }
        this.$nextTick(() => {
            this.revealActiveTab(false);
            if (anchorTab && this.active === anchorTab) anchor.scrollIntoView({ block: 'start' });
        });
    },

    select(tab) {
        if (!this.tabs.includes(tab) || tab === this.active) return;
        this.active = tab;
        localStorage.setItem(TAB_STORE_KEY, tab);
        // replaceState keeps every tab linkable without stacking one
        // history entry per click onto the back button.
        history.replaceState(null, '', '#' + tab);
        this.$nextTick(() => this.revealActiveTab(true));
    },

    move(step) {
        this.moveTo((this.tabs.indexOf(this.active) + step + this.tabs.length) % this.tabs.length);
    },

    moveTo(index) {
        const tab = this.tabs[index];
        this.select(tab);
        document.getElementById('tab-' + tab)?.focus();
    },

    syncHash() {
        const raw = window.location.hash.slice(1);
        const tab = legacy[raw] ?? raw;
        if (this.tabs.includes(tab)) this.select(tab);
    },

    /* Scrolls the strip, never the page: the active chip centers
       inside the tablist without fighting scroll restoration. */
    revealActiveTab(smooth) {
        const list = this.$refs.tablist;
        const chip = document.getElementById('tab-' + this.active);
        if (!list || !chip || list.scrollWidth <= list.clientWidth) return;
        const left = chip.offsetLeft - (list.clientWidth - chip.offsetWidth) / 2;
        const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        list.scrollTo({ left: Math.max(0, left), behavior: smooth && !reduce ? 'smooth' : 'auto' });
    },
}));

/* ------------------------------------------------------------------ */
/* Fetch watch: after "Fetch from Garmin" the flash polls the status  */
/* endpoint and reloads once the run is over and last_fetch moved     */
/* past the value the page was rendered with: the mirror's actual    */
/* done-signal rather than a blind timer, and exactly one reload,     */
/* because the stamp itself already moves per endpoint mid-run.       */
/*                                                                    */
/* A fetch that dies never writes that stamp, so the endpoint reports */
/* the failure alongside it and the watch ends on the reason. Without */
/* that it waited its minutes out and then blamed the speed for what  */
/* was a missing Garmin connection.                                   */
/*                                                                    */
/* The poll also carries how far the run has come (day N of M), which */
/* the line prints while the run is a first-connect backfill: that    */
/* one spends many minutes on a quarter of a year, and the moving     */
/* number is what stands between it and "is anything happening".      */
/*                                                                    */
/* The watch used to give up after four minutes flat, which a healthy */
/* backfill outlives several times over: the poll stopped, and the    */
/* page broke its own promise to reload. So the clock watches         */
/* movement instead of duration: while stamps or day counts keep      */
/* arriving the wait is alive at any length, and four quiet minutes   */
/* say "stalled" without ending the poll, because ending is the       */
/* server's call (the failure verdict, or the running mark's TTL      */
/* expiring, both of which arrive as running: false or failed_at).    */
/* Lives only while the page says a fetch is under way, so no other   */
/* page state ever polls.                                             */
/* ------------------------------------------------------------------ */

Alpine.data('fetchWatch', (url, initial, progress = null, messages = {}) => ({
    stalled: false,
    problem: null,
    finished: false,
    action: null,
    connectUrl: null,
    timer: null,
    progress,
    lastFetch: initial,
    lastMovement: Date.now(),

    start() {
        this.timer = setInterval(() => this.check(), 10000);
    },

    stop() {
        clearInterval(this.timer);
    },

    /* The one line under the header. The backfill variants outrank the
       flash text whichever door started the run: what the reader is
       waiting on is the quarter of a year walking in, and that is the
       thing worth reporting on. */
    message() {
        if (this.stalled) return messages.stalled;
        const p = this.progress;
        if (p && p.backfill) {
            if (p.done >= p.total) return messages.backfillRest;
            if (p.done > 0)
                return messages.backfillDay.replace(':done', p.done).replace(':total', p.total);
            return messages.backfillStart.replace(':total', p.total);
        }
        return messages.plain;
    },

    async check() {
        try {
            const res = await fetch(url, { headers: { Accept: 'application/json' } });
            if (!res.ok) return;
            const data = await res.json();
            if (data.failed_at) {
                // Only shown when the trigger cleared the previous verdict
                // at start, so anything present here belongs to this run.
                // Asked before the stamp: a run can log a few endpoints
                // and then die, and a reload would swallow the reason.
                this.stop();
                this.problem = data.problem;
                // Offered only where signing in is the actual fix; a
                // timeout does not get a button that cannot help. The
                // label travels with it because it differs between a
                // first sign-in and a session that has stopped working.
                this.connectUrl = data.connect_url ?? null;
                this.action = this.connectUrl ? data.action : null;
                return;
            }
            // Movement is what the stall clock runs on: a moved fetch
            // stamp (any endpoint landing anything) or a further day.
            const moved = (data.last_fetch ?? null) !== this.lastFetch
                || (data.progress?.done ?? null) !== (this.progress?.done ?? null);
            this.lastFetch = data.last_fetch ?? null;
            if (data.progress) this.progress = data.progress;
            if (moved) this.lastMovement = Date.now();
            // The stamp moves with every endpoint the run gets through,
            // so a moved stamp alone only proves the run is under way.
            // Reloading on it tore the page down every poll tick for the
            // length of the run, the flicker. The one reload waits for
            // the run to be over; over with the stamp unmoved means
            // Garmin had nothing newer to give. Compared against the
            // value the page was rendered with, not the one the polls
            // walked forward, or a run that landed anything would never
            // count as news.
            if (data.running === false) {
                this.stop();
                if (data.last_fetch && data.last_fetch !== initial) return location.reload();
                this.finished = true;
                return;
            }
            this.stalled = Date.now() - this.lastMovement > 240000;
        } catch {
            // Transient network error: keep polling. The wait cannot run
            // away on a dead server either, because a page that cannot
            // reach it is not being told a fetch is running.
        }
    },
}));

/* ------------------------------------------------------------------ */
/* Login watch: a Garmin sign-in runs on a worker, so the page has no  */
/* other way to learn that Garmin has asked for an MFA code. Polls     */
/* while the attempt is unfinished and reloads on every change of      */
/* stage, which is what swaps the password form for the code form and  */
/* finally for the verdict.                                           */
/*                                                                    */
/* It also counts the wait down. That minute is spent inside a library */
/* working through five sign-in routes, so there is nothing to report  */
/* from it and no progress to show: the countdown is an estimate the   */
/* page is honest about, not a measurement. waitSeconds of 0 turns it  */
/* off, which is what the stage after the code does, being short.      */
/* ------------------------------------------------------------------ */

Alpine.data('loginWatch', (url, stage, waitSeconds = 0, elapsed = 0, every = 2000) => ({
    timer: null,
    countdown: null,
    remaining: 0,

    start() {
        this.timer = setInterval(() => this.check(), every);

        // Resumed from the attempt's own age, so a reload mid-wait does
        // not hand out another full minute.
        this.remaining = waitSeconds > 0 ? Math.max(0, waitSeconds - elapsed) : 0;

        if (this.remaining > 0) {
            this.countdown = setInterval(() => this.count(), 1000);
        }
    },

    count() {
        this.remaining -= 1;

        // Stops at zero rather than going negative: past here the page
        // says it is running long, which needs no further counting.
        if (this.remaining <= 0) {
            this.remaining = 0;
            clearInterval(this.countdown);
        }
    },

    get barWidth() {
        return waitSeconds > 0 ? (this.remaining / waitSeconds) * 100 : 0;
    },

    async check() {
        try {
            const res = await fetch(url, { headers: { Accept: 'application/json' } });
            if (!res.ok) return;
            const data = await res.json();
            if (data.status !== stage) {
                clearInterval(this.timer);
                clearInterval(this.countdown);
                location.reload();
            }
        } catch {
            // transient network error: the next tick tries again
        }
    },
}));

/* ------------------------------------------------------------------ */
/* Count-up for a headline figure. The element renders its final value  */
/* server-side and this only replaces it while it climbs, so a refused  */
/* or failed script leaves the correct number on screen rather than a   */
/* zero. Eased on the same curve as the ring arc beside it, and skipped */
/* outright under prefers-reduced-motion: a number ticking is exactly   */
/* the kind of motion that setting is asking us to stop.                */
/* ------------------------------------------------------------------ */
Alpine.data('countUp', (target, duration = 1000, delay = 0) => ({
    shown: target,

    init() {
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

        this.shown = 0;
        const ease = (t) => 1 - Math.pow(1 - t, 3);
        const step = (start) => (now) => {
            const t = Math.min(1, (now - start) / duration);
            this.shown = Math.round(target * ease(t));
            if (t < 1) requestAnimationFrame(step(start));
        };

        setTimeout(() => requestAnimationFrame((now) => step(now)(now)), delay);
    },
}));

/* ------------------------------------------------------------------ */
/* Notifications: the switch on /connect/notifications, and the only  */
/* place in the app that talks to the browser's push API.             */
/*                                                                    */
/* Subscribing is the browser's business and it hands out an endpoint */
/* at its vendor's push service; all this does is keep that endpoint  */
/* and the server's list of devices in step. It re-subscribes on      */
/* every visit while switched on, because a browser drops a           */
/* subscription on its own (at a reinstall, or when the permission    */
/* is revoked in its own settings) and the server would otherwise     */
/* keep pushing at an address nobody lives at.                        */
/*                                                                    */
/* The state lives in the browser (permission plus subscription), not */
/* in a preference here: those two are what actually decide whether a */
/* notification arrives, and a remembered "on" that disagrees with    */
/* them is a switch that lies.                                        */
/* ------------------------------------------------------------------ */

Alpine.data('pushSwitch', (config) => ({
    /* unsupported | denied | off | on | working */
    state: 'working',
    error: null,

    async init() {
        if (!('serviceWorker' in navigator) || !('PushManager' in window)) {
            /* iOS before 16.4, and every browser in a private window.
               Also what a home-screen-less iOS install looks like, which
               is why the page explains that case in words. */
            this.state = 'unsupported';

            return;
        }

        if (Notification.permission === 'denied') {
            this.state = 'denied';

            return;
        }

        const subscription = await (await this.worker()).pushManager.getSubscription();

        if (!subscription) {
            this.state = 'off';

            return;
        }

        /* Known to this browser: tell the server again, in case this is
           the visit after a reinstall handed out a new endpoint. */
        await this.tell(config.subscribeUrl, subscription.endpoint);
        this.state = 'on';
    },

    async enable() {
        this.state = 'working';
        this.error = null;

        try {
            if (await Notification.requestPermission() !== 'granted') {
                this.state = Notification.permission === 'denied' ? 'denied' : 'off';

                return;
            }

            const subscription = await (await this.worker()).pushManager.subscribe({
                /* Required to be true, and true anyway: every push this
                   app sends is a question for the person holding it. */
                userVisibleOnly: true,
                applicationServerKey: config.key,
            });

            await this.tell(config.subscribeUrl, subscription.endpoint);
            this.state = 'on';
        } catch (e) {
            this.state = 'off';
            this.error = e.message;
        }
    },

    async disable() {
        this.state = 'working';

        try {
            const subscription = await (await this.worker()).pushManager.getSubscription();

            if (subscription) {
                /* Server first: a browser that unsubscribed while the row
                   stayed is a device the server pushes at forever, and
                   the reverse is only a push that gets a 410 and cleans
                   itself up. */
                await this.tell(config.unsubscribeUrl, subscription.endpoint);
                await subscription.unsubscribe();
            }

            this.state = 'off';
        } catch (e) {
            this.error = e.message;
            this.state = 'on';
        }
    },

    /* The registration, registering it if this is the first visit. */
    async worker() {
        return navigator.serviceWorker.register('/sw.js', { scope: '/' })
            .then((registration) => navigator.serviceWorker.ready.then(() => registration));
    },

    async tell(url, endpoint) {
        const res = await fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': config.token,
            },
            /* Enough to tell two devices apart in the list, and nothing
               more: "iPhone", "MacIntel". Not the user agent string. */
            body: JSON.stringify({
                endpoint,
                device: navigator.userAgentData?.platform || navigator.platform || null,
            }),
        });

        if (!res.ok) throw new Error('HTTP ' + res.status);
    },
}));

Alpine.start();
