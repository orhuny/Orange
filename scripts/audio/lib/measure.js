// Runs in the browser (loaded by build.mjs and find-loop.mjs): decodes a file with the browser's
// own decoder and measures it.
//   window.measureAudio(base64, { tempo: true, loop: { bpm, from, to } })
(function () {
    const db = (v) => (v > 0 ? 20 * Math.log10(v) : -Infinity);
    const round = (v, d = 1) => (Number.isFinite(v) ? Math.round(v * 10 ** d) / 10 ** d : null);

    async function decode(b64) {
        const bytes = Uint8Array.from(atob(b64), (c) => c.charCodeAt(0));
        return new OfflineAudioContext(2, 1, 44100).decodeAudioData(bytes.buffer);
    }

    /** BS.1770 K-weighting, approximated with two biquads. */
    async function kweight(buf) {
        const oc = new OfflineAudioContext(buf.numberOfChannels, buf.length, buf.sampleRate);
        const src = oc.createBufferSource();
        src.buffer = buf;
        const shelf = oc.createBiquadFilter();
        shelf.type = 'highshelf';
        shelf.frequency.value = 1681;
        shelf.gain.value = 4;
        const hp = oc.createBiquadFilter();
        hp.type = 'highpass';
        hp.frequency.value = 38;
        hp.Q.value = 0.5;
        src.connect(shelf).connect(hp).connect(oc.destination);
        src.start();
        return oc.startRendering();
    }

    /** Integrated loudness (gated, LUFS) and the loudest 400 ms (momentary max), as BS.1770. */
    function loudness(k) {
        const sr = k.sampleRate;
        const chans = [...Array(k.numberOfChannels).keys()].map((c) => k.getChannelData(c));
        const block = Math.floor(0.4 * sr);
        const hop = Math.floor(0.1 * sr);
        const ms = (a, b) => {
            let s = 0;
            for (const d of chans) for (let i = a; i < b; i++) s += d[i] * d[i];
            return s / Math.max(1, b - a);
        };
        const blocks = [];
        if (k.length <= block) blocks.push(ms(0, k.length));
        else for (let a = 0; a + block <= k.length; a += hop) blocks.push(ms(a, a + block));
        const L = (v) => -0.691 + 10 * Math.log10(v);
        const mean = (bs) => bs.reduce((s, v) => s + v, 0) / Math.max(1, bs.length);
        const abs = blocks.filter((v) => L(v) > -70);
        const rel = L(mean(abs)) - 10;
        return { lufs: L(mean(abs.filter((v) => L(v) > rel))), mmax: L(Math.max(...blocks)) };
    }

    async function stats(buf) {
        const sr = buf.sampleRate;
        const chans = [...Array(buf.numberOfChannels).keys()].map((c) => buf.getChannelData(c));
        let peak = 0;
        let first = -1;
        let last = -1;
        const on = 10 ** (-50 / 20);
        const off = 10 ** (-60 / 20);
        for (let i = 0; i < buf.length; i++) {
            let m = 0;
            for (const d of chans) m = Math.max(m, Math.abs(d[i]));
            if (m > peak) peak = m;
            if (first < 0 && m > on) first = i;
            if (m > off) last = i;
        }
        const l = loudness(await kweight(buf));
        // The loudest 50 ms, by its middle: where a build-up peaks
        const step = Math.floor(0.05 * sr);
        let loudest = { at: 0, e: -1 };
        for (let a = 0; a + step <= buf.length; a += Math.floor(step / 2)) {
            let e = 0;
            for (const d of chans) for (let i = a; i < a + step; i++) e += d[i] * d[i];
            if (e > loudest.e) loudest = { at: a, e };
        }
        return {
            loudest: round((loudest.at + step / 2) / sr, 3),
            duration: round(buf.length / sr, 3),
            lead: round(Math.max(0, first) / sr, 3), // silence before the sound starts (under -50 dBFS)
            end: round((last + 1) / sr, 3), // where its tail falls under -60 dBFS
            peak: round(db(peak)),
            lufs: round(l.lufs),
            mmax: round(l.mmax),
        };
    }

    /** Tempo: onset strength (log-energy rises in 512-sample hops), autocorrelated over 70–180 bpm. */
    function tempo(buf) {
        const hop = 512;
        const chans = [...Array(buf.numberOfChannels).keys()].map((c) => buf.getChannelData(c));
        const n = Math.floor(buf.length / hop);
        const e = new Float64Array(n);
        let prev = 0;
        for (let h = 0; h < n; h++) {
            let s = 0;
            for (let i = h * hop; i < (h + 1) * hop; i++) {
                let x = 0;
                for (const d of chans) x += d[i];
                s += (x - prev) ** 2;
                prev = x;
            }
            e[h] = Math.log(s + 1e-9);
        }
        const odf = new Float64Array(n);
        for (let h = 1; h < n; h++) odf[h] = Math.max(0, e[h] - e[h - 1]);
        const rate = buf.sampleRate / hop;
        const at = (p) => {
            const i = Math.floor(p);
            return odf[i] * (1 - (p - i)) + odf[i + 1] * (p - i);
        };
        const scores = [];
        for (let bpm = 70; bpm <= 180; bpm += 0.25) {
            const lag = (60 / bpm) * rate;
            let s = 0;
            for (let h = 0; h + 4 * lag + 2 < n; h++) s += odf[h] * (at(h + lag) + at(h + 2 * lag) * 0.5 + at(h + 4 * lag) * 0.5);
            scores.push({ bpm, s });
        }
        scores.sort((a, b) => b.s - a.s);
        const best = [];
        for (const c of scores) {
            if (best.every((b) => Math.abs(b.bpm - c.bpm) > 3)) best.push({ bpm: c.bpm, score: round(c.s / scores[0].s, 2) });
            if (best.length === 4) break;
        }
        return best;
    }

    /**
     * Loop points: for each start s on a 20 ms grid through the first bar from `from`, and each
     * whole number of bars, the end e (searched ±`slack` s around s + bars, 80 ms by default;
     * wider when the tempo is only roughly known) whose waveform best matches the one after s.
     * The best per number of bars, by correlation (1 is a perfect match).
     */
    function loops(buf, { bpm, from = 0, to = buf.length / buf.sampleRate, beatsPerBar = 4, slack = 0.08 }) {
        const sr = buf.sampleRate;
        const L = buf.getChannelData(0);
        const R = buf.getChannelData(buf.numberOfChannels > 1 ? 1 : 0);
        const mono = new Float32Array(buf.length);
        for (let i = 0; i < buf.length; i++) mono[i] = (L[i] + R[i]) / 2;
        const bar = (60 / bpm) * beatsPerBar;
        const win = Math.floor(0.35 * sr);
        const corr = (a, b) => {
            let ab = 0;
            let aa = 0;
            let bb = 0;
            for (let i = 0; i < win; i += 2) {
                ab += mono[a + i] * mono[b + i];
                aa += mono[a + i] ** 2;
                bb += mono[b + i] ** 2;
            }
            return ab / Math.sqrt(aa * bb + 1e-12);
        };
        const per = {};
        for (let s = from; s < from + bar; s += 0.02) {
            for (let bars = 4; s + bars * bar + 0.5 < to; bars++) {
                let best = { c: -2, e: 0 };
                for (let e = s + bars * bar - slack; e <= s + bars * bar + slack; e += 0.0005) {
                    const c = corr(Math.floor(s * sr), Math.floor(e * sr));
                    if (c > best.c) best = { c, e };
                }
                if (!per[bars] || best.c > per[bars].c) per[bars] = { start: round(s, 3), end: round(best.e, 4), bars, c: round(best.c, 3) };
            }
        }
        return Object.values(per);
    }

    /** The same measurements of a rendered AudioBuffer (to check what a pack plays). */
    window.measureBuffer = (buf) => stats(buf);

    window.measureAudio = async (b64, opts = {}) => {
        const buf = await decode(b64);
        const out = await stats(buf);
        if (opts.tempo) out.tempo = tempo(buf);
        if (opts.loop) out.loops = loops(buf, opts.loop);
        return out;
    };
})();
