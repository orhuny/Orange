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
        // Pressure dial sweeps 270°; hull colour runs green (120°) → red (0°).
        function setGauges(norm, hull, pressLevel) {
            $pressArc.style.strokeDasharray = (75 * norm).toFixed(2) + ' 100';
            $pressNeedle.style.transform = 'rotate(' + (-135 + 270 * norm).toFixed(1) + 'deg)';
            $pressGauge.dataset.level = pressLevel;
            $hullGauge.dataset.level = hull <= 30 ? 'crit' : (hull <= 60 ? 'warn' : 'ok');
            $hullGauge.style.setProperty('--hull-c', 'hsl(' + Math.round(hull * 1.2) + ' 80% 50%)');
            $hullLevel.style.transform = 'scaleY(' + (hull / 100) + ')';
            $hullFill.style.width = hull + '%';
        }

        // Rising bubbles in depth layers, for parallax. --base is a bubble's own
        // speed and --layer its depth (see .bubble): far ones crawl, near ones
        // rush past. The parent stage class drives --speed / --drift-x, so all
        // layers speed up together in deeper dive states without resetting a
        // bubble. Fewer on phones. Every player sees the same dive (a device's
        // reduced-motion setting doesn't change it: the dive is the game).
        const fewer = window.matchMedia('(max-width: 600px)').matches ? 0.6 : 1;
        function spawnBubbles(id, count, { min, max, layer, band }) {
            const host = document.getElementById(id);
            for (let i = 0; i < count; i++) {
                const b = document.createElement('div');
                b.className = 'bubble';
                const size = min + Math.random() * (max - min);
                b.style.width = b.style.height = size + 'px';
                // Spawn across a band reaching offscreen right (wider for faster
                // layers) so the leftward dive drift keeps the screen populated;
                // without this the right side empties as soon as the sub moves.
                b.style.left = (-10 + Math.random() * band) + 'vw';
                b.style.setProperty('--layer', layer);
                b.style.setProperty('--base', (6 + Math.random() * 10) + 's');
                b.style.animationDelay = (-Math.random() * 12) + 's';
                host.appendChild(b);
            }
        }
        spawnBubbles('bubbles', 64, { min: 4, max: 18, layer: 1, band: 150 });
        spawnBubbles('bubbles-far', Math.round(90 * fewer), { min: 2, max: 6, layer: 0.45, band: 150 });
        spawnBubbles('bubbles-dive', Math.round(90 * fewer), { min: 3, max: 14, layer: 1.2, band: 230 });
        spawnBubbles('bubbles-near', Math.round(18 * fewer), { min: 24, max: 56, layer: 2, band: 300 });

        // ambient silt particles. Spawn slightly past the right edge so the
        // strong leftward drift during dive keeps the visible area populated
        // instead of emptying out as everything streams toward upper-left.
        const particleHost = document.getElementById('particles');
        for (let i = 0; i < 50; i++) {
            const p = document.createElement('div');
            p.className = 'particle';
            p.style.left = (-5 + Math.random() * 130) + 'vw';
            p.style.animationDuration = (8 + Math.random() * 14) + 's';
            p.style.animationDelay = (-Math.random() * 16) + 's';
            p.style.opacity = (0.3 + Math.random() * 0.5);
            particleHost.appendChild(p);
        }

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
        function setScenery(m) {
            const h = $scene?.clientHeight || window.innerHeight;
            const fall = descent(m) / 100 * h;
            const rise = Math.min(1.25 * h, fall * 0.8);
            const lift = `translate3d(0, ${(-rise).toFixed(2)}px, 0)`;
            if ($backdrop) $backdrop.style.transform = lift;
            // The floor sinks into the water as soon as the reef starts rising, all the
            // way by the time it has risen an eighth of the screen.
            const sunk = Math.min(1, rise / (0.125 * h)).toFixed(3);
            if ($seabedFog) $seabedFog.style.opacity = sunk;
            if ($walls) $walls.style.setProperty('--walls-in', sunk); // where the cliffs reach into the painting
            if ($walls) $walls.style.transform = lift;
            tiles().forEach((tile, i) => {
                const y = tile > 0 ? (fall - rise) % tile : 0;
                $wallStrips[i].style.transform = `translate3d(0, ${(-y).toFixed(2)}px, 0)`;
            });
            const span = h + 2 * JELLY_WRAP_MARGIN;
            for (const $j of $jellies) {
                const home = parseFloat($j.style.top) / 100 * h; // its place at the surface
                const y = ((home - fall * JELLY_PARALLAX + JELLY_WRAP_MARGIN) % span + span) % span - JELLY_WRAP_MARGIN;
                $j.style.translate = `0 ${(y - home).toFixed(2)}px`;
            }
            // Between rounds (m = 1) the mines stay where they were and fade out.
            if (m > 1) placeMines(fall, h);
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
        function placeMines(fall, h) {
            if (getComputedStyle($moored[0]).display === 'none') return; // a skin without mines
            const g = hullNow();
            const w = $moored[0].offsetWidth;
            const mh = $moored[0].querySelector('.mine').offsetHeight;
            const body = parseFloat(getComputedStyle($moored[0]).getPropertyValue('--mine-body')) || 0.45;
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
                    $el.classList.remove('on');
                    return;
                }
                if ($el.dataset.k !== String(mine.k)) {
                    $el.dataset.k = String(mine.k);
                    $el.classList.remove('struck', 'near', 'close');
                }
                $el.classList.add('on');
                $el.style.translate = `${(mine.x - w / 2).toFixed(1)}px ${(mine.y - mh * body).toFixed(1)}px`;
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
            $depthMeter.style.setProperty('--p', p.toFixed(4));
            $depthVal.textContent = depthFmt.format(metres) + ' m';
            $depthZone.textContent = metres === 0 ? __('SURFACE')
                : metres < 200 ? __('SUNLIGHT ZONE')
                : metres < 1000 ? __('TWILIGHT ZONE')
                : metres < 4000 ? __('MIDNIGHT ZONE')
                : metres < 6000 ? __('ABYSSAL ZONE')
                : __('HADAL ZONE');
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
                $pressVal.textContent = pressure;
                $hullVal.textContent = hull;
                setGauges(norm, hull, m >= 8 ? 'crit' : (m >= 3 ? 'warn' : 'ok'));
            },
            crashed(point) {
                setDepth(point);
                strike();
            },
            reset() {
                resetMines();
                setScenery(1); // glides back up to the surface
                setDepth(1);
                $pressVal.textContent = '0';
                $hullVal.textContent = '100';
                setGauges(0, 100, 'ok');
            },
        };
