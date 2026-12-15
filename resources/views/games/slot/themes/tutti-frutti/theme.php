<?php

declare(strict_types=1);

/*
 * Tutti Frutti's look and sound (config('slots.themes'), games.config.theme = tutti-frutti):
 * a Riviera beach club at noon, and the Neon Night in free spins. A paylines game
 * (TuttiFrutti, LinesModel): the page spins 5 × 3 reels and shows the paying lines
 * (slot-game.js "Reels", "Lines"). Symbols are keyed by the model's letters; W, the kiss, is
 * the wild, one locket colour per value (`wilds`).
 *
 * The art is built by scripts/art/process-tutti-frutti.py into public/images/tutti-frutti/,
 * with art.json. The screen is the "duet" layout (resources/views/games/slot/layouts/duet.blade.php):
 * two girls full-length beside the reels, picked by the player from 10 (`girls`): her girl on
 * the right, who blows the kisses, and her friend on the left; Bella and Marina by default
 * (`pair`). The shared host code isn't used (`host` is empty): the kit,
 * public/js/orange/slot-kit-riviera.js, plays the girls and their picker, the juice, the kisses
 * and Amore. Every URL carries the file's mtime, so
 * a rebuilt file reaches players at once.
 */

$dir = public_path('images/tutti-frutti');
$img = static fn (string $path): string => $path === '' ? '' : asset("images/tutti-frutti/{$path}").'?v='.(is_file("{$dir}/{$path}") ? filemtime("{$dir}/{$path}") : 0);
/** @var array<string, mixed> $art */
$art = is_file("{$dir}/art.json") ? (array) json_decode((string) file_get_contents("{$dir}/art.json"), true) : [];
$fx = (array) ($art['fx'] ?? []);
$list = static fn (array $from, string $key): array => array_map($img, (array) ($from[$key] ?? []));
$one = static fn (string $key): string => $img((string) ($fx[$key] ?? ''));
$plaqueSize = is_file("{$dir}/plaque.webp") ? getimagesize("{$dir}/plaque.webp") : false;

// name, and the colour of its juice and its floating win.
$names = [
    'A' => [__('Peach'), '#ff7a45'], 'B' => [__('Pineapple'), '#ffc531'], 'C' => [__('Dragon fruit'), '#ff2d9a'],
    'D' => [__('Pomegranate'), '#e0193f'], 'E' => [__('Mango'), '#ff9a1f'], 'F' => [__('Lime'), '#8fe03a'],
    'G' => [__('Blueberries'), '#3f6bff'], 'H' => [__('Fig'), '#9b3cff'], 'I' => [__('Lychee'), '#fff1f4'],
    'S' => [__('Cocktail'), '#ffb3d9'],
];
$symbols = [];
foreach ($names as $letter => [$name, $colour]) {
    $symbols[$letter] = ['name' => $name, 'img' => $img((string) ($art['symbols'][$letter] ?? '')), 'colour' => $colour];
}
$frame = (array) ($art['frame'] ?? []);
$wilds = array_map($img, (array) ($art['wilds'] ?? []));
// The girls the player picks from (the kit's picker), in the picker's order: which way each
// faces, her colour, her fruit, her card and her poses by role.
// A pose's clip, where one has been made (clips/clips.json, scripts/art/tutti-frutti-video.py):
// the kit plays it in place of the still. Its gestures ({role}-{move} there, e.g. idle-wink) go
// with it as `moves`, by name: the kit slips one in now and then between its loops.
/** @var array<string, array<string, mixed>> $clips */
$clips = is_file("{$dir}/clips/clips.json") ? (array) json_decode((string) file_get_contents("{$dir}/clips/clips.json"), true) : [];
$there = static fn (array $clip): bool => is_file("{$dir}/".($clip['src'] ?? ''));
/** @var array<string, array<string, mixed>> $girls */
$girls = [];
foreach ((array) ($art['girls'] ?? []) as $name => $girl) {
    $poses = [];
    foreach ((array) ($girl['poses'] ?? []) as $role => $meta) {
        $poses[$role] = ['src' => $img((string) $meta['src'])] + (array) $meta;
        $clip = $clips[$name][$role] ?? null;
        if (is_array($clip) && $there($clip)) {
            $poses[$role]['clip'] = ['src' => $img((string) $clip['src'])] + $clip;
            foreach ((array) $clips[$name] as $key => $move) {
                if (is_array($move) && str_starts_with((string) $key, "{$role}-") && $there($move)) {
                    $poses[$role]['clip']['moves'][substr((string) $key, strlen($role) + 1)] = ['src' => $img((string) $move['src'])] + $move;
                }
            }
        }
    }
    $girls[$name] = ['name' => ucfirst((string) $name), 'faces' => $girl['faces'] ?? 'left', 'colour' => $girl['colour'] ?? '#ff3fa4',
        'fruit' => $girl['fruit'] ?? 'A', 'card' => $img((string) ($girl['card'] ?? '')), 'poses' => $poses];
}

return [
    'layout' => 'duet',
    'sound' => 'riviera',
    // Recorded sound: public/audio/tutti-frutti/ (audio.json), built by scripts/audio/build.mjs.
    // The pack plays a cue's recording once it is decoded, its synthesised sound until then.
    'audio' => 'tutti-frutti',
    // Background music: the pack's summer lounge music (sound-riviera.js).
    'music' => true,
    'kit' => 'riviera',
    'logo' => $img((string) ($art['logo'] ?? '')),
    'backgrounds' => [
        'day' => ['landscape' => $img('bg-day-landscape.webp'), 'portrait' => $img('bg-day-portrait.webp')],
        'night' => ['landscape' => $img('bg-night-landscape.webp'), 'portrait' => $img('bg-night-portrait.webp')],
    ],
    // Tropical leaves in the lower corners (the page's "branch" slots). No lanterns.
    'scenery' => ['branch' => $img((string) ($art['tropical'] ?? '')), 'lantern' => ''],
    'frame' => [
        'src' => $img((string) ($frame['src'] ?? '')),
        'window' => $frame['window'] ?? ['x0' => 0, 'y0' => 0, 'x1' => 1, 'y1' => 1],
        'pieces' => [
            'left' => $img((string) ($frame['pieces']['left'] ?? '')),
            'right' => $img((string) ($frame['pieces']['right'] ?? '')),
            'fill' => $img((string) ($frame['pieces']['fill'] ?? '')),
            'px' => $frame['pieces']['px'] ?? ['w' => 1, 'h' => 1, 'x0' => 0, 'x1' => 1, 'y0' => 0, 'y1' => 1, 'cut_l' => 0, 'cut_r' => 1],
        ],
    ],
    'spin' => $img((string) ($art['spin'] ?? '')),
    'plaque' => ['src' => $img((string) ($art['plaque'] ?? '')), 'ratio' => $plaqueSize ? round($plaqueSize[0] / $plaqueSize[1], 4) : 1.78,
        // Its ornamented rim, as fractions of the art (top, right, bottom, left): the dialog's words
        // stay inside it, and the plaque grows taller around more words without stretching the rim.
        'window' => [.36, .1, .16, .1]],
    'banners' => array_map($img, (array) ($art['banners'] ?? [])),
    'symbols' => $symbols,
    // The kiss lockets by value: 1 plain, 2×, 3×, 5×.
    'wilds' => $wilds,
    // No multiplier symbols (M): the kisses are the wilds.
    'stars' => [],
    'tiers' => [[0, 'pink']],
    'introStars' => [$wilds['2'] ?? '', $wilds['5'] ?? ''],
    'fragments' => [],
    'idle' => 'EAF'.'HCG'.'BDI'.'GEF'.'CHA',
    // The 20 lines' colours, line 1 first (the markers on the frame and the line drawn on a win).
    'lineColours' => [
        '#ff2d9a', '#22d3ee', '#a3e635', '#ffb020', '#8b5cf6', '#ff5a5f', '#14e0a8', '#ffd84d', '#4f7dff', '#ff7ad1',
        '#5eead4', '#f97316', '#c084fc', '#84cc16', '#fb7185', '#38bdf8', '#facc15', '#e879f9', '#2dd4bf', '#f43f5e',
    ],
    // The duet: the girls, { name: { name, faces, colour, fruit, card, poses: { role: { src, cx, ar, k,
    // feet, palm? } } } }, and the pair a player starts with: her girl (right) and her friend (left).
    'host' => [],
    'girls' => $girls,
    'pair' => ['right' => 'bella', 'left' => 'marina'],
    'girlFrame' => ['src' => $img((string) ($art['girl_frame']['src'] ?? '')), 'window' => $art['girl_frame']['window'] ?? ['x0' => 0, 'y0' => 0, 'x1' => 1, 'y1' => 1]],
    'girlButton' => $img((string) ($art['girl_button'] ?? '')),
    'podium' => $img((string) ($art['podium'] ?? '')),
    'buyArt' => $img((string) ($art['buy'] ?? '')),
    'amoreArt' => $img((string) ($art['amore'] ?? '')),
    // Not at the beach club: caramel flames and dew drops (the kit's juice does that job).
    'effects' => ['flames' => false, 'dew' => false],
    'text' => [
        // The game info (slot-game.js linesRules()).
        'overview' => __('Tutti Frutti is a classic {cols}-reel, {rows}-row video slot with {lines} fixed paylines, set on a sunny Riviera terrace. Glossy tropical fruits pay from the leftmost reel, kisses are wild with multipliers of up to ×{wildMax}, and in free spins every kiss raises the Amore multiplier for all line wins.'),
        'volatility' => __('High volatility: on average this game pays less often, but its wins can be considerably larger.'),
        'freeSpins' => __('Every kiss that lands in free spins adds 1 to Amore, and Amore multiplies every free-spin win.'),
    ],
    'fx' => [
        'frostBurst' => $one('heart-burst'),
        'frostRing' => $one('sunburst'),
        'twinkle' => $one('twinkle'),
        'fireworks' => $one('firework'),
        'rays' => $one('sunburst'),
        'comet' => $one('heart-trail'),
        'crystals' => [],
        'sprinkles' => $list($fx, 'confetti'),
    ],
    // Only the kit uses these.
    'kitArt' => [
        'splash' => $one('splash'),
        'droplets' => $list($fx, 'droplets'),
        'confetti' => $list($fx, 'confetti'),
        'sweep' => $one('sweep'),
        'firework' => $one('firework'),
        'heartTrail' => $one('heart-trail'),
        'heartBurst' => $one('heart-burst'),
        'sunburst' => $one('sunburst'),
        'twinkle' => $one('twinkle'),
        // The farewell kiss's lips, when the art has them (else the kit draws them).
        'kissLips' => $img((string) ($art['kiss_lips'] ?? '')),
    ],
];
