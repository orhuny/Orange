/**
 * The host in motion, on the slot page (slot-game.js): a pose with a clip
 * (theme.host[pose].clip, made by scripts/art/stones-of-the-titan-drawn.py or
 * scripts/art/host-drawn.py) plays it on a loop while the host holds the pose, from its start
 * each time the pose is taken. A clip begins and ends on the pose's still and is laid over the
 * still's box (its own box, x y w h, in fractions of the still's), so the swap doesn't show; the
 * still hides once the clip plays. The still's look on the page (its CSS filter: the theme's
 * style) is drawn into the clip itself: a filter on the video would be redrawn with each of its
 * frames, more than a kiosk's graphics can keep up with.
 *
 * The stills stay with reduced motion and in a browser that doesn't show the clips'
 * transparency (tried on the first one that plays). A device that drops too many of their frames
 * (a slow kiosk, a graphics card busy with something else) is measured while they play with the
 * game at rest and in sight (a spin's effects, free spins' above all, and a hidden or sleeping
 * screen would count against any device), and relieved step by step (relieve()): first the
 * scene's own motion rests (lighten(): body.lighter, every endless animation in the scene holds
 * where it is, and the kits hold their canvases and send nothing new across the scene), for this
 * visit and the next day's (LIGHTER_MS), and the clips play on. Anything moving in the scene has
 * the whole screen drawn again, so only a scene at rest lets a weak graphics card keep up with
 * the clips (the clip alone is cheap: only its own box is drawn). Dropping them
 * still, the host shows the stills for a while, and the clips come back by themselves (after
 * 20 s, then twice as long each time) or with the player's next touch, key or spin's end after
 * that; only a device that keeps dropping them, five times with no two smooth minutes between,
 * keeps the stills for good. Only the clip on show plays: one out of sight is paused. A clip on
 * show that should play and doesn't (the browser paused it, or its decoder failed) is played again.
 *
 * Gestures (clip.moves, by name): clips of the same pose that also begin and end on its still,
 * every motion in them in step with its own clip, so one can follow the other on any frame. The
 * pose's own clip then plays without `loop`: each time it ends it plays again or, now and then
 * (GESTURE), a gesture not done lately, which loads while the loop before it plays and is skipped
 * if it hasn't arrived. Only the clip on show (.now) is seen.
 *
 * The way into a pose and out of it (clip.moves.enter and .leave, played once): as the host takes
 * a pose that has one, its way in plays first, from the figure's first frame on screen (it ends
 * on the frame before the pose's own clip's first, so the clip follows on); and as the host goes
 * back to idle from it, its way out plays first, the figure kept on screen (.leaving) and idle's
 * held back (.held) until it ends, then the page's crossfade. Each is skipped when it hasn't
 * loaded. The page shows a pose by giving its figure the class `on` (slot-game.js hostShow);
 * this follows that class.
 *
 * @param {object} o
 * @param {object} o.theme          the page's theme (theme.host)
 * @param {boolean} o.reducedMotion
 * @param {(lo: number, hi: number) => number} o.rand
 * @param {() => boolean} o.calm    the game at rest and in sight: no spin, no dialog, the page shown
 * @returns {{ start: () => void, spinStart: () => void, rest: () => void }}
 */
export function createHostClips({ theme, reducedMotion, rand, calm }) {
    let clips = !reducedMotion && typeof HTMLVideoElement === 'function';
    let seeThrough = null; // whether this browser shows a clip's transparency: null until tried
    let fetched = false;
    let dropping = 0;
    let steady = false; // since the last count: no spin, no dialog, the page in sight (calm()) all along: only such a count is judged
    let restedUntil = 0; // the clips rest (the stills show) until then, for dropping frames (0: they play)
    let retryTimer = 0;
    let strikes = 0; // rests for dropping frames, with no two smooth minutes between
    let lighter = false; // the scene's own motion rests for the clips' sake (relieve())
    let smoothSince = 0;
    const counted = new WeakMap();
    const stuckAt = new WeakMap(); // a clip on show -> its time at the last look, while it doesn't move
    const GESTURE = 0.4; // the chance that a loop of the pose's own clip is followed by a gesture
    const LIGHTER_KEY = 'orange.lighter'; // until when (ms) this device's visits start with the scene at rest
    const LIGHTER_MS = 24 * 3600_000;
    let clipFigs = [];
    const ways = new WeakMap(); // figure -> { enter, leave }: the way into its pose and out of it
    const wasOn = new WeakMap(); // figure -> whether it was on when last looked at

    /** Lays each pose's clips into its figures (the landscape figure's and the portrait peek's). */
    function start() {
        if (!clips) return;
        clipFigs = [...document.querySelectorAll('.host-fig')].filter((fig) => theme.host?.[fig.dataset.pose]?.clip?.src);
        for (const fig of clipFigs) {
            const c = theme.host[fig.dataset.pose].clip;
            const moves = Object.entries(c.moves ?? {}).filter(([move]) => move !== 'enter' && move !== 'leave'); // the gestures
            const body = fig.querySelector('.host-body');
            const video = (v, move) => {
                const el = document.createElement('video');
                el.className = move ? 'clip' : 'clip now';
                if (move) el.dataset.move = move;
                el.muted = el.defaultMuted = true;
                el.playsInline = true;
                el.loop = !move && !moves.length && v.loop !== false;
                el.preload = 'none';
                el.disablePictureInPicture = el.disableRemotePlayback = true;
                el.setAttribute('aria-hidden', 'true');
                // From the still's own corner, moved by `translate`: the browser rounds a video's box and
                // an image's box to whole pixels each its own way, so a clip placed by left and top
                // could sit a pixel off the still; a translation isn't rounded.
                el.style.cssText = `left: 0; top: 0; width: ${v.w * 100}%; height: ${v.h * 100}%; translate: ${v.x / v.w * 100}% ${v.y / v.h * 100}%`;
                el.src = v.src;
                el.addEventListener('playing', () => live(el));
                body.append(el);
                return el;
            };
            const videos = [video(c, ''), ...moves.map(([move, v]) => video(v, move))];
            if (videos.length > 1) gestures(fig, videos);
            const enter = c.moves?.enter ? video(c.moves.enter, 'enter') : null;
            const leave = c.moves?.leave ? video(c.moves.leave, 'leave') : null;
            if (enter || leave) ways.set(fig, { enter, leave });
            enter?.addEventListener('ended', () => {
                if (videos[0].readyState < 2) fig.classList.remove('live'); // the still (its first frame) until the clip can play
                turn(fig, videos[0]);
            });
            leave?.addEventListener('ended', () => left(fig));
        }
        if (!clipFigs.length) return;
        if (Number(stored(LIGHTER_KEY)) > Date.now()) lighten(); // this device dropped frames lately: no stutter before the guard finds it again
        const watch = new MutationObserver(syncClips);
        for (const fig of clipFigs) watch.observe(fig, { attributes: true, attributeFilter: ['class'] });
        addEventListener('resize', syncClips); // turned: the other layout's figures are on screen
        for (const type of ['pointerdown', 'keydown']) addEventListener(type, retryClips, { passive: true }); // the player is here
        document.addEventListener('visibilitychange', () => {
            steady = false; // what was dropped while out of sight isn't the device's doing
            if (!document.hidden) syncClips();
        });
        syncClips();
    }

    /** Plays the clip on show of the pose shown on this screen; the others stop once faded out, back at their start. */
    function syncClips() {
        for (const fig of clipFigs) {
            const on = fig.classList.contains('on');
            const turnedOn = on && !wasOn.get(fig);
            const turnedOff = !on && wasOn.get(fig); // just now: a figure already fading out takes no way out
            wasOn.set(fig, on);
            if (fig.classList.contains('leaving')) {
                if (!on) continue; // on the way out: left() lets the figure go
                stay(fig);
            }
            if (fig.classList.contains('held')) { // unseen until a way out ends (leave()): it plays once it shows
                for (const v of fig.querySelectorAll('video.clip')) v.pause();
                continue;
            }
            const video = fig.querySelector('video.clip.now');
            if (!video) continue;
            if (clips && !reducedMotion && on && fig.getClientRects().length) {
                clearTimeout(fig.stopping);
                fig.stopping = 0;
                if (video.paused && !(turnedOn && enter(fig))) video.play().catch(() => {});
            } else if (!video.paused || fig.classList.contains('live')) {
                if (clips && turnedOff && leave(fig)) continue;
                for (const v of fig.querySelectorAll('video.clip:not(.now)')) v.pause(); // out of sight already
                fig.stopping ||= setTimeout(() => { // once, from when it began to fade
                    fig.stopping = 0;
                    fig.classList.remove('live');
                    for (const v of fig.querySelectorAll('video.clip')) { // the pose's own clip on show again, from its start
                        v.pause();
                        v.classList.toggle('now', !v.dataset.move);
                        if (v.readyState) v.currentTime = 0;
                    }
                }, fadeOutMs(fig) + 40); // once the figure has faded out
            }
        }
    }

    /** How long a figure takes to fade out once it leaves its pose (the page's crossfade: the theme's style), in ms. */
    function fadeOutMs(fig) {
        const s = getComputedStyle(fig);
        const ms = (list) => list.split(',').map((v) => parseFloat(v) * (v.trim().endsWith('ms') ? 1 : 1000) || 0);
        const props = s.transitionProperty.split(',').map((v) => v.trim());
        const i = props.findIndex((v) => v === 'opacity' || v === 'all');
        if (i < 0) return 0;
        const durations = ms(s.transitionDuration);
        const delays = ms(s.transitionDelay);
        return durations[i % durations.length] + delays[i % delays.length];
    }

    /** The host takes a pose with a way in that has loaded: it shows at once, from its first frame, and plays (true). */
    function enter(fig) {
        const way = ways.get(fig)?.enter;
        if (!way || way.readyState < 2 || seeThrough !== true) return false;
        fig.querySelector('video.clip.now')?.classList.remove('now');
        way.classList.add('now');
        fig.classList.add('live');
        fig.querySelector('video.clip').preload = 'auto'; // the pose's own clip, which follows
        way.play().catch(() => turn(fig, fig.querySelector('video.clip')));
        return true;
    }

    /** The host leaves a pose with a way out that has loaded, back to idle: it plays first, faded in over
        the clip (which may be anywhere in its loop), the figure kept on screen and idle's held back (true). */
    function leave(fig) {
        const way = ways.get(fig)?.leave;
        const was = fig.querySelector('video.clip.now');
        const to = [...fig.parentElement.children].find((f) => f.classList?.contains('host-fig') && f.classList.contains('on'));
        if (!way || way === was || way.readyState < 2 || !fig.classList.contains('live') || to?.dataset.pose !== 'idle') return false;
        fig.classList.add('leaving');
        to.classList.add('held');
        way.currentTime = 0;
        way.classList.add('now');
        if (was) {
            was.classList.remove('now');
            // A way out begins on five frames of the pose held (about 1/5 s): over the first three,
            // frame by frame, it fades in over the clip, which is gone well before a limb moves (it
            // would show where the limb was).
            if (way.requestVideoFrameCallback) {
                was.style.opacity = '1';
                way.style.opacity = '0';
                const step = (_, frame) => {
                    const k = Math.min(1, (Math.round(frame.mediaTime * 24) + 1) / 3); // its frames are 1/24 s
                    if (k < 1 && fig.classList.contains('leaving')) {
                        way.style.opacity = String(k);
                        way.requestVideoFrameCallback(step);
                    } else {
                        unfade(fig);
                        if (!was.classList.contains('now')) was.pause(); // covered: out of sight
                    }
                };
                way.requestVideoFrameCallback(step);
            } else {
                was.pause();
            }
        }
        way.play().catch(() => left(fig));
        fig.leaving = setTimeout(() => left(fig), ((way.duration || 0.4) + 0.5) * 1000); // in case it never ends (a hidden page)
        return true;
    }

    /** The clips' own opacity again (the class `now` says which shows). */
    function unfade(fig) {
        for (const video of fig.querySelectorAll('video.clip')) video.style.opacity = '';
    }

    /** The way out is over: idle shows and the figure fades out (the page's crossfade), its clips back at their start. */
    function left(fig) {
        clearTimeout(fig.leaving);
        if (!fig.classList.contains('leaving')) return;
        unfade(fig);
        fig.classList.remove('leaving');
        for (const held of document.querySelectorAll('.host-fig.held')) held.classList.remove('held');
        syncClips();
    }

    /** The host takes the pose again on the way out of it: its own clip again. */
    function stay(fig) {
        clearTimeout(fig.leaving);
        unfade(fig);
        fig.classList.remove('leaving');
        for (const held of document.querySelectorAll('.host-fig.held')) held.classList.remove('held');
        turn(fig, fig.querySelector('video.clip'));
    }

    /** The gestures in a pose: `base`, the pose's own clip, and the gestures' clips (see above). */
    function gestures(fig, [base, ...moves]) {
        let bag = [];
        let next = null;
        let last = null;
        base.addEventListener('playing', () => {
            if (next || rand(0, 1) >= GESTURE) return;
            if (!bag.length) { // every gesture once, in a new order, before any comes again; never the same twice running
                bag = [...moves];
                for (let i = bag.length - 1; i > 0; i--) {
                    const j = Math.floor(rand(0, i + 1));
                    [bag[i], bag[j]] = [bag[j], bag[i]];
                }
                if (bag.length > 1 && bag.at(-1) === last) bag.unshift(bag.pop());
            }
            next = bag.pop();
            next.preload = 'auto';
        });
        base.addEventListener('ended', () => {
            const move = next?.readyState >= 3 ? next : null; // HAVE_FUTURE_DATA: it can start at once
            if (move) [next, last] = [null, move];
            turn(fig, move ?? base);
        });
        for (const move of moves) move.addEventListener('ended', () => turn(fig, base));
    }

    /** The host goes on with `video`: shown in place of the clip that has just ended (both are on the still then), from its start. */
    function turn(fig, video) {
        if (!clips || reducedMotion || !fig.classList.contains('on')) return; // the pose was left: syncClips() puts it back
        const was = fig.querySelector('video.clip.now');
        if (was && was !== video) {
            video.classList.add('now');
            was.classList.remove('now');
            was.pause();
            was.currentTime = 0; // back at its start, out of sight, for next time
        }
        video.play().catch(() => {}); // an ended clip plays from its start
    }

    /** A clip has its first frame up: it takes over from the still (once the browser has shown it can draw it see-through). */
    function live(video) {
        if (seeThrough === null) {
            seeThrough = clear(video);
            if (seeThrough) {
                smoothSince = Date.now();
                setTimeout(watchClips, 4000);
            }
        }
        if (!seeThrough) return stopClips();
        const fig = video.closest('.host-fig');
        if (fig?.classList.contains('on')) fig.classList.add('live');
        if (!fetched) {
            fetched = true;
            // The other poses' clips load now, so a short pose has its clip when the host takes it.
            clipFigs.forEach((f) => {
                if (!f.getClientRects().length) return;
                f.querySelector('video.clip')?.setAttribute('preload', 'auto');
                for (const way of Object.values(ways.get(f) ?? {})) way?.setAttribute('preload', 'auto');
            });
        }
    }

    /** Whether the clip's top-left corner, always empty, is drawn clear (not black). */
    function clear(video) {
        try {
            const canvas = document.createElement('canvas');
            canvas.width = canvas.height = 2;
            const g = canvas.getContext('2d', { willReadFrequently: true });
            g.drawImage(video, 0, 0, 8, 8, 0, 0, 2, 2);
            return g.getImageData(0, 0, 1, 1).data[3] < 128;
        } catch (_) {
            return false;
        }
    }

    /** Every 4 s while clips play: a device that drops over a fifth of their frames twice running,
        the game at rest and in sight, is relieved (relieve()); a clip on show that doesn't move is
        played again (unstick). */
    function watchClips() {
        if (!clips) return;
        let total = 0;
        let dropped = 0;
        for (const video of document.querySelectorAll('.host-fig.live video.clip')) {
            const q = video.getVideoPlaybackQuality?.();
            if (!q) continue;
            const was = counted.get(video) ?? { total: 0, dropped: 0 };
            total += q.totalVideoFrames - was.total;
            dropped += q.droppedVideoFrames - was.dropped;
            counted.set(video, { total: q.totalVideoFrames, dropped: q.droppedVideoFrames });
        }
        if (steady && total >= 48) dropping = dropped / total > 0.2 ? dropping + 1 : 0;
        steady = calm();
        if (dropping >= 2) {
            dropping = 0;
            if (!relieve()) return; // the stills for now: retryClips() looks again
        }
        if (strikes && Date.now() - smoothSince > 120_000) strikes = 0;
        if (lighter) hush(); // endless animations started since (a pose, free spins)
        unstick();
        setTimeout(watchClips, 4000);
    }

    /** The clips on show that should play: one paused is played, one whose decoder failed or that
        hasn't moved for two looks is loaded again (the still, its first frame, until it plays). */
    function unstick() {
        if (document.hidden) return;
        for (const fig of clipFigs) {
            const video = fig.querySelector('video.clip.now');
            if (!video || !fig.classList.contains('on') || fig.classList.contains('leaving') || fig.classList.contains('held') || !fig.getClientRects().length) continue;
            const was = stuckAt.get(video);
            const still = !video.paused && video.currentTime === was?.at;
            stuckAt.set(video, { at: video.currentTime, looks: still ? (was.looks + 1) : 0 });
            if (video.error || (still && was.looks >= 1)) {
                fig.classList.remove('live');
                stuckAt.delete(video);
                video.load();
                video.play().catch(() => {});
            } else if (video.paused) {
                video.play().catch(() => {});
            }
        }
    }

    /** Too many of the clips' frames dropped: first the scene's own motion rests, for this visit and
        the next day's (lighten()), and the clips play on (true); after that, the stills for a
        while (restClips). */
    function relieve() {
        if (lighter) {
            restClips();
            return false;
        }
        lighten();
        store(LIGHTER_KEY, String(Date.now() + LIGHTER_MS));
        return true;
    }

    /** The scene rests: body.lighter (the theme's CSS and the kits, which hold their canvases and
        start nothing new across the scene) and every endless animation holds (hush()). */
    function lighten() {
        lighter = true;
        document.body.classList.add('lighter');
        hush();
    }

    /** Every endless animation running in the scene holds where it is: its drift, glows and sway,
        the host's hover and sway, the meters' turning. The play's own play on (the reels', the
        bar's, a dialog's: a win's pulse, the spin button turning while it spins, a big win), and
        so does anything that ends by itself. */
    function hush() {
        for (const a of document.getAnimations?.() ?? []) {
            if (a.playState !== 'running' || a.effect?.getTiming?.().iterations !== Infinity) continue;
            if (a.effect.target?.closest?.('dialog, .board, .bar')) continue;
            a.pause();
        }
    }

    function stored(key) {
        try {
            return localStorage.getItem(key);
        } catch (_) {
            return null; // no storage here (a sandboxed frame): each visit finds out again
        }
    }

    function store(key, value) {
        try {
            localStorage.setItem(key, value);
        } catch (_) {
            // as above
        }
    }

    /** The stills for a while, the clips paused: they come back by themselves after 20 s, twice as
        long each time, or with the player's next touch, key or spin's end after that (retryClips).
        The fifth time with no two smooth minutes between, for good. */
    function restClips() {
        if (++strikes >= 5) return stopClips();
        clips = false;
        const wait = 20_000 * 2 ** (strikes - 1);
        restedUntil = Date.now() + wait;
        clearTimeout(retryTimer);
        retryTimer = setTimeout(retryClips, wait + 50);
        for (const fig of clipFigs) {
            fig.classList.remove('live', 'leaving');
            unfade(fig);
            for (const video of fig.querySelectorAll('video.clip')) video.pause();
        }
        for (const held of document.querySelectorAll('.host-fig.held')) held.classList.remove('held');
    }

    /** Their rest is over, or the player is here after it (a touch, a key, a spin's end): clips
        stopped for dropping frames play again, each from its start. */
    function retryClips() {
        if (clips || !restedUntil || reducedMotion || Date.now() < restedUntil) return;
        clearTimeout(retryTimer);
        restedUntil = 0;
        clips = true;
        dropping = 0;
        steady = false;
        smoothSince = Date.now();
        for (const fig of clipFigs) {
            for (const video of fig.querySelectorAll('video.clip')) {
                video.classList.toggle('now', !video.dataset.move);
                if (video.readyState) video.currentTime = 0;
            }
        }
        syncClips();
        setTimeout(watchClips, 4000);
    }

    /** For good (a browser that doesn't show their transparency, a device too slow for them): the stills. */
    function stopClips() {
        clips = false;
        restedUntil = 0;
        clearTimeout(retryTimer);
        for (const fig of clipFigs) {
            fig.classList.remove('live', 'leaving');
            for (const video of fig.querySelectorAll('video.clip')) {
                video.pause();
                video.remove();
            }
        }
        for (const held of document.querySelectorAll('.host-fig.held')) held.classList.remove('held');
    }

    /** A spin starts: what the clips drop until it has played isn't counted. */
    function spinStart() {
        steady = false;
    }

    /** The game is idle again (slot-game.js hostRest). */
    function rest() {
        retryClips();
        syncClips();
    }

    return { start, spinStart, rest };
}
