/* (7) Submarine. In the illustrated skins a sea mine hits it (styles-mines): the
           mine darts in until --hit-at, and its blast's big flash comes at --boom-at.
           Under that flash the skin's explosion sprite takes the sub's place at its torn
           stage (Gothic: the hull torn in two; Jackpot: the gas bubble round the torn
           hull), tilted with it via the shared .sub-svg rotation; the sprites' cracking
           frames are not played. The screen flash, shockwave, debris and banner wait for
           --boom-at too. `translate` (not transform) so the embed offset on .sub-wrap is
           kept. */
        :root { --boom-at: 0s; }
        :root:is([data-theme="burton"], [data-theme="jackpot"]) { --hit-at: 0.25s; --boom-at: 0.35s; }
        .crashed .sub-wrap { animation: sub-collapse 1.7s ease-in forwards; }
        /* The wreck holds while the blast clears, then sinks away; Jackpot's sprite runs
           longer (the wreck settles). */
        :root[data-theme="burton"] .crashed .sub-wrap { animation: sub-collapse 1.6s ease-in var(--boom-at) forwards; }
        :root[data-theme="jackpot"] .crashed .sub-wrap { animation: sub-collapse 2.15s ease-in var(--boom-at) forwards; }
        @keyframes sub-collapse {
            0%, 55% { translate: 0 0; opacity: 1; }
            100%    { translate: 0 6vh; opacity: 0; }
        }
        .sub-boom { display: none; position: absolute; inset: 0; pointer-events: none; }
        /* Frame cell placed so frame 1's sub sits exactly on the in-game art. */
        .sub-boom span {
            position: absolute; left: -8.15%; top: -48.8%; width: 106%; height: 214.5%;
            background: url("{{ asset('images/deep-dive/sub-explosion.webp') }}") 0 0 / 700% 100% no-repeat;
            opacity: 0;
        }
        /* Jackpot's sprite: 36 frames in a 6x6 grid (the hull strains, cracks and crumples,
           the flash, a shockwave and a gas bubble round the torn hull, the burst of coins,
           bubbles and silt, then the wreck settling). */
        :root[data-theme="jackpot"] .sub-boom span {
            left: -4.83%; top: -39.17%; width: 97.79%; height: 160.54%;
            background-image: url("{{ asset('images/deep-dive/sub-explosion-jackpot.webp') }}?v={{ filemtime(public_path('images/deep-dive/sub-explosion-jackpot.webp')) }}");
            background-size: 600% 600%;
        }
        :root:is([data-theme="burton"], [data-theme="jackpot"]) .sub-boom { display: block; }
        /* The intact sub until the blast's flash, then the sprite's torn stage. */
        :root[data-theme="burton"] .crashed .sub-gothic,
        :root[data-theme="jackpot"] .crashed .sub-jackpot { animation: sub-gone 0s linear var(--boom-at) forwards; }
        @keyframes sub-gone { to { opacity: 0; } }
        /* Gothic frames 4-6: the hull torn in two, burning, the halves sinking. */
        :root[data-theme="burton"] .crashed .sub-boom span { animation: sub-torn-gothic 0.6s step-end var(--boom-at) forwards; }
        @keyframes sub-torn-gothic {
            0%   { opacity: 1; background-position-x: 66.667%; }
            50%  { opacity: 1; background-position-x: 83.333%; }
            100% { opacity: 1; background-position-x: 100%; }
        }
        /* Jackpot frames 16-35 (frame n at column n % 6, row n / 6), at the pace they always had:
           the gas bubble round the torn hull, the burst of coins, bubbles and silt, the wreck
           settling. */
        :root[data-theme="jackpot"] .crashed .sub-boom span { animation: sub-torn-jackpot 1.25s step-end var(--boom-at) forwards; }
        @keyframes sub-torn-jackpot {
            0.00%           { opacity: 1; background-position: 80.000% 40.000%; }
            3.61%           { background-position: 100.000% 40.000%; }
            7.20%           { background-position: 0.000% 60.000%; }
            11.21%          { background-position: 20.000% 60.000%; }
            15.20%          { background-position: 40.000% 60.000%; }
            19.21%          { background-position: 60.000% 60.000%; }
            23.20%          { background-position: 80.000% 60.000%; }
            27.61%          { background-position: 100.000% 60.000%; }
            32.41%          { background-position: 0.000% 80.000%; }
            37.21%          { background-position: 20.000% 80.000%; }
            42.01%          { background-position: 40.000% 80.000%; }
            46.80%          { background-position: 60.000% 80.000%; }
            52.01%          { background-position: 80.000% 80.000%; }
            57.21%          { background-position: 100.000% 80.000%; }
            62.41%          { background-position: 0.000% 100.000%; }
            68.01%          { background-position: 20.000% 100.000%; }
            73.61%          { background-position: 40.000% 100.000%; }
            79.60%          { background-position: 60.000% 100.000%; }
            86.01%          { background-position: 80.000% 100.000%; }
            92.80%, 100%    { opacity: 1; background-position: 100.000% 100.000%; }
        }

        @include('crash.scenes.dive.styles-mines')

