/**
 * Recorded sound for a game's sound pack: the files that scripts/audio/build.mjs builds into
 * public/audio/{game}/ (audio.json), fetched, decoded and played through Web Audio. A pack plays
 * a cue's file once it is decoded and its synthesised sound until then, or if the file fails.
 *
 *   OrangeSound.prefetch(manifest);                 // early, with no AudioContext yet: fetch the bytes
 *   const files = OrangeSound.files(ctx, manifest); // decode them all, the first sounds first
 *   files.play('land', { out, rate: 1.06 });        // one of the cue's takes, rotated; null if not decoded
 *   const song = files.loop('music-base', { out, fadeIn: 1.5 }); song.stop(1.5);
 *   files.ready(['music-base']).then(…);            // decoded (rejects if one of them failed)
 *
 * The manifest (the page's theme.audio): { cues: { cue: [take] } }, a take being
 * { url, gain (dB), offset and end (s, where the sound starts and stops) } or, for music and
 * ambience, { url, gain, loop: { start, end, fade (s), curve ('linear' | 'power') } }.
 */
(function () {
    'use strict';

    // Played first: what the player hears in the first seconds.
    const FIRST = ['intro', 'spin', 'land', 'click'];

    const bytes = new Map(); // url → Promise<ArrayBuffer>

    function fetchBytes(url) {
        if (!bytes.has(url)) {
            bytes.set(url, fetch(url).then((r) => {
                if (!r.ok) throw new Error(`${r.status} ${url}`);
                return r.arrayBuffer();
            }));
        }
        return bytes.get(url);
    }

    function prefetch(manifest) {
        for (const takes of Object.values(manifest?.cues ?? {})) {
            for (const take of takes) fetchBytes(take.url).catch(() => {});
        }
    }

    const level = (db) => Math.pow(10, db / 20);

    function files(ctx, manifest) {
        const cues = manifest?.cues ?? {};
        const buffers = new Map(); // take → AudioBuffer
        const loading = new Map(); // cue → Promise
        const last = {}; // cue → the take played last

        function decode(data) {
            return new Promise((resolve, reject) => {
                // Older Safari only takes callbacks; the others return a promise as well.
                const p = ctx.decodeAudioData(data.slice(0), resolve, reject);
                if (p && typeof p.then === 'function') p.then(resolve, reject);
            });
        }

        /**
         * A loop of [start, end), with the sound just after the end crossfaded into its start,
         * so a reverb tail or a held note carries over the seam.
         */
        function loopBuffer(buffer, { start = 0, end = buffer.duration, fade = 0, curve = 'linear' }) {
            const sr = buffer.sampleRate;
            const s = Math.round(start * sr);
            const e = Math.min(buffer.length, Math.round(end * sr));
            const f = Math.max(0, Math.min(Math.round(fade * sr), buffer.length - e, e - s));
            const out = ctx.createBuffer(buffer.numberOfChannels, e - s, sr);
            for (let c = 0; c < buffer.numberOfChannels; c++) {
                const from = buffer.getChannelData(c);
                const to = out.getChannelData(c);
                to.set(from.subarray(s, e));
                for (let i = 0; i < f; i++) {
                    const x = i / f;
                    const [a, b] = curve === 'power' ? [Math.sin(x * Math.PI / 2), Math.cos(x * Math.PI / 2)] : [x, 1 - x];
                    to[i] = from[s + i] * a + from[e + i] * b;
                }
            }
            return out;
        }

        function load(cue) {
            if (!loading.has(cue)) {
                loading.set(cue, Promise.all((cues[cue] ?? []).map(async (take) => {
                    const buffer = await decode(await fetchBytes(take.url));
                    buffers.set(take, take.loop ? loopBuffer(buffer, take.loop) : buffer);
                })));
            }
            return loading.get(cue);
        }

        // Decode one cue at a time: the first sounds, then the effects, the loops last.
        const order = Object.keys(cues).sort((a, b) => {
            const rank = (cue) => (FIRST.includes(cue) ? FIRST.indexOf(cue) - FIRST.length : cues[cue].some((t) => t.loop) ? 1 : 0);
            return rank(a) - rank(b);
        });
        order.reduce((chain, cue) => chain.then(() => load(cue).catch(() => {})), Promise.resolve());

        /** One of the cue's decoded takes, never the same one twice in a row. */
        function pick(cue) {
            const takes = (cues[cue] ?? []).filter((t) => buffers.has(t));
            if (takes.length === 0) return null;
            const others = takes.length > 1 ? takes.filter((t) => t !== last[cue]) : takes;
            const take = others[Math.floor(Math.random() * others.length)];
            last[cue] = take;
            return take;
        }

        /** A gain node that can fade out and stop its source. */
        function fader(src, g, peak) {
            return {
                stop(fade = 0.08) {
                    const t = ctx.currentTime;
                    g.gain.cancelScheduledValues(t);
                    g.gain.setValueAtTime(peak, t);
                    g.gain.linearRampToValueAtTime(0.0001, t + fade);
                    try {
                        src.stop(t + fade + 0.02);
                    } catch (_) { /* already stopped */ }
                },
            };
        }

        /**
         * Plays a take of `cue` into `out`: at `at` (audio clock), `rate` (pitch and speed),
         * `gain` (dB on top of the take's), from `offset` s in for at most `duration` s, fading
         * out over its last `fade` s. Returns { stop(fade) }, or null when it isn't decoded yet.
         */
        function play(cue, { out, at = ctx.currentTime, rate = 1, gain = 0, offset = 0, duration = Infinity, fade = 0 } = {}) {
            const take = pick(cue);
            if (!take) return null;
            const buffer = buffers.get(take);
            const src = ctx.createBufferSource();
            src.buffer = buffer;
            src.playbackRate.value = rate;
            const g = ctx.createGain();
            const peak = level(take.gain + gain);
            const from = Math.min(buffer.duration, (take.offset ?? 0) + offset);
            const length = Math.max(0.01, Math.min((take.end ?? buffer.duration) - from, duration * rate)); // of the buffer
            const ends = at + length / rate;
            g.gain.setValueAtTime(peak, at);
            if (fade > 0) {
                g.gain.setValueAtTime(peak, Math.max(at, ends - fade));
                g.gain.linearRampToValueAtTime(0.0001, ends);
            }
            src.connect(g).connect(out);
            src.start(at, from, length);
            return fader(src, g, peak);
        }

        /** Loops `cue` into `out` until stop(fade), fading in over `fadeIn` s; null if not decoded. */
        function loop(cue, { out, fadeIn = 0, gain = 0 } = {}) {
            const take = (cues[cue] ?? []).find((t) => buffers.has(t));
            if (!take) return null;
            const src = ctx.createBufferSource();
            src.buffer = buffers.get(take);
            src.loop = true;
            const g = ctx.createGain();
            const peak = level(take.gain + gain);
            const t = ctx.currentTime;
            g.gain.setValueAtTime(fadeIn > 0 ? 0.0001 : peak, t);
            if (fadeIn > 0) g.gain.linearRampToValueAtTime(peak, t + fadeIn);
            src.connect(g).connect(out);
            src.start(t);
            return fader(src, g, peak);
        }

        return {
            has: (cue) => (cues[cue] ?? []).some((t) => buffers.has(t)),
            ready: (list) => Promise.all(list.map((cue) => (cues[cue] ? load(cue) : Promise.reject(new Error(`no ${cue}`))))),
            play,
            loop,
        };
    }

    window.OrangeSound = Object.assign(window.OrangeSound || {}, { files, prefetch });
})();
