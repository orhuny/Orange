{{-- The "classic" layout (the default, for a theme.php without a 'layout': Sugar Orchard and
     Trident of Poseidon), on top of the shared slot page's styles: slot.blade.php includes it
     inside its <style>, before the theme's own style. Landscape is the shared page's own.

     Portrait, top to bottom:
     - the host's room: the host's upper body on the left, behind the frame's top band, and the
       logo in the room's top-right corner (no row of its own; in free spins the counter takes
       the top, centred);
     - the grid in its frame, as wide as the screen allows, at the bottom of its room, so its
       bottom band sits just above the cards (no strip of empty background between them);
     - the feature cards and the bar.
     The more height the phone has, the larger the host's room and the more of the host shows;
     the grid only gives up width on a short phone, to keep a room for the host's head. --}}
        @media (orientation: portrait) {
            .layout-classic .top { position: absolute; left: 0; right: 0; top: max(8px, env(safe-area-inset-top)); height: auto; z-index: 8;
                                   flex-direction: row; justify-content: flex-end; align-items: flex-start; padding-right: 3vw; }
            body.layout-classic.free .top { justify-content: center; padding-right: 0; }
            .layout-classic .top .logo { width: 46vw; height: auto; max-height: 13vh; object-fit: contain; object-position: right top; }
            .layout-classic .frame { place-items: end center; }
            /* The grid as wide as the room allows (96% of it), after keeping a room above the
               frame for the host (--tz: about a fifth of the height). */
            .layout-classic .board-wrap { --tz: clamp(72px, 20cqh, 220px);
                                          --bw: min(96cqw, calc((100cqh - var(--tz)) * 6 / 5 / (1 + 2 * var(--ky))), 640px);
                                          margin-bottom: calc(var(--bw) * 5 / 6 * var(--kb)); }
            @supports (width: round(down, 10.5px, 1px)) {
                .layout-classic .board-wrap { width: round(down, var(--bw), 6px); }
            }
            /* The host fills the room above the board (its container's height less the board
               and the frame's bottom band, --kb), below a strip for the free-spins counter
               (--hz). The more room, the more of the host: from the top 55% (head, shoulders
               and hands) up to the top 70%, never wider than about the grid. */
            .layout-classic .host-peek { --hz: 34px; left: -2%; width: 80%;
                                         height: calc(100cqh - var(--bw) * 5 / 6 * (1 + var(--kb)) - var(--hz)); }
            .layout-classic .host-peek .host-fig { --fh: max(100% / .7, min(100% / .55, var(--bw) * .82));
                                                   bottom: calc(100% - var(--fh)); height: calc(var(--fh) * var(--k, 1)); }
        }
        /* A short phone: the ante card keeps its name, its stake and its switch (the details are
           in the rules), and the bar is tighter, so the grid keeps its width. */
        @media (orientation: portrait) and (max-height: 760px) {
            .layout-classic .ante-desc:not(:last-child) { display: none; }
            .layout-classic .side > .feature { padding-block: 4px; }
            .layout-classic .buy { min-height: 38px; }
            .layout-classic .bar { row-gap: 2px; padding-top: calc(2px + var(--who-room)); } /* and the player's name's room (slot.blade.php .who) */
            .layout-classic .bar { --btn: clamp(32px, 9.4vw, 40px); }
            .layout-classic .tool svg { width: 16px; height: 16px; }
            .layout-classic .winm { padding-block: 3px 4px; }
            .layout-classic .winm #win { font-size: 18px; }
        }
