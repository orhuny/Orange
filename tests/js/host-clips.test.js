import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createHostClips } from '../../public/js/orange/host-clips.js';

const clip = (name, extra = {}) => ({ src: `clips/${name}.webm`, x: -0.05, y: -0.1, w: 1.1, h: 1.2, secs: 3, loop: true, ...extra });

const THEME = {
    host: {
        idle: { src: 'host/idle.webp', clip: { ...clip('idle'), moves: { glance: clip('idle-glance'), laugh: clip('idle-laugh') } } },
        point: { src: 'host/point.webp', clip: { ...clip('point'), moves: { enter: clip('point-enter', { loop: false }), leave: clip('point-leave', { loop: false }) } } },
        waiting: { src: 'host/waiting.webp' },
    },
};

/** The page's host figures, as host-figs.blade.php lays them out: idle on show. */
function figures(theme) {
    document.body.innerHTML = `<div class="host">${Object.keys(theme.host).map((pose) => `<div class="host-fig${pose === 'idle' ? ' on' : ''}" data-pose="${pose}">`
        + '<div class="host-body"><img class="pose" alt=""></div></div>').join('')}</div>`;
}

const fig = (pose) => document.querySelector(`.host-fig[data-pose="${pose}"]`);
const videos = (pose) => [...fig(pose).querySelectorAll('video.clip')];

let played;
const saved = {};

beforeEach(() => {
    vi.useFakeTimers();
    played = [];
    for (const name of ['play', 'pause', 'load']) saved[name] = HTMLMediaElement.prototype[name];
    HTMLMediaElement.prototype.play = function play() {
        played.push(this);
        return Promise.resolve();
    };
    HTMLMediaElement.prototype.pause = function pause() {};
    HTMLMediaElement.prototype.load = function load() {};
    saved.rects = Element.prototype.getClientRects;
    Element.prototype.getClientRects = function getClientRects() { return [{ width: 1, height: 1 }]; }; // laid out on screen
    saved.context = HTMLCanvasElement.prototype.getContext;
    figures(THEME);
});

afterEach(() => {
    for (const name of ['play', 'pause', 'load']) HTMLMediaElement.prototype[name] = saved[name];
    Element.prototype.getClientRects = saved.rects;
    HTMLCanvasElement.prototype.getContext = saved.context;
    delete document.getAnimations;
    localStorage.clear();
    vi.useRealTimers();
    document.body.innerHTML = '';
    document.body.className = '';
});

function start({ reducedMotion = false, rand = () => 0.9 } = {}) {
    const clips = createHostClips({ theme: THEME, reducedMotion, rand, calm: () => true });
    clips.start();
    return clips;
}

/** A canvas that reads back the clip's corner as clear (alpha 0) or solid black. */
function corner(alpha) {
    HTMLCanvasElement.prototype.getContext = () => ({ drawImage() {}, getImageData: () => ({ data: [0, 0, 0, alpha] }) });
}

/** The page's animations, as document.getAnimations() lists them: an endless one in the scene (the
    host's hover), an endless one in the bar (the spin button turning) and one that ends (a win's). */
function animations() {
    document.body.insertAdjacentHTML('beforeend', '<footer class="bar"><button class="spin"></button></footer>');
    const one = (target, iterations) => ({ target, iterations, playState: 'running', effect: { target, getTiming: () => ({ iterations }) },
        pause() { this.playState = 'paused'; } });
    const list = { scene: one(document.querySelector('.host'), Infinity), bar: one(document.querySelector('.spin'), Infinity), win: one(fig('idle'), 1) };
    document.getAnimations = () => Object.values(list);
    return list;
}

/** Every clip reports its frames so far, three in ten of them dropped, more with each look. */
function dropping() {
    let looks = 0;
    for (const video of document.querySelectorAll('video.clip')) {
        video.getVideoPlaybackQuality = () => ({ totalVideoFrames: 100 * looks, droppedVideoFrames: 30 * looks });
    }
    return () => looks++;
}

describe('the host in motion', () => {
    it('keeps the stills with reduced motion', () => {
        start({ reducedMotion: true });
        expect(document.querySelectorAll('video').length).toBe(0);
    });

    it("lays each pose's clip over its still's box, with its gestures and its way in and out", () => {
        start();
        const [own, ...moves] = videos('idle');
        expect(own.className).toBe('clip now');
        expect(own.loop).toBe(false); // it has gestures: each loop ends, and a gesture may follow
        expect(own.muted).toBe(true);
        expect(own.preload).toBe('none');
        expect(parseFloat(own.style.width)).toBeCloseTo(110);
        expect(parseFloat(own.style.height)).toBeCloseTo(120);
        expect(moves.map((v) => v.dataset.move)).toEqual(['glance', 'laugh']);
        expect(moves.every((v) => v.className === 'clip')).toBe(true);
        // The win: its own clip loops (no gestures), its way in and out play once.
        const point = videos('point');
        expect(point.map((v) => v.dataset.move ?? '')).toEqual(['', 'enter', 'leave']);
        expect(point[0].loop).toBe(true);
        expect(videos('waiting')).toEqual([]);
    });

    it('plays only the clip of the pose on show', () => {
        start();
        expect(played).toEqual([videos('idle')[0]]);
    });

    it("keeps the stills where the browser can't show a clip's transparency", () => {
        corner(255); // drawn black
        start();
        const own = videos('idle')[0];
        own.dispatchEvent(new Event('playing'));
        expect(document.querySelectorAll('video').length).toBe(0);
        expect(fig('idle').classList.contains('live')).toBe(false);
    });

    it('hides the still once its clip plays see-through, and loads the other poses\' clips', () => {
        corner(0);
        start();
        videos('idle')[0].dispatchEvent(new Event('playing'));
        expect(fig('idle').classList.contains('live')).toBe(true);
        expect(videos('point').map((v) => v.preload)).toEqual(['auto', 'auto', 'auto']);
    });

    it("slips in a gesture that has loaded after a loop, and goes back to the pose's own clip after it", () => {
        corner(0);
        start({ rand: () => 0 });
        const [own] = videos('idle');
        own.dispatchEvent(new Event('playing'));
        const next = videos('idle').find((v) => v.dataset.move && v.preload === 'auto');
        expect(next).toBeDefined();
        Object.defineProperty(next, 'readyState', { value: 4 });
        own.dispatchEvent(new Event('ended'));
        expect(next.classList.contains('now')).toBe(true);
        expect(own.classList.contains('now')).toBe(false);
        expect(played.at(-1)).toBe(next);
        next.dispatchEvent(new Event('ended'));
        expect(own.classList.contains('now')).toBe(true);
        expect(played.at(-1)).toBe(own);
    });

    it("plays the pose's own clip again when the gesture hasn't loaded", () => {
        corner(0);
        start({ rand: () => 0 });
        const [own] = videos('idle');
        own.dispatchEvent(new Event('playing'));
        own.dispatchEvent(new Event('ended'));
        expect(own.classList.contains('now')).toBe(true);
        expect(played.at(-1)).toBe(own);
    });

    it('rests the scene when the clips drop frames, keeps the play moving, and remembers it for a day', () => {
        corner(0);
        const anims = animations();
        start();
        const look = dropping();
        videos('idle')[0].dispatchEvent(new Event('playing'));
        for (let i = 0; i < 2; i++) { // a first look (only from then on is the game known to be at rest), then one bad count
            look();
            vi.advanceTimersByTime(4000);
        }
        expect(document.body.classList.contains('lighter')).toBe(false);
        look();
        vi.advanceTimersByTime(4000); // the second bad count running
        expect(document.body.classList.contains('lighter')).toBe(true);
        expect(anims.scene.playState).toBe('paused');
        expect(anims.bar.playState).toBe('running'); // the spin button turns while it spins
        expect(anims.win.playState).toBe('running'); // it ends by itself
        expect(Number(localStorage.getItem('orange.lighter'))).toBeGreaterThan(Date.now() + 23 * 3600_000);
        expect(fig('idle').classList.contains('live')).toBe(true); // the clips play on
    });

    it('starts with the scene at rest on a device that dropped frames within the day', () => {
        localStorage.setItem('orange.lighter', String(Date.now() + 60_000));
        const anims = animations();
        start();
        expect(document.body.classList.contains('lighter')).toBe(true);
        expect(anims.scene.playState).toBe('paused');
    });

    it('starts with the scene moving once that day is over', () => {
        localStorage.setItem('orange.lighter', String(Date.now() - 1));
        const anims = animations();
        start();
        expect(document.body.classList.contains('lighter')).toBe(false);
        expect(anims.scene.playState).toBe('running');
    });
});
