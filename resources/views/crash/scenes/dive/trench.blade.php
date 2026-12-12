@php
    // Jackpot Reef's trench, as built by scripts/art/process-deep-dive.py: sizes, file names, the
    // joins' order. File names become versioned URLs here.
    $trenchArt = json_decode(file_get_contents(public_path('images/deep-dive/trench.json')), true);
    $trenchUrl = fn (string $file): string => asset('images/deep-dive/'.$file).'?v='.filemtime(public_path('images/deep-dive/'.$file));
    $trenchArt['bodies'] = array_map(fn (array $takes): array => array_map(fn (array $sides): array => array_map($trenchUrl, $sides), $takes), $trenchArt['bodies']);
@endphp
        // Jackpot Reef's trench (styles-trench.blade.php draws it): the start screen and, below it,
        // the cliffs, as one column that rises past the sub as it dives. It falls the whole descent
        // (the reef doesn't lag behind the walls), so the start screen and the walls stay joined.
        // The walls are a row of tiles, one zone after another as the dive goes deeper: the reef,
        // the twilight reef, the midnight zone and the treasure abyss, two takes of each in turn.
        // Each tile after the first starts with its join to the tile above. A few elements per
        // side are reused as tiles scroll out of sight at the top; only their transforms change
        // from frame to frame.
        (() => {
            const ART = @json($trenchArt);
            // The multipliers where the twilight reef, the midnight zone and the abyss begin: a
            // zone's first tile reaches the sub (about mid-screen) at that multiplier.
            const ZONE_AT = [2, 4, 10];
            const SUB_AT = 0.55; // of the screen's height, where the diving sub is
            const PAD = 2; // px each body is drawn past its ends (styles-trench)
            const joinOf = new Map(ART.order.map(([za, ta, zb, tb], n) => [`${za}${ta}${zb}${tb}`, n]));
            const portrait = matchMedia('(orientation: portrait)');

            const $trench = document.createElement('div');
            $trench.className = 'trench';
            $trench.setAttribute('aria-hidden', 'true');
            const $start = document.createElement('i');
            $start.className = 'trench-start';
            $trench.append($start);
            $scene.prepend($trench);

            const slots = []; // { k, sides: [$left, $right] }: tile k (0 = the first) or -1 when free
            function addSlot() {
                const sides = ['l', 'r'].map((s) => {
                    const $w = document.createElement('i');
                    $w.className = 'trench-wall ' + s;
                    $w.append(document.createElement('b'));
                    $trench.append($w);
                    return $w;
                });
                slots.push({ k: -1, parked: false, sides });
            }

            const written = new WeakMap(); // only what changed is written: an unchanged write still costs a style pass
            function set($el, prop, value) {
                let seen = written.get($el);
                if (!seen) written.set($el, (seen = {}));
                if (seen[prop] === value) return;
                seen[prop] = value;
                if (prop.startsWith('--')) $el.style.setProperty(prop, value);
                else $el.style[prop] = value;
            }

            // Sizes in the scene's px, for its current size and orientation.
            let L = null;
            function layout() {
                const w = $scene.clientWidth, h = $scene.clientHeight;
                const start = ART.start[portrait.matches ? 'portrait' : 'landscape'];
                const s = w * start.tile / ART.tile.width; // the tiles' scale (narrower than the screen when it is wide)
                const body = (ART.tile.height - 2 * ART.tile.edge) * s;
                const join = ART.tile.edge * s;
                L = { w, h, startH: w * start.height / start.width, body, join, seg: join + body, zones: [0], takes: [0] };
                // Where each zone begins in the column: where mid-screen is when the dive reaches it.
                L.zoneY = ZONE_AT.map((m) => descent(m) / 100 * h + SUB_AT * h);
                set($trench, '--start-h', L.startH.toFixed(2) + 'px');
                set($trench, '--water-h', (1.5 * h).toFixed(0) + 'px');
                set($trench, '--strip-l', (ART.strip.left * s).toFixed(2) + 'px');
                set($trench, '--strip-r', (ART.strip.right * s).toFixed(2) + 'px');
                set($trench, '--join-h', join.toFixed(2) + 'px');
                set($trench, '--body-h', (body + 2 * PAD).toFixed(2) + 'px');
                set($trench, '--seg-h', (join + body + 2 * PAD).toFixed(2) + 'px');
                // Enough elements for two and a half screens of tiles (the glide home covers that).
                while (slots.length < Math.ceil(2.5 * h / body) + 2) addSlot();
                for (const slot of slots) slot.k = -1; // zones may have moved: fill every element afresh
            }
            const top = (k) => L.startH + (k ? L.body + (k - 1) * L.seg : 0);
            const tileAt = (y) => (y < L.startH + L.body ? 0 : 1 + Math.floor((y - L.startH - L.body) / L.seg));
            // Tile k's zone and take: a zone starts with take a, then they alternate.
            function zoneTake(k) {
                for (let i = L.zones.length; i <= k; i++) {
                    const z = Math.max(L.zones[i - 1], L.zoneY.filter((y) => top(i) >= y).length);
                    L.zones.push(z);
                    L.takes.push(z === L.zones[i - 1] ? 1 - L.takes[i - 1] : 0);
                }
                return [L.zones[k], L.takes[k]];
            }

            function fill(slot, k) {
                slot.k = k;
                slot.parked = false;
                const [z, t] = zoneTake(k);
                const join = k ? joinOf.get(`${zoneTake(k - 1).join('')}${z}${t}`) : 0;
                slot.sides.forEach(($w, i) => {
                    $w.classList.toggle('first', k === 0);
                    set($w, 'backgroundImage', `url("${ART.bodies[z][t][i ? 'right' : 'left']}")`);
                    set($w, '--j', String(join));
                });
            }
            // Puts the tiles between column px `from` and `to` on elements, reusing those whose tile
            // is outside that; the rest are parked out of sight.
            function cover(from, to) {
                const first = tileAt(Math.max(from, L.startH));
                const last = to <= L.startH ? -1 : tileAt(to);
                const free = slots.filter((slot) => slot.k < first || slot.k > last);
                for (let k = first; k <= last; k++) {
                    if (slots.some((slot) => slot.k === k)) continue;
                    const slot = free.pop();
                    if (!slot) break;
                    fill(slot, k);
                }
                for (const slot of free) {
                    slot.k = -1;
                    if (slot.parked) continue;
                    slot.parked = true;
                    for (const $w of slot.sides) set($w, 'transform', 'translate3d(0, -300vh, 0)');
                }
            }
            function move(fall) {
                // Once well above the screen, the start screen and its water stay put.
                const startY = Math.max(-fall, -(L.startH + 1.5 * L.h + 10));
                set($start, 'transform', `translate3d(0, ${startY.toFixed(2)}px, 0)`);
                for (const slot of slots) {
                    if (slot.k < 0) continue;
                    const y = `translate3d(0, ${(top(slot.k) - PAD - fall).toFixed(2)}px, 0)`;
                    for (const $w of slot.sides) set($w, 'transform', y);
                }
            }

            const active = () => document.documentElement.dataset.theme === 'jackpot';
            let multiplier = 1;
            const fallNow = () => descent(multiplier) / 100 * L.h;
            // Tiles go on half a screen before they come into view, so they are painted by then.
            function draw() {
                if (!active()) return;
                if (!L) layout();
                const fall = fallNow();
                cover(fall, fall + 1.5 * L.h);
                move(fall);
            }
            function frame(m) {
                multiplier = m;
                if (!active()) return;
                $trench.classList.remove('gliding');
                draw();
            }
            // Between rounds: back up to the start screen. From at most a screen down it glides;
            // from deeper it starts a screen down (a cut: the dive is over).
            let glide = 0;
            function home() {
                const from = L ? Math.min(fallNow(), L.h) : 0;
                multiplier = 1;
                if (!active() || !L) return;
                $trench.classList.remove('gliding');
                cover(0, from + 1.5 * L.h);
                move(from);
                void $trench.offsetWidth; // the glide starts from there
                $trench.classList.add('gliding');
                move(0);
                clearTimeout(glide);
                glide = setTimeout(() => $trench.classList.remove('gliding'), 1700);
            }

            const relayout = () => { L = null; draw(); };
            window.addEventListener('resize', relayout);
            portrait.addEventListener?.('change', relayout);
            new MutationObserver(relayout).observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
            draw();

            // The deeper tiles load once the page is quiet, so they are there when a dive gets to them.
            const keep = [];
            const preload = () => {
                for (const takes of ART.bodies) for (const sides of takes) for (const url of Object.values(sides)) {
                    const img = new Image();
                    img.src = url;
                    img.decode?.().catch(() => {});
                    keep.push(img);
                }
            };
            ('requestIdleCallback' in window) ? requestIdleCallback(preload, { timeout: 4000 }) : setTimeout(preload, 2000);

            const sceneFrame = scene.frame;
            const sceneReset = scene.reset;
            scene.frame = (m) => { sceneFrame(m); frame(m); };
            scene.reset = () => { sceneReset(); home(); };
        })();
