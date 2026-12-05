import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';

/**
 * Recorded sound (sound-files.js) and Tutti Frutti's pack playing it (sound-riviera.js). A fake
 * Web Audio API (jsdom has none) whose decoder turns a file's url into a buffer named after it.
 */
function param(value = 0) {
    const p = { value };
    p.setValueAtTime = (v) => { p.value = v; return p; };
    for (const m of ['exponentialRampToValueAtTime', 'linearRampToValueAtTime', 'setTargetAtTime', 'cancelScheduledValues']) p[m] = () => p;
    return p;
}

function fakeBuffer(name, seconds = 1, sampleRate = 100) {
    const length = Math.round(seconds * sampleRate);
    // Each sample is its own index, so a test can see which samples a loop took
    const data = [0, 1].map(() => Float32Array.from({ length }, (_, i) => i));
    return { name, sampleRate, length, duration: length / sampleRate, numberOfChannels: 2, getChannelData: (c) => data[c] };
}

class FakeAudioContext {
    constructor(lengths = {}) {
        this.currentTime = 0;
        this.sampleRate = 100;
        this.started = [];
        this.lengths = lengths;
        this.destination = this.node();
    }

    node(extra = {}) {
        const n = { connect: (dest) => { n.dest = dest; return dest; }, disconnect() {}, ...extra };
        return n;
    }

    source(extra) {
        const n = this.node({
            start: (when = 0, offset = 0, duration = undefined) => { Object.assign(n, { startAt: when, offset, duration }); this.started.push(n); },
            stop: (when = 0) => { n.stopped = true; n.stopAt = when; },
            ...extra,
        });
        return n;
    }

    createGain() { return this.node({ gain: param(1) }); }

    createOscillator() { return this.source({ type: 'sine', frequency: param(440), detune: param(0) }); }

    createBufferSource() { return this.source({ buffer: null, loop: false, playbackRate: param(1) }); }

    createBiquadFilter() { return this.node({ type: 'lowpass', frequency: param(350), Q: param(1), gain: param(0) }); }

    createWaveShaper() { return this.node({ curve: null, oversample: 'none' }); }

    createConvolver() { return this.node({ buffer: null }); }

    createDynamicsCompressor() {
        return this.node({ threshold: param(-24), knee: param(30), ratio: param(12), attack: param(0.003), release: param(0.25) });
    }

    createBuffer(channels, length, sampleRate = this.sampleRate) {
        const data = Array.from({ length: channels }, () => new Float32Array(length));
        return { sampleRate, length, duration: length / sampleRate, numberOfChannels: channels, getChannelData: (c) => data[c] };
    }

    decodeAudioData(data, ok) {
        const name = new TextDecoder().decode(data).split('/').pop().replace('.mp3', '');
        const buffer = fakeBuffer(name, this.lengths[name] ?? 1, this.sampleRate);
        ok?.(buffer);
        return Promise.resolve(buffer);
    }
}

const take = (file, extra = {}) => ({ file: `${file}.mp3`, url: `/audio/t/${file}.mp3`, gain: -6, offset: 0.05, end: 0.5, ...extra });

/** Tutti Frutti's manifest, one take per cue (three for spin), as audio.json lists them. */
function manifest() {
    const cues = {};
    for (const cue of ['spin', 'land', 'tease', 'line', 'win-0', 'win-1', 'win-2', 'win-3', 'win-4', 'pop-1', 'pop-2', 'pop-3', 'scatter',
        'kiss', 'multiply', 'retrigger', 'firework', 'fs-start', 'fs-end', 'big-big', 'big-mega', 'big-epic', 'big-max',
        'tick', 'big-end', 'click', 'intro']) cues[cue] = [take(cue)];
    cues.spin.push(take('spin-2'), take('spin-3'));
    cues['music-base'] = [take('music-base', { loop: { start: 1, end: 9, fade: 0.5 } })];
    cues['music-free'] = [take('music-free', { loop: { start: 1, end: 9, fade: 0.5 } })];
    cues.bed = [take('bed', { loop: { start: 0, end: 8, fade: 2, curve: 'power' } })];
    return { cues };
}

/** Sugar Orchard's manifest: a tumble slot's cues, one take each (three for pop-1). */
function tumbleManifest() {
    const cues = {};
    for (const cue of ['spin', 'land', 'win-0', 'win-1', 'win-2', 'win-3', 'win-4', 'pop-1', 'pop-2', 'pop-3', 'buzz', 'flame', 'scatter',
        'star', 'stars', 'multiply', 'retrigger', 'fs-start', 'fs-end', 'big-big', 'big-mega', 'big-epic', 'big-max', 'tick', 'big-end',
        'click', 'intro']) cues[cue] = [take(cue)];
    cues['pop-1'].push(take('pop-1-2'), take('pop-1-3'));
    // The build-up: from 0.05 s, peaking at 0.6 s
    cues.build = [take('build', { offset: 0.05, end: 0.9, peak: 0.6 })];
    cues['music-base'] = [take('music-base', { loop: { start: 1, end: 9, fade: 0.5 } })];
    cues['music-free'] = [take('music-free', { loop: { start: 1, end: 9, fade: 0.5 } })];
    cues.bed = [take('bed', { loop: { start: 0, end: 8, fade: 2, curve: 'power' } })];
    return { cues };
}

const settle = async () => {
    for (let i = 0; i < 60; i++) await new Promise((r) => setTimeout(r, 0));
};

let ctx;
let fetched;

beforeAll(async () => {
    await import('../../public/js/orange/sound-files.js');
    await import('../../public/js/orange/sound-riviera.js');
    await import('../../public/js/orange/sound-orchard.js');
});

beforeEach(() => {
    ctx = new FakeAudioContext({ 'music-base': 10, 'music-free': 10, bed: 10 });
    fetched = [];
    vi.stubGlobal('fetch', vi.fn(async (url) => {
        fetched.push(url);
        if (url.includes('missing')) return { ok: false, status: 404 };
        return { ok: true, arrayBuffer: async () => new TextEncoder().encode(url).buffer };
    }));
});

afterEach(() => {
    vi.unstubAllGlobals();
});

/** The recorded takes a call started, by name (oscillators and noise are the synth's). */
const played = () => ctx.started.filter((n) => n.buffer?.name).map((n) => n.buffer.name);
const synthesised = () => ctx.started.filter((n) => n.frequency).length;

describe('recorded sound files', () => {
    it('fetches each file once, however often it is asked for', async () => {
        const m = { cues: { a: [take('once-a')], b: [take('once-b')] } };
        window.OrangeSound.prefetch(m);
        window.OrangeSound.prefetch(m);
        await window.OrangeSound.files(ctx, m).ready(['a', 'b']);

        expect(fetched.filter((u) => u.includes('once-a'))).toHaveLength(1);
        expect(fetched.filter((u) => u.includes('once-b'))).toHaveLength(1);
    });

    it('plays nothing until a cue is decoded, then its take: past its silence, to its end, at its gain', async () => {
        const files = window.OrangeSound.files(ctx, { cues: { pluck: [take('pluck', { gain: -20, offset: 0.1, end: 0.6 })] } });
        const out = ctx.createGain();

        expect(files.play('pluck', { out })).toBeNull();
        await files.ready(['pluck']);
        expect(files.play('pluck', { out, at: 2 })).not.toBeNull();

        const [src] = ctx.started;
        expect(src.buffer.name).toBe('pluck');
        expect(src.startAt).toBe(2);
        expect(src.offset).toBeCloseTo(0.1);
        expect(src.duration).toBeCloseTo(0.5);
        expect(src.dest.gain.value).toBeCloseTo(0.1); // -20 dB
        expect(src.dest.dest).toBe(out);
    });

    it('never plays the same take twice in a row', async () => {
        const files = window.OrangeSound.files(ctx, { cues: { tap: [take('tap'), take('tap-2'), take('tap-3')] } });
        await files.ready(['tap']);

        for (let i = 0; i < 60; i++) files.play('tap', { out: ctx.destination });

        const names = played();
        expect(new Set(names)).toEqual(new Set(['tap', 'tap-2', 'tap-3']));
        for (let i = 1; i < names.length; i++) expect(names[i]).not.toBe(names[i - 1]);
    });

    it('loops music from its start to its end, the sound after the end crossfaded into the start', async () => {
        const m = { cues: { song: [take('song', { loop: { start: 1, end: 9, fade: 0.5 } })] } };
        ctx.lengths.song = 10;
        const files = window.OrangeSound.files(ctx, m);
        await files.ready(['song']);

        files.loop('song', { out: ctx.destination });

        const [src] = ctx.started;
        const data = src.buffer.getChannelData(0);
        expect(src.loop).toBe(true);
        expect(src.buffer.length).toBe(800); // 1 s to 9 s at 100 Hz
        expect(data[0]).toBe(900); // the crossfade starts on the sound just after the end…
        expect(data[25]).toBeCloseTo(0.5 * 125 + 0.5 * 925); // …halfway through, half each…
        expect(data[50]).toBe(150); // …and after it, the loop's own start
        expect(data[799]).toBe(899);
    });

    it('says when a file could not be loaded', async () => {
        const files = window.OrangeSound.files(ctx, { cues: { gone: [take('missing')] } });

        await expect(files.ready(['gone'])).rejects.toThrow();
        expect(files.has('gone')).toBe(false);
    });
});

describe('Tutti Frutti with its recorded sound', () => {
    let pack;

    beforeEach(async () => {
        pack = window.OrangeSound.riviera(ctx, ctx.createGain(), { files: manifest() });
        await settle();
        ctx.started = [];
    });

    const plays = (name, arg) => {
        ctx.started = [];
        pack.sfx(name, arg);
        return played();
    };

    it('plays a win by its size, and a win of the stake or less only as a neutral tally', () => {
        expect(plays('win', { chain: 0, x: 0.4 })).toEqual(['win-0']);
        expect(plays('win', { chain: 0, x: 1 })).toEqual(['win-0']);
        expect(plays('win', { chain: 0, x: 1.5 })).toEqual(['win-1']);
        expect(plays('win', { chain: 0, x: 3 })).toEqual(['win-2']);
        expect(plays('win', { chain: 0, x: 7 })).toEqual(['win-3']);
        expect(plays('win', { chain: 0, x: 40 })).toEqual(['win-4']);
    });

    it('bursts more juice for more fruit, and plays each big-win tier', () => {
        expect(plays('splash', 3)).toEqual(['pop-1']);
        expect(plays('splash', 6)).toEqual(['pop-2']);
        expect(plays('splash', 12)).toEqual(['pop-3']);
        expect(['big', 'mega', 'epic', 'max'].map((tier) => plays('big', tier)[0])).toEqual(['big-big', 'big-mega', 'big-epic', 'big-max']);
        expect(plays('fsStart')).toEqual(['fs-start']);
        expect(plays('bigEnd', 'max')).toEqual(['big-end']);
    });

    it('rings each cocktail and each reel a step higher', () => {
        const rate = (name, arg) => {
            ctx.started = [];
            pack.sfx(name, arg);
            return ctx.started[0].playbackRate.value;
        };

        expect(rate('scatter', 2)).toBeGreaterThan(rate('scatter', 1));
        expect(rate('scatter', 3)).toBeGreaterThan(rate('scatter', 2));
        expect(rate('land', 4)).toBeGreaterThan(rate('land', 0));
    });

    it('stops the cocktail shaker when the reel it played for lands', () => {
        pack.sfx('tease', 3);
        const [shaker] = ctx.started;
        pack.sfx('land', 2);
        expect(shaker.stopped).toBeUndefined();

        pack.sfx('land', 3);
        expect(shaker.stopped).toBe(true);
    });

    it('keeps her voice for her own kisses: a kiss landing or joining Amore plays the vibraphone', () => {
        expect(plays('star')).toEqual(['line']);
        expect(plays('amore', 1)).toEqual(['line']);
        expect(plays('stars', 3)).toEqual(['line']);
        expect(synthesised()).toBe(0);
    });

    it('blows one kiss, then none for a while, except the farewell', () => {
        expect(plays('kiss', 3)).toEqual(['kiss']);
        ctx.currentTime = 5;
        expect(plays('kiss', 1)).toEqual([]);
        expect(synthesised()).toBe(0); // quiet, not the synth's kiss instead
        expect(plays('kiss', 'smack')).toEqual(['kiss']);
        ctx.currentTime = 13.5;
        expect(plays('kiss')).toEqual(['kiss']);
    });

    it('synthesises what it has no recording of', () => {
        pack.sfx('buzz');

        expect(played()).toEqual([]);
        expect(ctx.started.length).toBeGreaterThan(0);
    });

    it('plays the noon music over the sea, crossfades to the Neon Night and back, and stops it all', async () => {
        const background = pack.ambience();
        await settle();

        const loops = () => ctx.started.filter((n) => n.loop);
        expect(loops()).toHaveLength(2); // the bed and the noon music
        expect(synthesised()).toBe(0);

        background.intensity(1);
        expect(loops()).toHaveLength(3);
        expect(loops()[1].stopped).toBe(true); // noon fades out as the night fades in
        expect(loops()[2].stopped).toBeUndefined();

        background.intensity(0);
        expect(loops()).toHaveLength(4);
        expect(loops()[2].stopped).toBe(true);

        background.stop();
        expect(loops().every((n) => n.stopped)).toBe(true);
    });
});

describe('Tutti Frutti before or without its recordings', () => {
    it('synthesises a cue while its file is still loading', () => {
        const pack = window.OrangeSound.riviera(ctx, ctx.createGain(), { files: manifest() });

        pack.sfx('win', { chain: 0, x: 3 });

        expect(played()).toEqual([]);
        expect(synthesised()).toBeGreaterThan(0);
    });

    it('plays the synthesised groove when the music cannot be loaded', async () => {
        vi.useFakeTimers({ toFake: ['setInterval', 'clearInterval'] });
        const m = manifest();
        m.cues['music-base'] = [take('missing-base', { loop: { start: 0, end: 1 } })];
        const pack = window.OrangeSound.riviera(ctx, ctx.createGain(), { files: m });
        const background = pack.ambience();
        await settle();

        expect(synthesised()).toBeGreaterThan(0);
        background.stop();
        vi.useRealTimers();
    });
});

describe('a tumble slot with its recorded sound (Sugar Orchard)', () => {
    let pack;

    beforeEach(async () => {
        pack = window.OrangeSound.orchard(ctx, ctx.createGain(), { files: tumbleManifest() });
        await settle();
        ctx.started = [];
    });

    const plays = (name, arg) => {
        ctx.started = [];
        pack.sfx(name, arg);
        return played();
    };

    it('plays a tumble by its pay, a return of the stake or less only as a neutral tally', () => {
        expect(plays('win', { chain: 0, x: 0.5, lead: 1 })).toEqual(['win-0']);
        expect(plays('win', { chain: 0, x: 1, lead: 1 })).toEqual(['win-0']);
        expect(plays('win', { chain: 0, x: 1.5, lead: 1 })).toEqual(['win-1']);
        expect(plays('win', { chain: 0, x: 3, lead: 1 })).toEqual(['win-2']);
        expect(plays('pop', { chain: 0, x: 1.5 })[0]).toMatch(/^pop-1(-[23])?$/); // any of its three takes
        expect(plays('pop', { chain: 0, x: 3 })).toEqual(['pop-2']);
        expect(plays('pop', { chain: 0, x: 12 })).toEqual(['pop-3']);
        expect(['big', 'mega', 'epic', 'max'].map((tier) => plays('big', tier)[0])).toEqual(['big-big', 'big-mega', 'big-epic', 'big-max']);
        expect(synthesised()).toBe(0);
    });

    it('builds up to the burst of a 5× win: its peak lands when the burst does', () => {
        ctx.currentTime = 10;
        expect(plays('win', { chain: 0, x: 7, lead: 1.4 })).toEqual(['win-3', 'build']);

        const build = ctx.started[1];
        // Cut 40 ms after its peak (0.6 s), started so that it ends at the burst, 1.4 s on
        expect(build.offset).toBeCloseTo(0.05);
        expect(build.duration).toBeCloseTo(0.59);
        expect(build.startAt + build.duration).toBeCloseTo(11.4);

        // With less time than the build-up lasts, it starts at once, skipping its beginning
        plays('win', { chain: 0, x: 12, lead: 0.3 });
        const short = ctx.started[1];
        expect(short.startAt).toBe(10);
        expect(short.offset).toBeCloseTo(0.34);
        expect(short.startAt + short.duration).toBeCloseTo(10.3);
    });

    it('plays a tumble later in a chain higher, and each scatter higher', () => {
        const rate = (name, arg) => {
            ctx.started = [];
            pack.sfx(name, arg);
            return ctx.started[0].playbackRate.value;
        };

        expect(rate('win', { chain: 2, x: 3, lead: 1 })).toBeGreaterThan(rate('win', { chain: 0, x: 3, lead: 1 }));
        expect(rate('pop', { chain: 3, x: 3 })).toBeGreaterThan(rate('pop', { chain: 1, x: 3 }));
        expect(rate('scatter', 4)).toBeGreaterThan(rate('scatter', 3));
    });

    it('sends a swarm of bees for many winners, and plays the rest of the moments', () => {
        expect(plays('buzz', 3)).toEqual(['buzz', 'buzz', 'buzz']);
        for (const [name, cue] of [['flame', 'flame'], ['star', 'star'], ['stars', 'stars'], ['multiply', 'multiply'], ['retrigger', 'retrigger'],
            ['fsStart', 'fs-start'], ['fsEnd', 'fs-end'], ['tick', 'tick'], ['bigEnd', 'big-end'], ['click', 'click'], ['intro', 'intro'],
            ['spin', 'spin'], ['land', 'land']]) {
            expect(plays(name, 1)).toEqual([cue]);
        }
    });

    it("plays the recordings past the synth's compressor, through a clipper that is exact below -2 dBFS", () => {
        pack.sfx('win', { chain: 0, x: 3, lead: 1 });
        const shaper = ctx.started[0].dest.dest.dest.dest; // the take's gain → the bus → into the clipper → the shaper
        const curve = shaper.curve;
        const level = (i) => 1.5 * (i / 1024 - 1); // what curve point i stands for, at the speakers

        for (const i of [0.5, 0.75, -0.5, -0.79].map((v) => Math.round((v / 1.5 + 1) * 1024))) {
            expect(curve[i]).toBeCloseTo(level(i), 6);
        }
        expect(curve[2048]).toBeLessThan(1);
        expect(curve[2048]).toBeGreaterThan(0.95);
        expect(curve[0]).toBeCloseTo(-curve[2048], 6);
    });

    it("plays the day's music over the orchard, the night's in free spins", async () => {
        const background = pack.ambience();
        await settle();
        const loops = () => ctx.started.filter((n) => n.loop);

        expect(loops()).toHaveLength(2);
        background.intensity(1);
        expect(loops()).toHaveLength(3);
        background.stop();
        expect(loops().every((n) => n.stopped)).toBe(true);
    });
});

describe('a crash game with its recorded sound (Deep Dive)', () => {
    /** Jackpot Reef's manifest: the six effects (two bets), a loop per depth and the bed. */
    function crashManifest(songs) {
        const cues = {};
        for (const cue of ['tick', 'start', 'win', 'loss']) cues[cue] = [take(cue)];
        cues.bet = [take('bet'), take('bet-2')];
        cues.crash = [take('crash', { offset: 0.01, end: 0.9, peak: 0.2 })];
        for (const song of songs) cues[song] = [take(song, { loop: { start: 1, end: 9, fade: 0.5 } })];
        cues.bed = [take('bed', { loop: { start: 0, end: 8, fade: 2, curve: 'power' } })];
        return { cues };
    }

    beforeAll(async () => {
        await import('../../public/js/orange/sound-jackpot.js');
        await import('../../public/js/orange/sound-gothic.js');
    });

    beforeEach(() => {
        for (const song of ['music', 'music-0', 'music-1', 'music-2', 'music-3']) ctx.lengths[song] = 10;
    });

    it("plays each moment of the round, the crash with its boom on the picture's flash", async () => {
        const master = ctx.createGain();
        master.gain.value = 0; // muted when the pack is made: the clipper still works at the page's level
        const pack = window.OrangeSound.jackpot(ctx, master, { files: crashManifest(['music-0', 'music-1', 'music-2', 'music-3']), level: 0.35 });
        await settle();

        for (const cue of ['tick', 'start', 'win', 'loss']) {
            ctx.started = [];
            pack.sfx(cue);
            expect(played()).toEqual([cue]);
        }
        ctx.started = [];
        pack.sfx('bet');
        expect(played()[0]).toMatch(/^bet(-2)?$/);

        ctx.currentTime = 4;
        ctx.started = [];
        pack.sfx('crash');
        const [boom] = ctx.started;
        // Its loudest moment (0.2 s into the file) lands at 4.45 s, the implosion's full flash
        expect(boom.startAt + (0.2 - boom.offset)).toBeCloseTo(4.45);
        expect(synthesised()).toBe(0);

        const shaper = boom.dest.dest.dest.dest;
        expect(shaper.dest.gain.value).toBeCloseTo(1 / 0.35); // back out of the speakers' level
    });

    it("plays the band's loop for each depth, crossfading as the sub goes deeper", async () => {
        const pack = window.OrangeSound.jackpot(ctx, ctx.createGain(), { files: crashManifest(['music-0', 'music-1', 'music-2', 'music-3']), level: 0.35 });
        await settle();
        const background = pack.ambience();
        await settle();
        const songs = () => ctx.started.filter((n) => n.loop && n.buffer.length === 800);

        expect(songs()).toHaveLength(2); // the bed and the betting loop (both 8 s)
        for (const depth of [1, 2, 3, 0]) background.intensity(depth);
        expect(songs()).toHaveLength(6);
        expect(songs().filter((n) => !n.stopped)).toHaveLength(2);
        background.stop();
        expect(songs().every((n) => n.stopped)).toBe(true);
    });

    it('plays the Gothic waltz whatever the depth, and synthesises what has no recording', async () => {
        const pack = window.OrangeSound.gothic(ctx, ctx.createGain(), { files: crashManifest(['music']), level: 0.35 });
        await settle();
        const background = pack.ambience();
        await settle();
        const loops = () => ctx.started.filter((n) => n.loop);

        expect(loops()).toHaveLength(2);
        background.intensity(3);
        expect(loops()).toHaveLength(2);
        background.stop();

        ctx.started = [];
        pack.sfx('shot'); // not a Deep Dive moment: nothing recorded, nothing synthesised
        expect(played()).toEqual([]);
    });
});

describe('a crash game with fewer songs than heights (Lucky Duck)', () => {
    beforeAll(async () => {
        await import('../../public/js/orange/sound-marsh.js');
    });

    function duckManifest(songs) {
        const cues = {};
        for (const cue of ['tick', 'bet', 'start', 'win', 'loss', 'shot']) cues[cue] = [take(cue)];
        cues.crash = [take('crash', { offset: 0.08, end: 0.9, peak: 0.15 })];
        for (const song of songs) cues[song] = [take(song, { loop: { start: 1, end: 9, fade: 0.4 } })];
        cues.bed = [take('bed', { loop: { start: 0, end: 8, fade: 2, curve: 'power' } })];
        for (const song of songs) ctx.lengths[song] = 10;
        return { cues };
    }

    it('keeps its one loop playing at every height, without a crossfade', async () => {
        const pack = window.OrangeSound.marsh(ctx, ctx.createGain(), { files: duckManifest(['music-0']), level: 0.35 });
        await settle();
        const background = pack.ambience();
        await settle();
        const loops = () => ctx.started.filter((n) => n.loop);

        expect(loops()).toHaveLength(2);
        for (const height of [1, 2, 3, 0, 3]) background.intensity(height);
        expect(loops()).toHaveLength(2);
        expect(loops().some((n) => n.stopped)).toBe(false);
        expect(synthesised()).toBe(0);
    });

    it("moves to a height's own loop where there is one, and the one below where not", async () => {
        const pack = window.OrangeSound.marsh(ctx, ctx.createGain(), { files: duckManifest(['music-0', 'music-2']), level: 0.35 });
        await settle();
        const background = pack.ambience();
        await settle();
        const songs = () => ctx.started.filter((n) => n.loop).slice(1);

        background.intensity(1); // no music-1: music-0 plays on
        expect(songs()).toHaveLength(1);
        background.intensity(2);
        expect(songs()).toHaveLength(2);
        background.intensity(3); // no music-3: music-2 plays on
        expect(songs()).toHaveLength(2);
        expect(songs()[0].stopped).toBe(true);
        expect(songs()[1].stopped).toBeUndefined();
    });

    it("plays the fox's miss, and his hit with its boom when the shot lands", async () => {
        const pack = window.OrangeSound.marsh(ctx, ctx.createGain(), { files: duckManifest(['music-0']), level: 0.35 });
        await settle();

        ctx.started = [];
        pack.sfx('shot');
        expect(played()).toEqual(['shot']);

        ctx.currentTime = 2;
        ctx.started = [];
        pack.sfx('crash');
        const [hit] = ctx.started;
        expect(hit.startAt + (0.15 - hit.offset)).toBeCloseTo(2.18);
    });
});

describe('the Titan with his recorded sound (Stones of the Titan)', () => {
    beforeAll(async () => {
        await import('../../public/js/orange/sound-cosmos.js');
    });

    let pack;

    beforeEach(async () => {
        const m = tumbleManifest();
        m.cues.crush = [take('crush')];
        m.cues.eclipse = [take('eclipse', { offset: 0.02, end: 0.95, peak: 0.6 })];
        pack = window.OrangeSound.cosmos(ctx, ctx.createGain(), { files: m });
        await settle();
        ctx.started = [];
    });

    it('crushes the meteors harder for a bigger multiplier', () => {
        const level = (factor) => {
            ctx.started = [];
            pack.sfx('crush', factor);
            expect(played()).toEqual(['crush']);
            return ctx.started[0].dest.gain.value;
        };

        expect(level(10)).toBeGreaterThan(level(4));
        expect(level(50)).toBeGreaterThan(level(10));
        expect(synthesised()).toBe(0);
    });

    it('lands the eclipse when the moon covers the star', () => {
        ctx.currentTime = 7;
        pack.sfx('eclipse');
        const [eclipse] = ctx.started;

        expect(played()).toEqual(['eclipse']);
        expect(eclipse.startAt + (0.6 - eclipse.offset)).toBeCloseTo(8.4);
    });

    it('plays the shared slot moments from the same recordings as any tumble slot', () => {
        pack.sfx('win', { chain: 0, x: 7, lead: 1 });
        expect(played()).toEqual(['win-3', 'build']);
        ctx.started = [];
        pack.sfx('big', 'epic');
        expect(played()).toEqual(['big-epic']);
    });
});

describe('Trident of Poseidon with its recorded sound', () => {
    beforeAll(async () => {
        await import('../../public/js/orange/sound-tides.js');
    });

    it('plays the shared slot moments and its music from its recordings', async () => {
        const pack = window.OrangeSound.tides(ctx, ctx.createGain(), { files: tumbleManifest() });
        await settle();
        ctx.started = [];

        pack.sfx('win', { chain: 0, x: 12, lead: 1 });
        expect(played()).toEqual(['win-4', 'build']);
        ctx.started = [];
        pack.sfx('scatter', 2);
        expect(played()).toEqual(['scatter']);
        expect(synthesised()).toBe(0);

        const background = pack.ambience();
        await settle();
        expect(ctx.started.filter((n) => n.loop)).toHaveLength(2);
        background.intensity(1);
        expect(ctx.started.filter((n) => n.loop)).toHaveLength(3);
        background.stop();
    });
});
