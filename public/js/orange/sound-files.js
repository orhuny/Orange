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
 *   const bg = files.music(out, { fallback });       // a pack's ambience(): the songs over the bed
 *   const recorded = files.tumble(out);             // a tumble slot's sfx(name, arg) → its cues
 *   const recorded = files.crash(out, { boomAt });  // a crash game's: tick, bet, start, win, loss, crash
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
         * out over its last `fade` s. With `endAt` it ends then instead: it starts late enough,
         * or skips its beginning when there isn't time (a build-up that lands on a burst).
         * `toPeak` cuts it at its loudest moment (take.peak), so with endAt that lands then.
         * `peakAt` times its loudest moment instead (a crash's boom on the picture's flash),
         * skipping into it if that moment is already too close.
         * Returns { stop(fade) }, or null when it isn't decoded yet (or has no time left).
         */
        function play(cue, { out, at = ctx.currentTime, rate = 1, gain = 0, offset = 0, duration = Infinity, fade = 0, endAt = null, toPeak = false, peakAt = null } = {}) {
            const take = pick(cue);
            if (!take) return null;
            const buffer = buffers.get(take);
            let from = Math.min(buffer.duration, (take.offset ?? 0) + offset);
            const until = toPeak && take.peak != null ? take.peak + 0.04 : (take.end ?? buffer.duration);
            if (toPeak) fade = Math.max(fade, 0.04);
            let length = Math.max(0.01, Math.min(until - from, duration * rate)); // of the buffer
            if (endAt !== null) {
                const late = at + length / rate - endAt;
                if (late > 0) {
                    from += late * rate;
                    length -= late * rate;
                } else {
                    at = endAt - length / rate;
                }
                if (length < 0.05) return null;
            }
            if (peakAt !== null && take.peak != null) {
                at = peakAt - (take.peak - from) / rate;
                if (at < ctx.currentTime) {
                    const skip = (ctx.currentTime - at) * rate;
                    from += skip;
                    length -= skip;
                    at = ctx.currentTime;
                }
                if (length < 0.05) return null;
            }
            const src = ctx.createBufferSource();
            src.buffer = buffer;
            src.playbackRate.value = rate;
            const g = ctx.createGain();
            const peak = level(take.gain + gain);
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

        let clipper = null;

        /**
         * A new bus into `master` for recordings, through one soft clipper: exactly linear below
         * -2 dBFS at the speakers, rounding peaks off above it, so a win, its burst and a big win
         * landing together never clip. It works at the speakers' level: the master's gain in, and
         * back out. Pass that `level` where the page mutes by zeroing its master (the crash page).
         * A compressor would be safer in theory, but Web Audio's dulls transients well under its
         * threshold.
         */
        function output(master, level = null) {
            if (!clipper) {
                const k = level > 0 ? level : master.gain?.value > 0 ? master.gain.value : 1;
                const HEAD = 1.5; // how far over full scale the curve reaches (+3.5 dB)
                const KNEE = 0.8; // -2 dBFS
                const curve = new Float32Array(2049);
                for (let i = 0; i < curve.length; i++) {
                    const v = HEAD * (i / 1024 - 1);
                    const a = Math.abs(v);
                    curve[i] = a <= KNEE ? v : Math.sign(v) * (KNEE + (1 - KNEE) * Math.tanh((a - KNEE) / (1 - KNEE)));
                }
                const shaper = ctx.createWaveShaper();
                shaper.curve = curve;
                const into = ctx.createGain();
                into.gain.value = k / HEAD;
                const back = ctx.createGain();
                back.gain.value = 1 / k;
                into.connect(shaper).connect(back).connect(master);
                clipper = into;
            }
            const out = ctx.createGain();
            out.connect(clipper);
            return out;
        }

        const ready = (list) => Promise.all(list.map((cue) => (cues[cue] ? load(cue) : Promise.reject(new Error(`no ${cue}`)))));

        /**
         * A game's music: songs[intensity] looped over the bed (ambience), crossfaded over `fade` s
         * when the intensity changes. An intensity whose song wasn't delivered plays the nearest
         * one below it (Lucky Duck has one loop for its four heights so far). Silent until they are
         * decoded; with none, or if they fail, `fallback()` (the pack's synthesised music) plays
         * instead. Same shape as a pack's ambience().
         */
        function music(out, { songs = ['music-base', 'music-free'], bed = 'bed', fade = 1.5, fallback = null } = {}) {
            let level = 0;
            let running = true;
            let song = null;
            let under = null;
            let synth = null;
            const delivered = songs.filter((s) => cues[s]);
            const songFor = (l) => songs.slice(0, l + 1).reverse().find((s) => cues[s]) ?? delivered[0];
            ready(delivered.length ? delivered : songs)
                .then(() => ready([bed]).catch(() => {}))
                .then(() => {
                    if (!running) return;
                    under = loop(bed, { out, fadeIn: 2 });
                    song = loop(songFor(level), { out, fadeIn: fade });
                }, () => {
                    if (!running || !fallback) return;
                    synth = fallback();
                    synth.intensity?.(level);
                });
            return {
                stop() {
                    running = false;
                    song?.stop(0.6);
                    under?.stop(0.6);
                    synth?.stop();
                },
                intensity(v) {
                    const next = Math.max(0, Math.min(songs.length - 1, Math.round(Number(v) || 0)));
                    if (next === level) return;
                    const was = songFor(level);
                    level = next;
                    synth?.intensity?.(level);
                    if (song && songFor(level) !== was) {
                        song.stop(fade);
                        song = loop(songFor(level), { out, fadeIn: fade });
                    }
                },
                schedule() {
                    synth?.schedule?.();
                },
            };
        }

        /**
         * The page's effects in a tumble slot (Sugar Orchard, Trident of Poseidon, Stones of the
         * Titan), as cues (docs/audio/README.md, "The slot sounds"). Returns recorded(name, arg):
         * true when it played the cue, false to let the pack synthesise it (no file, or not
         * decoded yet). A pack handles its own effects (the Titan's crush) before calling it.
         */
        function tumble(out) {
            const up = (semitones) => Math.pow(2, semitones / 12);
            const num = (v) => (Number.isFinite(Number(v)) ? Number(v) : 0);
            const clamp = (v, lo, hi) => Math.max(lo, Math.min(hi, v));
            const SCALE = [0, 2, 4, 7, 9, 12]; // the scatters' bell, up a major pentatonic
            const TIERS = ['big', 'mega', 'epic', 'max'];
            const go = (cue, o = {}) => play(cue, { out, ...o }) !== null;
            return function recorded(name, arg = 0) {
                const opts = arg && typeof arg === 'object' ? arg : {};
                const x = num(opts.x);
                // A tumble later in a chain plays a semitone higher, four at most
                const chain = up(clamp(num(opts.chain ?? (typeof arg === 'number' ? arg : 0)), 0, 4));
                switch (name) {
                    case 'spin':
                        return go('spin', { rate: up(Math.random() - 0.5) });
                    case 'land': // a semitone higher each column
                        return go('land', { rate: up(clamp(num(arg), 0, 6)) });
                    case 'win': { // by the tumble's pay in bets; the stake or less is not celebrated (win-0)
                        const tier = x <= 1 ? 0 : x < 2 ? 1 : x < 5 ? 2 : x < 10 ? 3 : 4;
                        if (!go(`win-${tier}`, { rate: chain })) return false;
                        // From 5×, a build-up whose peak lands on the burst, `lead` s on
                        if (x >= 5) go('build', { endAt: ctx.currentTime + Math.max(0.3, num(opts.lead ?? 0.8)), toPeak: true });
                        return true;
                    }
                    case 'pop':
                        return go(x < 2 ? 'pop-1' : x < 5 ? 'pop-2' : 'pop-3', { rate: chain });
                    case 'buzz': { // the helpers dart out: a voice for every few, up to three
                        const n = clamp(Math.round(num(arg) || 1), 1, 3);
                        if (!go('buzz')) return false;
                        for (let i = 1; i < n; i++) go('buzz', { at: ctx.currentTime + i * 0.07, rate: up(i * 1.5), gain: -3 });
                        return true;
                    }
                    case 'scatter': // higher for each one on screen
                        return go('scatter', { rate: up(SCALE[clamp(num(arg) - 1, 0, SCALE.length - 1)]) });
                    case 'multiply': {
                        const m = num(arg);
                        return go('multiply', { gain: m >= 25 ? 3 : m >= 10 ? 1.5 : 0 });
                    }
                    case 'big':
                        return go(`big-${TIERS.includes(arg) ? arg : 'big'}`);
                    case 'bigEnd':
                        return go('big-end', { gain: Math.max(0, TIERS.indexOf(arg)) });
                    case 'tick': // higher as the count climbs, an octave in all
                        return go('tick', { rate: up(clamp(num(arg), 0, 1) * 12) });
                    case 'fsStart':
                        return go('fs-start');
                    case 'fsEnd':
                        return go('fs-end');
                    case 'flame':
                    case 'star':
                    case 'stars':
                    case 'retrigger':
                    case 'click':
                    case 'intro':
                        return go(name);
                    default:
                        return false;
                }
            };
        }

        /**
         * The page's effects in a crash game (tick, bet, start, win, loss, crash and a pack's own,
         * such as Lucky Duck's shot): each the cue of its name. The crash's loudest moment lands
         * `boomAt` s on, when the picture flashes (the page's --boom-at). Returns recorded(name):
         * true when it played, false to let the pack synthesise it.
         */
        function crash(out, { boomAt = 0 } = {}) {
            return function recorded(name) {
                if (!cues[name]) return false;
                return play(name, { out, ...(name === 'crash' ? { peakAt: ctx.currentTime + boomAt } : {}) }) !== null;
            };
        }

        return {
            has: (cue) => (cues[cue] ?? []).some((t) => buffers.has(t)),
            ready,
            play,
            loop,
            music,
            tumble,
            crash,
            output,
        };
    }

    window.OrangeSound = Object.assign(window.OrangeSound || {}, { files, prefetch });
})();
