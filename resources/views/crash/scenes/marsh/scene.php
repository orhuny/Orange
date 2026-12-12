<?php

// The marsh hunt (Lucky Duck): a cocky mallard flies over a marsh while a fox in a reed blind
// takes aim, and shoots him down at the crash point. One skin. The page (crash.blade.php)
// requires this for its skins and art; a closure, so nothing here lands in the page's variables.

return (static function (): array {
    // The scene's art, built by scripts/art/process-lucky-duck.py: a URL cache-busted by the
    // file's mtime, per file in public/images/lucky-duck.
    $art = static fn (string $file): string => asset("images/lucky-duck/{$file}").'?v='.filemtime(public_path("images/lucky-duck/{$file}"));

    return [
        // The page's <title> is this, then the game's name.
        'titlePrefix' => '',
        // The sound pack (js/orange/sound-marsh.js, loaded by sounds.blade.php).
        'packs' => ['luckyduck' => 'marsh'],
        // Its recorded sound: public/audio/lucky-duck/ (built by scripts/audio/build.mjs). The pack
        // plays a recording once it is decoded, its synthesised sound until then.
        'audio' => ['luckyduck' => 'lucky-duck'],
        // The page's words for a round: the status line, the crash banner and the rules, in the
        // player's language (lang/ui/crash-scenes; the forms each piece takes there: dive/scene.php).
        'text' => [
            'round' => __('flight'),
            'rise' => __('Lucky takes off'),
            'lose' => __('the fox shoots Lucky down'),
            'bettingIn' => __('Take-off in'),
            'liftOff' => __('Ready for take-off…'),
            'running' => __('FLYING'),
            'crashed' => __('SHOT DOWN'),
            'nextIn' => __('Next flight in'),
            'awaiting' => __('Awaiting next flight…'),
            'banner' => __('Bang!'),
            // The rules' opening paragraph ("Game overview").
            'overview' => __('A multiplayer crash game. In every flight Lucky the mallard climbs over the marsh and the multiplier rises from 1.00× until the fox shoots him down, at a crash point fixed before the round began. Cash out before the shot to win your stake multiplied by the multiplier at that moment.'),
        ],
        // The token keys every scene fills (see the page's token block): the sky runs from
        // `shallow` at the horizon to `abyss` at dusk; hud* are the gold accents, panel the
        // reed-green chrome.
        'themes' => [
            'luckyduck' => [
                'label' => 'Lucky Duck',
                'shallow' => '#bae6fd', 'mid' => '#7dd3fc', 'depth1' => '#38bdf8', 'depth2' => '#0284c7', 'abyss' => '#1e1b4b',
                'hud' => '#fcd34d', 'hudBright' => '#fef9c3', 'hudDark' => '#d97706',
                'panel' => '#14240f', 'text' => '#fefce8', 'muted' => '#b5c49a',
            ],
        ],
        'art' => $art,
        // The game's logo: shown over the scene between rounds (the page's round title). A scene
        // without one shows its name there in letters.
        'logo' => $art('logo.webp'),
        // The built-in intro's backdrop.
        'introBg' => [
            'luckyduck' => ['landscape' => $art('sky-day-landscape.jpg'), 'portrait' => $art('sky-day-portrait.jpg')],
        ],
        // The crash sprite (the duck hit), preloaded so it is decoded before the first crash.
        'sprites' => ['luckyduck' => $art('duck-hit.webp')],
    ];
})();
