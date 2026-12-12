@php
    // Jackpot Reef's trench, as built by scripts/art/process-deep-dive.py.
    $trenchArt = json_decode(file_get_contents(public_path('images/deep-dive/trench.json')), true);
    $trenchUrl = fn (string $file): string => asset('images/deep-dive/'.$file).'?v='.filemtime(public_path('images/deep-dive/'.$file));
@endphp
        /* ---------- The trench (Jackpot Reef) ----------
           The start screen and the cliffs below it are one column that rises past the sub as it
           dives; trench.blade.php moves it and picks each wall tile. The start screen's lowest rows
           are already the first tile's top (the art build blends them), so start screen and walls
           meet without a seam. The water below the start screen carries on from its colour there
           and darkens into the abyss.

           Moved by transforms only, and nothing in it is masked or filtered, so slow kiosks keep
           up. It takes the place of the painted backdrop and the old looping walls, which other
           skins still use. */
        .trench { display: none; }
        :root[data-theme="jackpot"] .scene > .trench {
            display: block; position: absolute; inset: 0; overflow: hidden; pointer-events: none;
            background: var(--abyss);
            --trench-water: {{ $trenchArt['start']['landscape']['water'] }};
        }
        :root[data-theme="jackpot"] .scene > :is(.backdrop, .walls) { display: none; }
        /* The start screen, as wide as the scene, from the top; the water hangs below it (starting
           2px higher, under the picture's last rows, so no line shows between them). */
        .trench-start {
            position: absolute; left: 0; top: 0; width: 100%;
            height: calc(var(--start-h, 100%) + var(--water-h, 150%));
            background:
                url("{{ $trenchUrl($trenchArt['start']['landscape']['file']) }}") 0 0 / 100% auto no-repeat,
                linear-gradient(var(--trench-water), var(--abyss)) 0 calc(var(--start-h, 100%) - 2px) / 100% var(--water-h, 150%) no-repeat;
            will-change: transform;
        }
        @media (orientation: portrait) {
            :root[data-theme="jackpot"] .scene > .trench { --trench-water: {{ $trenchArt['start']['portrait']['water'] }}; }
            .trench-start {
                background-image:
                    url("{{ $trenchUrl($trenchArt['start']['portrait']['file']) }}"),
                    linear-gradient(var(--trench-water), var(--abyss));
            }
        }
        /* One wall tile per element and side: the join with the tile above (a <b>, from the
           joins sheet), then the tile's body. The body is drawn 2px past both of its ends, under
           its neighbours, so tiles at fractional positions never leave a hairline between them.
           The first tile under the start screen has no join: the start screen carries it. */
        .trench-wall {
            position: absolute; top: 0; height: var(--seg-h);
            background: no-repeat 0 var(--join-h) / 100% var(--body-h);
            will-change: transform;
        }
        .trench-wall.first { height: var(--body-h); background-position: 0 0; }
        .trench-wall.l { left: 0; width: var(--strip-l); }
        .trench-wall.r { right: 0; width: var(--strip-r); }
        .trench-wall > b {
            position: absolute; left: 0; right: 0; top: 2px; height: var(--join-h);
            background: no-repeat 0 calc(var(--j, 0) * -1 * var(--join-h)) / 100% calc({{ count($trenchArt['order']) }} * var(--join-h));
        }
        .trench-wall.first > b { display: none; }
        .trench-wall.l > b { background-image: url("{{ $trenchUrl($trenchArt['joins']['left']) }}"); }
        .trench-wall.r > b { background-image: url("{{ $trenchUrl($trenchArt['joins']['right']) }}"); }
        /* Between rounds the column glides back up to the start screen. */
        .trench.gliding > * { transition: transform 1.6s cubic-bezier(.3, .7, .3, 1); }
