{{-- Tutti Frutti's own touches (themes/tutti-frutti/theme.php), after the duet layout. --}}
        html, body { background: #0b5a7d; }
        body { --buy-art: url('{{ $theme['buyArt'] ?? '' }}'); }
        /* Bright noon: only a whisper of vignette, so the sea stays crisp. */
        .bg::after { background: radial-gradient(ellipse at center, transparent 62%, rgba(0, 40, 70, .22)); }
        body.free .bg::after { background: radial-gradient(ellipse at center, transparent 48%, rgba(20, 0, 46, .42)); }
        /* The tropical leaves in the lower corners; under the neon they glow pink. */
        .branch { width: clamp(200px, 20vw, 430px); bottom: -5vh; }
        .branch.left { left: -3vw; }
        .branch.right { right: -3vw; }
        .branch img { filter: drop-shadow(0 12px 14px rgba(0, 40, 60, .3)); }
        body.free .branch img { filter: brightness(.55) saturate(1.25) drop-shadow(0 0 18px rgba(255, 60, 200, .4)); }
        .fs-hud { background: linear-gradient(180deg, rgba(255, 60, 170, .85), rgba(140, 20, 120, .85)); border-color: rgba(255, 200, 240, .7); }
        /* The kit's sea glitter and the night's heart fireworks, behind the stage. */
        .riviera-sky { position: fixed; inset: 0; pointer-events: none; z-index: 0; overflow: hidden; }
        .riviera-sky img { position: absolute; translate: -50% -50%; mix-blend-mode: screen; }
        .stage { z-index: 1; }
        /* The farewell kiss (slot-kit-riviera.js): glossy lips flying out of the screen. */
        .farewell-kiss { position: fixed; left: 0; top: 0; z-index: 60; pointer-events: none; will-change: transform, opacity;
                         filter: drop-shadow(0 10px 18px rgba(120, 0, 40, .45)) drop-shadow(0 0 22px rgba(255, 80, 160, .45)); }
        .farewell-kiss svg, .farewell-kiss img { display: block; width: 100%; height: auto; }
        /* The 18+ big-win reveal (slot-kit-riviera.js spotlight()): each girl copied into the big
           win's overlay where she stands, bright over its dimming, with a flash and twinkles. */
        .overlay > .reveal-copy { position: absolute; pointer-events: none; object-fit: contain; transform-origin: 50% 100%;
                                  filter: drop-shadow(0 0 22px rgba(255, 90, 190, .5)); }
        .overlay > .reveal-flash { position: absolute; pointer-events: none; border-radius: 50%;
                                   background: radial-gradient(circle, rgba(255, 255, 255, .95), rgba(255, 170, 225, .6) 35%, transparent 70%); }
        .overlay > .reveal-twinkle { position: absolute; pointer-events: none; mix-blend-mode: screen; }
        /* ---- The girl picker (slot-kit-riviera.js) ---- */
        .girls-btn { position: absolute; z-index: 9; right: calc(var(--bh) * (var(--er) - .1)); bottom: calc(100% + var(--bh) * .03); width: calc(var(--bh) * .17);
                     aspect-ratio: 1; padding: 0; border: 0; border-radius: 50%; cursor: pointer; background: var(--girl-button) center / contain no-repeat;
                     filter: drop-shadow(0 8px 12px rgba(0, 40, 70, .4)); transition: scale .2s ease, opacity .3s ease; animation: girls-beat 2.8s ease-in-out infinite; }
        .girls-btn:hover:not(:disabled) { scale: 1.08; }
        .girls-btn:disabled { opacity: .5; cursor: default; animation: none; }
        .girls-btn.away { opacity: 0; pointer-events: none; }
        /* The word under the heart, so the button says what it does. */
        .girls-label { position: absolute; left: 50%; top: 88%; translate: -50% 0; padding: .28em .8em; border-radius: 999px; white-space: nowrap;
                       font: 900 calc(var(--bh) * .026)/1 var(--num); letter-spacing: .1em; color: #fff; text-shadow: 0 1px 0 rgba(0, 0, 0, .35);
                       background: linear-gradient(180deg, #ff5bb5, #d4007a); box-shadow: 0 0 0 2px #ffd76a, 0 3px 6px rgba(0, 0, 0, .35); }
        /* Tap a girl to change her: her figure takes the pointer, and glows under it. */
        .duet .hostess-fig.on .pose, .hostess-peek .hostess-fig.on .pose { pointer-events: auto; cursor: pointer; }
        body:not(.free) .duet .hostess-fig.on:hover .pose { filter: drop-shadow(0 0 16px rgba(255, 90, 190, .75)) drop-shadow(0 14px 16px rgba(0, 40, 70, .35)); }
        /* Her pose's clip (slot-kit-riviera.js "Her clips"): over the still's box. Once it plays (.live)
           the still hides under it (still taking the taps), and the still's drop shadows (layouts/duet,
           and the hover glow above) come from .shade and .glow: her silhouette in the shadow's colour,
           blurred as the shadow is (a drop shadow's 16px is a blur of 8px). Where the still glows, its
           shadow is cast by the glow too, so .shade casts that glow's shape first. They are drawn once;
           a filter on the clip would be redrawn with each of its frames, too much for a kiosk. */
        .hostess-body { position: relative; }
        .hostess-body .clip { position: absolute; display: block; max-width: none; opacity: 0; pointer-events: none; }
        .hostess-fig.live .clip.now { opacity: 1; }
        .hostess-fig.live .pose { opacity: 0; }
        .hostess-fig.mirror :is(.clip, .shade, .glow) { scale: -1 1; }
        .hostess-body :is(.shade, .glow) { position: absolute; inset: 0; display: none; pointer-events: none; }
        .hostess-body :is(.shade, .glow) i { position: absolute; inset: 0; -webkit-mask-position: center; mask-position: center;
                                             -webkit-mask-size: contain; mask-size: contain; -webkit-mask-repeat: no-repeat; mask-repeat: no-repeat; }
        .hostess-fig.live .shade { display: block; translate: 0 14px; filter: blur(8px); opacity: .35; }
        .hostess-fig.live .shade i { background: rgb(0, 40, 70); }
        body.free .hostess-fig.live .shade { opacity: .45; filter: drop-shadow(0 0 18px rgba(0, 0, 0, .45)) blur(8px); }
        body.free .hostess-fig.live .shade i { background: #000; }
        body.free .hostess-fig.live .glow { display: block; filter: blur(9px); opacity: .45; }
        body.free .hostess-fig.live .glow i { background: rgb(255, 70, 190); }
        body:not(.free) .duet .hostess-fig.on.live:hover .shade { filter: drop-shadow(0 0 16px rgba(0, 40, 70, .75)) blur(8px); }
        body:not(.free) .duet .hostess-fig.on.live:hover .glow { display: block; filter: blur(8px); opacity: .75; }
        body:not(.free) .duet .hostess-fig.on.live:hover .glow i { background: rgb(255, 90, 190); }
        .girl-lead { margin: -2px 0 10px; font-size: 14px; opacity: .9; }
        @keyframes girls-beat { 0%, 70%, 100% { scale: 1; } 78% { scale: 1.1; } 86% { scale: .97; } }
        /* It never scrolls: slot-kit-riviera.js fitPicker() sets --cols and --card so every card fits
           under the title, the tabs, the note and the button. Until then: five columns by the width. */
        .girls-dialog { --pad: clamp(12px, 2vw, 24px); --gap: clamp(6px, 1.2vw, 14px); --cols: 5;
                        --card: calc((min(1040px, 94vw) - 2 * var(--pad) - 6px - (var(--cols) - 1) * var(--gap)) / var(--cols) - 1px);
                        box-sizing: border-box; width: min(1040px, 94vw); max-height: 94dvh; overflow: auto; padding: var(--pad); border: 3px solid #f6c64b; border-radius: 26px;
                        color: #fff; text-align: center; font: 600 14px/1.3 var(--round);
                        background: radial-gradient(ellipse at 50% 0%, rgba(255, 255, 255, .18), transparent 60%), linear-gradient(180deg, #0f8bb0, #0a4f72 60%, #083a58);
                        box-shadow: 0 0 0 6px rgba(255, 255, 255, .18), 0 30px 80px rgba(0, 0, 0, .55); }
        /* Dimmed, not blurred: the page behind keeps moving (the hostesses' clips), and a blurred
           backdrop is redone with every frame (13 of 24 ms on a weak graphics card). */
        .girls-dialog::backdrop { background: rgba(4, 20, 36, .78); }
        .girls-dialog h2 { margin: 0 0 10px; font: 900 clamp(20px, 3vw, 34px)/1 var(--num); letter-spacing: .08em; color: #fff;
                           text-shadow: 0 3px 0 #b8005c, 0 0 18px rgba(255, 80, 180, .6); }
        .girl-slots { display: flex; justify-content: center; gap: 10px; margin-bottom: 12px; }
        .girl-slot { min-width: 9.5em; padding: 7px 16px; border: 2px solid rgba(255, 255, 255, .35); border-radius: 999px; background: rgba(0, 0, 0, .25); color: #fff; }
        .girl-slot small { display: block; font-size: 11px; letter-spacing: .14em; opacity: .8; }
        .girl-slot b { font-size: 17px; }
        .girl-slot.on { border-color: #fff; background: color-mix(in srgb, var(--girl) 70%, #000); box-shadow: 0 0 14px var(--girl); }
        /* Rows of --cols cards, the last row centred (10 girls in 4 columns: 4, 4, 2). */
        .girl-grid { display: flex; flex-wrap: wrap; justify-content: center; gap: var(--gap); max-width: 100%; margin: 0 auto;
                     width: calc(var(--cols) * var(--card) + (var(--cols) - 1) * var(--gap)); }
        .girl-card { position: relative; flex: none; width: var(--card); aspect-ratio: 1086 / 1448; padding: 0; border: 0; background: none; cursor: pointer;
                     container-type: inline-size; /* the name and the badge scale with the card (cqw) */
                     transition: scale .18s ease, filter .18s ease; filter: drop-shadow(0 6px 10px rgba(0, 0, 0, .35)); }
        /* The frame art over her photo; the name, fruit and badge over the frame. */
        .girl-card::after { content: ''; position: absolute; z-index: 1; inset: 0; background: var(--frame) center / 100% 100% no-repeat; pointer-events: none; }
        .girl-card > :not(.girl-photo) { z-index: 2; }
        .girl-card:hover { scale: 1.04; }
        .girl-photo { position: absolute; z-index: 0; left: var(--wx0); right: var(--wx1); top: var(--wy0); bottom: var(--wy1); overflow: hidden;
                      border-radius: 50% 50% 6px 6px / 30% 30% 6px 6px;
                      background: radial-gradient(circle at 50% 35%, color-mix(in srgb, var(--girl) 55%, #fff), color-mix(in srgb, var(--girl) 70%, #072a40)); }
        .girl-photo img { width: 100%; height: 100%; object-fit: cover; object-position: 50% 15%; }
        .girl-name { position: absolute; left: 22%; right: 22%; bottom: 4.2%; font: 900 clamp(11px, 1.35vw, 17px)/1 var(--num); letter-spacing: .06em; color: #5a3000;
                     text-transform: uppercase; text-shadow: 0 1px 0 rgba(255, 255, 255, .6); font-size: clamp(7px, 9.2cqw, 17px); }
        .girl-badge { position: absolute; left: 50%; top: 2%; translate: -50% 0; white-space: nowrap; font: 900 11px/1 var(--num); font-style: normal; letter-spacing: .08em;
                      padding: .36em .72em; border-radius: 999px; background: var(--girl); color: #fff; text-shadow: 0 1px 0 rgba(0, 0, 0, .4); opacity: 0;
                      font-size: clamp(7px, 6.6cqw, 11px); }
        .girl-card.picked .girl-badge { opacity: 1; }
        .girl-card.picked { filter: drop-shadow(0 0 10px var(--girl)) drop-shadow(0 6px 10px rgba(0, 0, 0, .35)); }
        .girl-card.active { scale: 1.06; filter: drop-shadow(0 0 16px var(--girl)) drop-shadow(0 0 4px #fff); }
        .girl-note { margin: 12px 0 10px; font-size: 13px; opacity: .85; }
        .girl-done { padding: 10px 34px; border: 0; border-radius: 999px; font: 900 18px/1 var(--num); letter-spacing: .06em; color: #fff;
                     background: linear-gradient(180deg, #ff5bb5, #d4007a); box-shadow: 0 4px 0 #8a004f, 0 8px 18px rgba(0, 0, 0, .35); }
        @media (orientation: portrait) {
            .branch { width: 38vw; bottom: -2vh; }
            .girls-btn { --bh: calc(var(--bw) * 3 / 5); right: 3%; bottom: auto; top: calc(100% + var(--bw) * .03); width: calc(var(--bw) * .17); }
            .girls-label { font-size: 10px; }
            .girls-dialog { --cols: 3; }
        }
        /* Short screens (phones on their side): the tabs say who is who, so the lead line goes. */
        @media (max-height: 520px) {
            .girls-dialog h2 { font-size: 18px; margin-bottom: 6px; }
            .girl-lead { display: none; }
            .girl-slots { margin-bottom: 8px; }
            .girl-slot { padding: 4px 14px; }
            .girl-slot b { font-size: 15px; }
            .girl-note { margin: 8px 0 6px; }
            .girl-done { padding: 8px 30px; font-size: 16px; }
        }
