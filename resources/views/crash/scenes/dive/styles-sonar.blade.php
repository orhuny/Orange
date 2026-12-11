/* ---------- Sonar ----------
           A scan line in the gap between the multiplier and the state pill (it sits in the
           .center column, so it follows them at every screen size and never crosses the
           digits). The margins give back the room it takes: the column's gaps stay as they were. */
        .sonar {
            position: relative; flex: none;
            width: 220px; height: 4px;
            margin: 1px 0 -11px;
            background: linear-gradient(90deg, transparent 0%, rgba(var(--hud-rgb),0.45) 50%, transparent 100%);
            opacity: 0.65;
        }
        .sonar::after {
            content: '';
            position: absolute; top: -2px; left: 0;
            width: 8px; height: 8px; border-radius: 50%;
            background: var(--hud);
            box-shadow: 0 0 14px var(--hud);
            animation: sonar-blip 2.8s linear infinite;
        }
        @keyframes sonar-blip {
            0%   { left: 0; }
            100% { left: 100%; }
        }
        .critical .sonar::after { animation-duration: 0.6s; background: var(--warn); box-shadow: 0 0 14px var(--warn); }
