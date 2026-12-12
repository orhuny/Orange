// The dive's scenery and HUD, in the page's main module (crash.blade.php): the sub's
        // descent past the reef and the trench walls, the bubbles and silt, the depth meter
        // and the pressure and hull gauges.
        const $pressArc = document.getElementById('pressureArc');
        const $pressVal = document.getElementById('pressureValue');
        const $hullFill = document.getElementById('hullFill');
        const $hullVal = document.getElementById('hullValue');
        const $pressNeedle = document.getElementById('pressureNeedle');
        const $hullLevel = document.getElementById('hullLevel');
        const $pressGauge = $pressArc.closest('.gauge');
        const $hullGauge = $hullFill.closest('.gauge');
        // The scenery and the readouts change every frame of a dive, so they are written only
        // where they changed: an unchanged write still costs the browser a style pass. (Only
        // this file writes these elements' styles and words.)
        const written = new WeakMap();
        function put($el, prop, value) {
            let seen = written.get($el);
            if (!seen) written.set($el, (seen = {}));
            if (seen[prop] === value) return;
            seen[prop] = value;
            if (prop.startsWith('--')) $el.style.setProperty(prop, value);
            else $el.style[prop] = value;
        }
        function say($el, text) {
            if ($el.textContent !== text) $el.textContent = text;
        }
        function mark($el, level) {
            if ($el.dataset.level !== level) $el.dataset.level = level;
        }
        // Pressure dial sweeps 270°; hull colour runs green (120°) → red (0°).
        function setGauges(norm, hull, pressLevel) {
            put($pressArc, 'strokeDasharray', (75 * norm).toFixed(1) + ' 100');
            put($pressNeedle, 'transform', 'rotate(' + (-135 + 270 * norm).toFixed(1) + 'deg)');
            mark($pressGauge, pressLevel);
            mark($hullGauge, hull <= 30 ? 'crit' : (hull <= 60 ? 'warn' : 'ok'));
            put($hullGauge, '--hull-c', 'hsl(' + Math.round(hull * 1.2) + ' 80% 50%)');
            put($hullLevel, 'transform', 'scaleY(' + (hull / 100) + ')');
            put($hullFill, 'width', hull + '%');
        }

        // Silt and rising bubbles, drawn on two canvases: one behind the sea life, one in front
        // of the sub. They used to be ~300 elements, each on its own CSS animation, which made
        // the browser recompute styles every frame: more than a kiosk could keep up with while
        // the sub dives. Bubbles rise in depth layers, for parallax: `layer` is a bubble's
        // depth (far < 1 < near) and scales both its speed and its sideways drift, so far ones
        // crawl and near ones rush past. The stage (#stage's classes) sets how fast the water
        // rises and how far it slides left: while diving it streams to the upper left (the sub
        // moving forward-right), eased over 2 s so no bubble jumps onto a new path. Fewer on
        // phones. Every player sees the same dive (a device's reduced-motion setting doesn't
        // change it: the dive is the game).
        (() => {
            const $back = document.querySelector('.water-life.back');
            const $front = document.querySelector('.water-life.near');
            const $stage = document.getElementById('stage');
            if (!$back || !$front || !$stage) return;
            const fewer = window.matchMedia('(max-width: 600px)').matches ? 0.6 : 1;
            const rand = (min, max) => min + Math.random() * (max - min);

            // Each kind's look: its gradients, inner rim and outer glow (CSS px), and how opaque
            // it gets at its brightest. Gradients are circles of `R` × the bubble's size about
            // (x, y) (fractions of it); a stop's transparent end keeps its colour, so it fades
            // without going grey.
            const centred = Math.SQRT1_2, corner = (x, y) => Math.hypot(1 - x, 1 - y); // to the furthest corner
            const LOOKS = {
                main: {
                    peak: 0.85,
                    layers: [{ x: 0.32, y: 0.30, R: corner(0.32, 0.30), stops: [[0, '255,255,255,0.85'], [0.35, '186,230,253,0.45'], [0.70, '14,165,233,0.15'], [1, '14,165,233,0']] }],
                    rim: [4, 'rgba(255,255,255,0.4)'],
                },
                far: {
                    peak: 0.5,
                    layers: [{ x: 0.5, y: 0.5, R: centred, stops: [[0, '220,240,255,0.75'], [0.45, '186,230,253,0.25'], [0.72, '186,230,253,0']] }],
                },
                near: {
                    peak: 0.8,
                    layers: [
                        { x: 0.5, y: 0.5, R: centred, stops: [[0, '186,230,253,0.06'], [0.58, '186,230,253,0.06'], [0.68, '224,242,254,0.35'], [0.71, '224,242,254,0']] },
                        { x: 0.32, y: 0.28, R: corner(0.32, 0.28), stops: [[0, '255,255,255,0.85'], [0.07, '255,255,255,0.85'], [0.16, '255,255,255,0']] },
                    ],
                    rim: [14, 'rgba(255,255,255,0.3)'],
                    glow: [10, 'rgba(186,230,253,0.25)'],
                },
            };
            const GROW = 1.15; // a bubble's size at the top, where it is biggest

            // Each bubble is drawn from a picture of it made once per kind and size (whole px),
            // at the canvas's resolution and its biggest size, so it is only ever shrunk.
            let res = 1;
            const sprites = new Map();
            function sprite(kind, size) {
                const key = kind + ':' + size;
                let s = sprites.get(key);
                if (s) return s;
                const look = LOOKS[kind];
                const pad = look.glow ? look.glow[0] * 1.5 : 1;
                const k = res * GROW;
                const c = document.createElement('canvas');
                c.width = c.height = Math.ceil((size + 2 * pad) * k);
                const ctx = c.getContext('2d');
                ctx.scale(k, k);
                ctx.translate(pad, pad);
                const r = size / 2;
                const circle = () => { ctx.beginPath(); ctx.arc(r, r, r, 0, Math.PI * 2); };
                // Shadows aren't scaled with the drawing: their blur is in canvas px. CSS's blur
                // radius and canvas's shadowBlur are both twice the blur's sigma.
                if (look.glow) { // outside the bubble only
                    ctx.save();
                    ctx.beginPath();
                    ctx.rect(-pad, -pad, size + 2 * pad, size + 2 * pad);
                    ctx.moveTo(size, r);
                    ctx.arc(r, r, r, 0, Math.PI * 2);
                    ctx.clip('evenodd');
                    ctx.shadowColor = look.glow[1];
                    ctx.shadowBlur = look.glow[0] * k;
                    circle();
                    ctx.fill();
                    ctx.restore();
                }
                for (const layer of look.layers) {
                    const g = ctx.createRadialGradient(layer.x * size, layer.y * size, 0, layer.x * size, layer.y * size, layer.R * size);
                    for (const [at, rgba] of layer.stops) g.addColorStop(at, `rgba(${rgba})`);
                    ctx.fillStyle = g;
                    circle();
                    ctx.fill();
                }
                if (look.rim) { // inside the bubble only: the shadow of everything around it
                    const [blur, colour] = look.rim;
                    const m = size + 3 * blur;
                    ctx.save();
                    circle();
                    ctx.clip();
                    ctx.beginPath();
                    ctx.rect(-m, -m, size + 2 * m, size + 2 * m);
                    ctx.moveTo(size, r);
                    ctx.arc(r, r, r, 0, Math.PI * 2);
                    ctx.shadowColor = colour;
                    ctx.shadowBlur = blur * k;
                    ctx.fill('evenodd');
                    ctx.restore();
                }
                s = { c, pad };
                sprites.set(key, s);
                return s;
            }
            // Silt: a 3 px speck in the skin's colour (--silt).
            let silt = null;
            function siltSprite() {
                if (silt) return silt;
                const c = document.createElement('canvas');
                c.width = c.height = Math.ceil(3 * res) + 2;
                const ctx = c.getContext('2d');
                ctx.scale(res, res);
                ctx.fillStyle = getComputedStyle($back).getPropertyValue('--silt').trim() || 'rgba(255,255,255,0.7)';
                ctx.beginPath();
                ctx.arc(1 / res + 1.5, 1 / res + 1.5, 1.5, 0, Math.PI * 2);
                ctx.fill();
                silt = c;
                return silt;
            }
            new MutationObserver(() => { silt = null; })
                .observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });

            // A field of bubbles across a band reaching offscreen right (wider for faster
            // layers), so the leftward drift while diving keeps the screen full; without it
            // the right side empties as soon as the sub moves. `base` is a bubble's own time
            // to rise, in seconds; `at` how far up it is (0..1).
            function field(kind, count, { min, max, layer, band }) {
                return Array.from({ length: Math.round(count) }, () => {
                    const size = rand(min, max);
                    return { kind, size, px: Math.max(1, Math.round(size)), left: rand(-10, band - 10), layer, base: rand(6, 16), at: Math.random() };
                });
            }
            const main = field('main', 64, { min: 4, max: 18, layer: 1, band: 150 });
            const farOff = field('far', 90 * fewer, { min: 2, max: 6, layer: 0.45, band: 150 });
            const dive = field('main', 90 * fewer, { min: 3, max: 14, layer: 1.2, band: 230 });
            const near = field('near', 18 * fewer, { min: 24, max: 56, layer: 2, band: 300 });
            // Silt drifts up on its own clock (8 to 22 s), sliding left like the bubbles.
            const specks = Array.from({ length: 50 }, () => ({ left: rand(-5, 125), time: rand(8, 22), at: Math.random() }));

            // Eased values: how fast the bubbles rise (a divisor of their time), how far they
            // and the silt slide left (px plus vw, as the stage sets them), and how visible the
            // dive's own bubbles are.
            const easeOut = (x) => 1 - (1 - x) * (1 - x);
            const ease = (x) => x * x * (3 - 2 * x);
            const eased = (value, secs, curve) => ({ from: value, to: value, t0: 0, secs, curve });
            const now = (e, t) => e.from + (e.to - e.from) * e.curve(Math.min(1, (t - e.t0) / (e.secs * 1000)));
            const aim = (e, to, t) => { if (e.to !== to) { e.from = now(e, t); e.to = to; e.t0 = t; } };
            const speed = eased(1, 2, easeOut);
            const driftPx = eased(-15, 2, easeOut), driftVw = eased(0, 2, easeOut);
            const siltPx = eased(40, 2, easeOut), siltVw = eased(0, 2, easeOut);
            const diving = eased(0, 1.2, ease);
            // Per stage, the deepest it is in: [speed, drift px, drift vw, silt px, silt vw].
            const STAGES = [
                ['critical', [0.10, 0, -100, 0, -110]],
                ['abyss', [0.15, 0, -85, 0, -90]],
                ['deep', [0.22, 0, -70, 0, -70]],
                ['running', [0.35, 0, -55, 0, -50]],
                ['betting', [1.3, -25, 0, 40, 0]],
                ['waiting', [1.7, -15, 0, 40, 0]],
            ];
            let stageSeen = null;
            function follow(t) {
                if ($stage.className === stageSeen) return;
                // The first stage is where the water starts, not something it eases into.
                const at = stageSeen === null ? -1e9 : t;
                stageSeen = $stage.className;
                const [, v] = STAGES.find(([name]) => $stage.classList.contains(name)) ?? [null, [1, -15, 0, 40, 0]];
                aim(speed, v[0], at); aim(driftPx, v[1], at); aim(driftVw, v[2], at); aim(siltPx, v[3], at); aim(siltVw, v[4], at);
                aim(diving, v[2] < 0 ? 1 : 0, at);
            }

            const ctxBack = $back.getContext('2d');
            const ctxFront = $front.getContext('2d');
            let W = 0, H = 0;
            function fit() {
                // At the screen's own resolution, up to 2×. Not more where the page is drawn
                // bigger than its CSS px (the kiosk's 540 px game scaled up 2×): the bubbles
                // are soft, so they look the same, and a canvas 4× the size costs a slow
                // machine a frame's worth of copying.
                res = Math.min(2, window.devicePixelRatio || 1);
                sprites.clear();
                silt = null;
                for (const $c of [$back, $front]) {
                    $c.width = Math.round(($c.clientWidth || window.innerWidth) * res);
                    $c.height = Math.round(($c.clientHeight || window.innerHeight) * res);
                }
                W = window.innerWidth;
                H = window.innerHeight;
            }
            fit();
            window.addEventListener('resize', fit);

            // Up the screen from 110vh to -10vh; drifting by `drift` px on the way; 0.6× its
            // size at the bottom, full size halfway, 1.15× at the top; fading in over the first
            // 8% to its peak and out over the last 8% (from 82% of it).
            function bubbles(ctx, list, drift, rise, alpha) {
                for (const b of list) {
                    b.at = (b.at + rise * b.layer / b.base) % 1;
                    const p = b.at;
                    const look = LOOKS[b.kind];
                    const o = p < 0.08 ? p / 0.08 : p < 0.92 ? 1 - 0.18 * (p - 0.08) / 0.84 : 0.82 * (1 - p) / 0.08;
                    if (o <= 0) continue;
                    const scale = p < 0.5 ? 0.6 + 0.8 * p : 1 + 0.3 * (p - 0.5);
                    const cx = b.left * W / 100 + b.size / 2 + drift * b.layer * p;
                    const cy = b.size / 2 + H * (1.1 - 1.2 * p);
                    const d = b.size * scale, half = d / 2;
                    if (cx + half < -20 || cx - half > W + 20 || cy + half < -20 || cy - half > H + 20) continue;
                    const s = sprite(b.kind, b.px);
                    const pad = s.pad * d / b.px;
                    ctx.globalAlpha = look.peak * o * alpha;
                    ctx.drawImage(s.c, cx - half - pad, cy - half - pad, d + 2 * pad, d + 2 * pad);
                }
            }

            let last = performance.now();
            let frontDrawn = false;
            $front.style.visibility = 'hidden';
            function frame(t) {
                requestAnimationFrame(frame);
                const dt = Math.min(0.1, Math.max(0, (t - last) / 1000));
                last = t;
                follow(t);
                const rise = dt / now(speed, t); // seconds of a 1× rise this frame
                const drift = now(driftPx, t) + now(driftVw, t) * W / 100;
                const siltDrift = now(siltPx, t) + now(siltVw, t) * W / 100;
                const shown = now(diving, t);

                ctxBack.setTransform(1, 0, 0, 1, 0, 0);
                ctxBack.clearRect(0, 0, $back.width, $back.height);
                ctxBack.setTransform(res, 0, 0, res, 0, 0);
                const speck = siltSprite(), sp = speck.width / res;
                for (const s of specks) {
                    s.at = (s.at + dt / s.time) % 1;
                    const p = s.at;
                    ctxBack.globalAlpha = 0.8 * (p < 0.1 ? p / 0.1 : p > 0.9 ? (1 - p) / 0.1 : 1);
                    ctxBack.drawImage(speck, s.left * W / 100 + siltDrift * p - 1 / res, H * (1.1 - 1.2 * p) - 1 / res, sp, sp);
                }
                bubbles(ctxBack, farOff, drift, rise, 1);
                bubbles(ctxBack, main, drift, rise, 1);
                if (shown > 0) bubbles(ctxBack, dive, drift, rise, shown);
                else for (const b of dive) b.at = (b.at + rise * b.layer / b.base) % 1;

                // The near ones, in front of the sub: only while diving. Between dives their
                // canvas is hidden, so the screen isn't composited with an empty layer.
                if (shown > 0 || frontDrawn) {
                    ctxFront.setTransform(1, 0, 0, 1, 0, 0);
                    ctxFront.clearRect(0, 0, $front.width, $front.height);
                    if (frontDrawn !== shown > 0) $front.style.visibility = shown > 0 ? '' : 'hidden';
                    frontDrawn = shown > 0;
                }
                if (shown > 0) {
                    ctxFront.setTransform(res, 0, 0, res, 0, 0);
                    bubbles(ctxFront, near, drift, rise, shown);
                } else for (const b of near) b.at = (b.at + rise * b.layer / b.base) % 1;
            }
            requestAnimationFrame(frame);
        })();

        // Dive progress 0..1 on a log scale up to config('crash.depth_max_multiplier'),
        // so depth, pressure and hull keep moving on any realistic round instead of
        // maxing out early. With 1000x: 2x ≈ 1.1 km, 10x ≈ 3.7 km, 100x ≈ 7.3 km.
        const DIVE_MAX_X = @json((float) config('crash.depth_max_multiplier', 1000));
        const diveProgress = (m) => Math.min(1, Math.max(0, Math.log(m) / Math.log(DIVE_MAX_X)));
        const $depthMeter = document.getElementById('depth-meter');
        const $backdrop = document.querySelector('.backdrop');
        const $seabedFog = document.querySelector('.seabed-fog');
        const $walls = document.querySelector('.walls');
        const $depthVal = document.getElementById('depth-value');
        const $depthZone = document.getElementById('depth-zone');
        const MAX_DEPTH_M = 10994;
        // How far the camera has descended, in % of the screen height, at multiplier m.
        // Distance grows with m - 1, so the speed grows with the multiplier itself (it
        // rises by e^(g·t)): ~11%/s at 1x, ~21 at 2x, ~42 at 4x. From DESCENT_CAP_X on
        // the speed holds (~74%/s) so the looping walls never strobe.
        const DESCENT_PER_X = 176;
        const DESCENT_CAP_X = 7;
        function descent(m) {
            const x = Math.max(1, m);
            if (x <= DESCENT_CAP_X) return DESCENT_PER_X * (x - 1);
            return DESCENT_PER_X * (DESCENT_CAP_X - 1 + DESCENT_CAP_X * Math.log(x / DESCENT_CAP_X));
        }

        // Moves the backdrop and the trench walls to the descent at multiplier m: the
        // walls fall by it, the reef (further away) by 80% of it until it has left the
        // screen; the walls hang from the reef's lower edge and scroll inside that.
        const $scene = document.querySelector('.scene');
        const $wallStrips = [...document.querySelectorAll('.wall b')];
        let tileHeights = null; // px per repeat of each strip's art
        function tiles() {
            tileHeights ??= $wallStrips.map((b) => b.clientWidth * (parseFloat(getComputedStyle(b.parentNode).getPropertyValue('--tile-ratio')) || 0));
            return tileHeights;
        }
        window.addEventListener('resize', () => { tileHeights = null; });
        new MutationObserver(() => { tileHeights = null; })
            .observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
        // The jellyfish hang in the water, so the sub passes them: they rise with the
        // descent (a little slower than the walls, being further off) and, once above
        // the screen, come round again from below it, out of sight. `translate`, so
        // their bob (the float animation, on `transform`) carries on.
        const $jellies = [...document.querySelectorAll('.jelly')];
        const JELLY_PARALLAX = 0.9;
        const JELLY_WRAP_MARGIN = 140; // px beyond each edge, more than a jelly is tall
        let sceneHeight = 0; // kept: reading it after a write would make the browser lay the page out
        window.addEventListener('resize', () => { sceneHeight = 0; });
        function setScenery(m) {
            sceneHeight ||= $scene?.clientHeight || window.innerHeight;
            const h = sceneHeight;
            const fall = descent(m) / 100 * h;
            // The sub's place, read before anything is written this frame: read after, it would
            // make the browser work out the page's styles and layout twice every frame. Between
            // rounds (m = 1) the mines stay where they were and fade out.
            const hull = m > 1 && minesShown() ? hullNow() : null;
            const rise = Math.min(1.25 * h, fall * 0.8);
            const lift = `translate3d(0, ${(-rise).toFixed(2)}px, 0)`;
            if ($backdrop) put($backdrop, 'transform', lift);
            // The floor sinks into the water as soon as the reef starts rising, all the
            // way by the time it has risen an eighth of the screen.
            const sunk = Math.min(1, rise / (0.125 * h)).toFixed(3);
            if ($seabedFog) put($seabedFog, 'opacity', sunk);
            if ($walls) put($walls, '--walls-in', sunk); // where the cliffs reach into the painting
            if ($walls) put($walls, 'transform', lift);
            tiles().forEach((tile, i) => {
                const y = tile > 0 ? (fall - rise) % tile : 0;
                put($wallStrips[i], 'transform', `translate3d(0, ${(-y).toFixed(2)}px, 0)`);
            });
            const span = h + 2 * JELLY_WRAP_MARGIN;
            for (const $j of $jellies) {
                const home = parseFloat($j.style.top) / 100 * h; // its place at the surface
                const y = ((home - fall * JELLY_PARALLAX + JELLY_WRAP_MARGIN) % span + span) % span - JELLY_WRAP_MARGIN;
                put($j, 'translate', `0 ${(y - home).toFixed(2)}px`);
            }
            if (hull) placeMines(fall, h, hull);
        }

        // Sea mines (illustrated skins; styles-mines.blade.php draws them). The sub dives through
        // a minefield: one mine after another rises at it out of the deep, on a course that
        // nearly hits it, and passes a hair from the nose or the tail, in turn. As one closes in
        // its lamp blinks faster and a warning sounds: any of them could be the one. When the
        // round crashes, the nearest one is: it snaps its chain and hits.
        // Mine k reaches the sub when the dive is mineDepth(k) screens down: on the round's own
        // clock, so every player sees the same mines pass the same way. They come more often as
        // the dive speeds up (the gaps grow a little, but the sub falls faster still).
        const $sub = document.querySelector('.sub-wrap');
        const $tilted = [...$sub.querySelectorAll('.sub-svg')];
        const $moored = [...document.querySelectorAll('.mine-moored')];
        const $strike = document.querySelector('.mine-strike');
        const $diveStage = $scene.closest('.stage'); // the page's #stage: the shockwave and debris read the blast's place there too
        // Each skin's hull, with its propeller and fins, as an ellipse in the sub's picture (its
        // viewBox, 240 x 130 units). The picture tilts about 50% 55% of its box.
        const HULLS = {
            jackpot: { x: 120, y: 64, rx: 106, ry: 40 },
            burton: { x: 112, y: 66, rx: 115, ry: 40 },
        };
        const PIVOT = [0.5, 0.55];
        const VIEWBOX_W = 240;
        const depths = [0.3]; // screens down; gaps of 0.75 screens, growing to 1.5
        function mineDepth(k) {
            while (depths.length <= k) depths.push(depths[depths.length - 1] + Math.min(1.5, 0.75 + 0.06 * (depths.length - 1)));
            return depths[k];
        }
        // Fixed per mine, so it is the same for everyone: 0..1.
        const mineHash = (k, salt) => { const v = Math.sin(k * 12.9898 + salt * 78.233) * 43758.5453; return v - Math.floor(v); };

        /** Where the sub is and how its hull lies, in the scene's px (its shake left out). */
        function hullNow() {
            const hull = HULLS[document.documentElement.dataset.theme] ?? HULLS.jackpot;
            const shift = new DOMMatrixReadOnly(getComputedStyle($sub).transform); // its centring and lift
            const w = $sub.offsetWidth, hgt = $sub.offsetHeight;
            const tiltShown = getComputedStyle($tilted[0]).transform;
            const tm = tiltShown && tiltShown !== 'none' ? new DOMMatrixReadOnly(tiltShown) : new DOMMatrixReadOnly();
            const tilt = Math.atan2(tm.b, tm.a);
            const k = w / VIEWBOX_W;
            const pivot = [$sub.offsetLeft + shift.e + w * PIVOT[0], $sub.offsetTop + shift.f + hgt * PIVOT[1]];
            const cos = Math.cos(tilt), sin = Math.sin(tilt);
            const toScene = (ux, uy) => {
                const lx = ux * k - w * PIVOT[0], ly = uy * k - hgt * PIVOT[1];
                return [pivot[0] + lx * cos - ly * sin, pivot[1] + lx * sin + ly * cos];
            };
            // The hull's furthest points right and left, where a passing mine comes closest.
            const t = Math.atan2(-hull.ry * sin, hull.rx * cos);
            const side = (s) => toScene(hull.x + s * hull.rx * Math.cos(t), hull.y + s * hull.ry * Math.sin(t));
            return { hull, tilt, k, toScene, centre: toScene(hull.x, hull.y), nose: side(1), tail: side(-1) };
        }

        let mineFirst = 0;  // the first mine not yet gone above the screen, chain and all
        let mineShown = []; // this frame's mines: { k, $el, x, y, dy }
        const mineWarned = new Set();
        // Whether the skin has mines, and their size: kept per skin and screen size, so the
        // frame reads only what moves.
        let mineLook = null;
        const forgetMineLook = () => { mineLook = null; };
        window.addEventListener('resize', forgetMineLook);
        new MutationObserver(forgetMineLook).observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
        function mineSizes() {
            mineLook ??= {
                shown: getComputedStyle($moored[0].closest('.mines')).display !== 'none',
                w: $moored[0].offsetWidth,
                mh: $moored[0].querySelector('.mine').offsetHeight,
                body: parseFloat(getComputedStyle($moored[0]).getPropertyValue('--mine-body')) || 0.45,
            };
            return mineLook;
        }
        const minesShown = () => mineSizes().shown;
        function placeMines(fall, h, g) {
            const { w, mh, body } = mineSizes();
            const chain = 1.15 * window.innerHeight;
            const reach = 0.45 * h; // how far above and below the sub a mine's course bends in and out
            const shown = new Map();
            const first = mineFirst;
            for (let k = first; k < first + 2 * $moored.length; k++) { // never more in view than places
                const side = k % 2 === 0 ? 1 : -1; // the nose first, then the tail, in turn
                const at = side > 0 ? g.nose : g.tail;
                const dy = mineDepth(k) * h - fall; // how far below the sub it still is
                const y = at[1] + dy;
                if (y - mh * body > h + 20) break; // still under the screen
                if (y + mh * (1 - body) + chain < 0) { mineFirst = k + 1; continue; }
                // It misses by 3 to 18 px at the closest, on a course that bends in and out again.
                const miss = 3 + 15 * mineHash(k, 1);
                const swing = 50 + 60 * mineHash(k, 2);
                const u = (dy / reach) ** 2;
                const x = at[0] + side * (w * 0.49 + miss + swing * u / (1 + 0.5 * u));
                shown.set(k % $moored.length, { k, x, y, dy });
            }
            mineShown = [];
            $moored.forEach(($el, slot) => {
                const mine = shown.get(slot);
                if (!mine) {
                    $el.classList.toggle('on', false);
                    return;
                }
                if ($el.dataset.k !== String(mine.k)) {
                    $el.dataset.k = String(mine.k);
                    $el.classList.remove('struck', 'near', 'close');
                }
                $el.classList.toggle('on', true);
                put($el, 'translate', `${(mine.x - w / 2).toFixed(1)}px ${(mine.y - mh * body).toFixed(1)}px`);
                const near = Math.abs(mine.dy) < 0.3 * h;
                $el.classList.toggle('near', near);
                $el.classList.toggle('close', Math.abs(mine.dy) < Math.max(70, 0.08 * h));
                // The warning, once, as it comes within range from below.
                if (near && mine.dy > 0 && !mineWarned.has(mine.k)) {
                    mineWarned.add(mine.k);
                    try { audio.sfx('mine'); } catch (_) { /* the page's sound isn't set up yet */ }
                }
                mineShown.push({ ...mine, $el });
            });
        }

        /**
         * The crash: a mine hits the hull, touching it at --hit-at; its blast's flash comes at
         * --boom-at (styles-mines.blade.php plays it). The sub stays where it is hit: its place
         * and tilt are held (the crash's own classes would carry on moving it). The mine is the
         * nearest one passing, which snaps its chain and lunges at the hull; with none near, one
         * darts in from a side (any but below, where the bet bar is).
         */
        // The blast's and the torn hull's flipbooks are big pictures (12 and 18 MB decoded): left
        // to the crash, decoding them held up the explosion's first frames on a slow kiosk. They
        // are decoded ahead instead, while the page is quiet: once it has loaded, when the skin
        // changes and before each round (a decoded picture can be let go in between).
        const flipbooks = new Map(); // url → its Image, kept so its decoded picture is shared
        function decodeFlipbooks() {
            for (const $el of document.querySelectorAll('.mine-blast span, .sub-boom span')) {
                if (getComputedStyle($el.parentElement).display === 'none') continue; // not in this skin
                const url = /url\("?([^")]+)"?\)/.exec(getComputedStyle($el).backgroundImage)?.[1];
                if (!url) continue;
                if (!flipbooks.has(url)) { const img = new Image(); img.src = url; flipbooks.set(url, img); }
                flipbooks.get(url).decode().catch(() => {});
            }
        }
        const whenQuiet = (fn) => (window.requestIdleCallback ? requestIdleCallback(fn, { timeout: 3000 }) : setTimeout(fn, 500));
        whenQuiet(decodeFlipbooks);
        new MutationObserver(() => whenQuiet(decodeFlipbooks)).observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });

        function strike() {
            if (getComputedStyle($strike).display === 'none') return; // a skin without mines
            $sub.style.top = getComputedStyle($sub).top;
            for (const $t of $tilted) $t.style.transform = getComputedStyle($t).transform;

            const g = hullNow();
            const W = $scene.offsetWidth, H = $scene.offsetHeight;
            const r = ($strike.querySelector('.mine')?.offsetWidth || 84) / 2;
            const near = mineShown
                .filter((mine) => mine.dy > -0.25 * H && mine.dy < 0.6 * H)
                .sort((a, b) => Math.abs(a.dy) - Math.abs(b.dy))[0];

            // The side it comes from, as a screen angle (y down), and the hull's point facing it
            // (where the ellipse's normal points that way).
            const from = near
                ? Math.atan2(near.y - g.centre[1], near.x - g.centre[0])
                : (125 + Math.random() * 290) * Math.PI / 180;
            const local = from - g.tilt;
            const t = Math.atan2(g.hull.ry * Math.sin(local), g.hull.rx * Math.cos(local));
            const hit = g.toScene(g.hull.x + g.hull.rx * Math.cos(t), g.hull.y + g.hull.ry * Math.sin(t));
            const dir = [Math.cos(from), Math.sin(from)];
            const to = [hit[0] + dir[0] * r * 0.8, hit[1] + dir[1] * r * 0.8];

            let start;
            if (near) {
                near.$el.classList.add('struck'); // its chain stays, snapped, till the blast
                start = [near.x, near.y];
            } else {
                const exits = [dir[0] > 0 ? (W - to[0]) / dir[0] : dir[0] < 0 ? -to[0] / dir[0] : Infinity,
                               dir[1] > 0 ? (H - to[1]) / dir[1] : dir[1] < 0 ? -to[1] / dir[1] : Infinity];
                const run = Math.max(0, Math.min(...exits)) + r * 2;
                start = [to[0] + dir[0] * run, to[1] + dir[1] * run];
            }
            // The blast is centred a little inside the hull.
            const inset = g.hull.ry * g.k * 0.25;
            const blast = [hit[0] - dir[0] * inset, hit[1] - dir[1] * inset];
            const px = (v) => `${v.toFixed(1)}px`;
            $diveStage.style.setProperty('--dart-from', `${px(start[0])} ${px(start[1])}`);
            $diveStage.style.setProperty('--dart-to', `${px(to[0])} ${px(to[1])}`);
            $diveStage.style.setProperty('--dart-spin', near ? '0deg' : `${(Math.random() < 0.5 ? -1 : 1) * (20 + Math.random() * 25)}deg`);
            $diveStage.style.setProperty('--blast-x', px(blast[0]));
            $diveStage.style.setProperty('--blast-y', px(blast[1]));
        }
        function resetMines() {
            $sub.style.top = '';
            for (const $t of $tilted) $t.style.transform = '';
            mineFirst = 0;
            mineShown = [];
            mineWarned.clear();
            for (const $el of $moored) $el.classList.remove('near', 'close');
        }

        const depthFmt = new Intl.NumberFormat('en-US');
        function setDepth(m) {
            const p = diveProgress(m);
            const metres = Math.round(p * MAX_DEPTH_M);
            put($depthMeter, '--p', p.toFixed(3));
            say($depthVal, depthFmt.format(metres) + ' m');
            say($depthZone, metres === 0 ? __('SURFACE')
                : metres < 200 ? __('SUNLIGHT ZONE')
                : metres < 1000 ? __('TWILIGHT ZONE')
                : metres < 4000 ? __('MIDNIGHT ZONE')
                : metres < 6000 ? __('ABYSSAL ZONE')
                : __('HADAL ZONE'));
        }

        const scene = {
            // Every animation frame of a round, at its multiplier.
            frame: setScenery,
            // With each multiplier the readout shows.
            update(m) {
                setDepth(m);
                // Same dive progress as the depth meter: ~1 bar per 10 m of water.
                const norm = diveProgress(m);
                const pressure = Math.round(1 + norm * MAX_DEPTH_M / 10);
                const hull = Math.max(0, Math.round(100 - norm * 100));
                say($pressVal, String(pressure));
                say($hullVal, String(hull));
                setGauges(norm, hull, m >= 8 ? 'crit' : (m >= 3 ? 'warn' : 'ok'));
            },
            crashed(point) {
                setDepth(point);
                strike();
            },
            reset() {
                resetMines();
                whenQuiet(decodeFlipbooks);
                setScenery(1); // glides back up to the surface
                setDepth(1);
                say($pressVal, '0');
                say($hullVal, '100');
                setGauges(0, 100, 'ok');
            },
        };
        @include('crash.scenes.dive.trench')
