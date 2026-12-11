/* ---------- Sea mines (illustrated skins) ----------
           The art: scripts/art/process-deep-dive.py builds it and prints the measurements used
           here. A mine picture is two frames side by side, dormant then armed: the armed one
           lies over the dormant one and blinks; its halo is a soft gradient behind it. No
           filters (they would be redrawn every frame the dive moves them: kiosks).
           - Moored mines (.mines, under the sub): one after another rises at the sub as it
             dives and passes a hair from its nose or tail, on chains that run down out of
             sight; their lamps blink faster as they close in (placeMines in script.blade.php).
           - The crash (.mine-strike over the sub, .mine-blast over the dark water): the nearest
             mine snaps its chain and lunges at the hull (with none near, one darts in from a
             side), aimed by scene.crashed (--dart-from, --dart-to, --blast-x/y on the stage).
             It touches the hull at --hit-at; its blast's big flash at --boom-at covers the sub
             while the sub turns into its torn stage (styles-crash). */
        .mines, .mine-strike, .mine-blast { display: none; position: absolute; inset: 0; overflow: hidden; pointer-events: none; }
        :root:is([data-theme="burton"], [data-theme="jackpot"]) :is(.mines, .mine-strike, .mine-blast) { display: block; }
        .scene { --mine-w: 84px; }
        :root[data-theme="jackpot"] {
            --mine-art: url("{{ asset('images/deep-dive/mine-jackpot.webp') }}?v={{ filemtime(public_path('images/deep-dive/mine-jackpot.webp')) }}");
            --mine-ratio: 0.9091;               /* a frame's width / height */
            --mine-body: 0.454;                 /* the sphere's middle, down the frame */
            --mine-lamp-x: 48.7%; --mine-lamp-y: 15.2%;
            --mine-glow: 255, 72, 40;           /* the red lamp */
            --mine-ring-x: 50%; --mine-ring-y: 91.8%; /* the mooring ring's middle */
            --chain-art: url("{{ asset('images/deep-dive/mine-chain-jackpot.webp') }}?v={{ filemtime(public_path('images/deep-dive/mine-chain-jackpot.webp')) }}");
            --chain-w: 14.4%;                   /* of the mine's width: a link inside the ring */
            --blast-art: url("{{ asset('images/deep-dive/mine-blast-jackpot.webp') }}?v={{ filemtime(public_path('images/deep-dive/mine-blast-jackpot.webp')) }}");
            --blast-w: 410px;                   /* its flash (67% of a cell) about as wide as the sub */
        }
        :root[data-theme="burton"] {
            --mine-art: url("{{ asset('images/deep-dive/mine-gothic.webp') }}?v={{ filemtime(public_path('images/deep-dive/mine-gothic.webp')) }}");
            --mine-ratio: 0.9329;
            --mine-body: 0.475;
            --mine-lamp-x: 50%; --mine-lamp-y: 15.6%;
            --mine-glow: 214, 255, 110;         /* the sickly green lantern */
            --mine-ring-x: 49.3%; --mine-ring-y: 92.1%;
            --chain-art: url("{{ asset('images/deep-dive/mine-chain-gothic.webp') }}?v={{ filemtime(public_path('images/deep-dive/mine-chain-gothic.webp')) }}");
            --chain-w: 13.4%;
            --blast-art: url("{{ asset('images/deep-dive/mine-blast-gothic.webp') }}?v={{ filemtime(public_path('images/deep-dive/mine-blast-gothic.webp')) }}");
            --blast-w: 395px;                   /* its flash is 71% of a cell */
        }

        .mine { position: relative; display: block; width: var(--mine-w); aspect-ratio: var(--mine-ratio); }
        .mine > i { position: absolute; inset: 0; background: var(--mine-art) 0 0 / 200% 100% no-repeat; }
        .mine > .mine-on { background-position: 100% 0; opacity: 0; }
        .mine > .mine-halo {
            inset: auto; left: var(--mine-lamp-x); top: var(--mine-lamp-y);
            width: 90%; aspect-ratio: 1; translate: -50% -50%;
            background: radial-gradient(closest-side, rgba(var(--mine-glow), 0.8), rgba(var(--mine-glow), 0.28) 45%, transparent);
            opacity: 0;
        }

        /* Moored: at the sub's depth (above the far darkening, under the sub). placeMines puts
           each where its course takes it (`translate`: its top left) and marks it .on while in
           view; .near as it comes within range, .close when it is right by the hull. */
        .mines { z-index: 6; opacity: 0; transition: opacity 0.5s ease; }
        :is(.running, .crashed) .mines { opacity: 1; }
        .mine-moored { position: absolute; left: 0; top: 0; width: var(--mine-w); visibility: hidden; }
        .mine-moored.on { visibility: visible; }
        /* It rocks a little on its chain (about its ring, so its course isn't moved). */
        .mine-moored .mine {
            transform-origin: var(--mine-ring-x) var(--mine-ring-y);
            animation: mine-bob 2.8s ease-in-out var(--bob-delay, 0s) infinite alternate;
        }
        @keyframes mine-bob {
            from { rotate: -3deg; }
            to   { rotate: 3deg; }
        }
        .mine-chain {
            position: absolute; top: var(--mine-ring-y); left: calc(var(--mine-ring-x) - var(--chain-w) / 2);
            width: var(--chain-w); height: 115vh;
            background: var(--chain-art) 0 0 / 100% auto repeat-y;
        }
        /* Its lamp: a slow beacon far off, blinking faster as it closes in, fast with its glow
           round all of it right by the hull. */
        .mine-moored :is(.mine-on, .mine-halo) { animation: mine-beacon 2.6s linear var(--bob-delay, 0s) infinite; }
        .mine-moored.near :is(.mine-on, .mine-halo) { animation: mine-blink 0.42s step-end infinite; }
        .mine-moored.close :is(.mine-on, .mine-halo) { animation-duration: 0.16s; }
        .mine-moored .mine-halo { transition: width 0.3s ease, top 0.3s ease, left 0.3s ease; }
        .mine-moored.close .mine-halo { left: 50%; top: calc(var(--mine-body) * 100%); width: 190%; }
        @keyframes mine-beacon {
            0%, 62%, 100% { opacity: 0; }
            70%, 84%      { opacity: 1; }
        }
        /* The one that hits: it breaks away (the strike draws it from here on); its snapped
           chain goes in the blast. */
        .mine-moored.struck .mine { visibility: hidden; }
        .crashed .mine-moored.struck .mine-chain { animation: mine-gone 0s linear var(--boom-at) forwards; }
        .stage:not(.crashed) .mine-moored.struck { visibility: hidden; }

        /* The strike: its body's middle travels from --dart-from to --dart-to, armed and blinking
           fast, with a halo round all of it; it goes under the blast's flash. */
        .mine-strike { z-index: 8; }
        .mine-strike .mine {
            position: absolute; left: 0; top: 0;
            margin: calc(var(--mine-w) / var(--mine-ratio) * var(--mine-body) * -1) 0 0 calc(var(--mine-w) / -2);
            transform-origin: 50% calc(var(--mine-body) * 100%);
            visibility: hidden;
        }
        .mine-strike .mine > .mine-halo { left: 50%; top: calc(var(--mine-body) * 100%); width: 190%; }
        :root:is([data-theme="burton"], [data-theme="jackpot"]) .crashed .mine-strike .mine {
            visibility: visible;
            animation: mine-dart var(--hit-at) cubic-bezier(0.45, 0, 0.85, 0.6) forwards, mine-gone 0s linear var(--boom-at) forwards;
        }
        .crashed .mine-strike :is(.mine-on, .mine-halo) { animation: mine-blink 0.15s step-end infinite; }
        @keyframes mine-dart {
            from { translate: var(--dart-from, -50vw 0); rotate: var(--dart-spin, 30deg); }
            to   { translate: var(--dart-to, 50vw 50vh); rotate: 0deg; }
        }
        @keyframes mine-gone { to { visibility: hidden; } }
        @keyframes mine-blink {
            0%  { opacity: 1; }
            50% { opacity: 0.15; }
        }

        /* The blast: 12 frames (6 x 2) centred where the mine touched the hull. From --hit-at:
           a spark, a star, the big flash (--boom-at), the fireball in its gas bubble, the bubble
           at its biggest with the mine's pieces flying, then wobbling; the bubble collapses with
           a second flash, bursts into foam and rises away as bubbles. */
        .mine-blast { z-index: 21; }
        .mine-blast span {
            position: absolute; left: 0; top: 0;
            width: var(--blast-w); aspect-ratio: 1;
            margin: calc(var(--blast-w) / -2) 0 0 calc(var(--blast-w) / -2);
            translate: var(--blast-x, 50vw) var(--blast-y, 50vh);
            background: var(--blast-art) 0 0 / 600% 200% no-repeat;
            opacity: 0;
        }
        :root:is([data-theme="burton"], [data-theme="jackpot"]) .crashed .mine-blast span { animation: mine-blast 1.1s step-end var(--hit-at) forwards; }
        @keyframes mine-blast {
            0%      { opacity: 1; background-position: 0% 0%; }
            4.55%   { background-position: 20% 0%; }
            9.09%   { background-position: 40% 0%; }      /* the big flash: --boom-at */
            16.36%  { background-position: 60% 0%; }
            23.64%  { background-position: 80% 0%; }
            30.91%  { background-position: 100% 0%; }
            38.18%  { background-position: 0% 100%; }
            45.45%  { background-position: 20% 100%; }
            54.55%  { background-position: 40% 100%; }
            65.45%  { background-position: 60% 100%; }
            76.36%  { background-position: 80% 100%; }
            87.27%  { opacity: 1; background-position: 100% 100%; }
            100%    { opacity: 0; background-position: 100% 100%; }
        }
        /* The screen's shockwave and debris burst from the blast, not the screen's middle. */
        :root:is([data-theme="burton"], [data-theme="jackpot"]) :is(.shockwave, .crash-debris) { left: var(--blast-x, 50%); top: var(--blast-y, 50%); }
