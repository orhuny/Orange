<?php

declare(strict_types=1);

/*
 * Trident of Poseidon's look and sound (config('slots.themes'), games.config.theme =
 * trident-of-poseidon). Symbols are keyed by the model's letters (TridentOfPoseidon::SYMBOLS);
 * M, the pearl, comes in four colours by value (`tiers`) and the page prints its value.
 *
 * The art is built by scripts/art/process-trident-of-poseidon.py into
 * public/images/trident-of-poseidon/, with art.json. The shared page plays it like Sugar
 * Orchard's (the fx keys keep the page's names: frostBurst is the splash, comet the water jet);
 * what only this sea has is in the kit, public/js/orange/slot-kit-tides.js (`kit`, `kitArt`).
 * Every URL carries the file's mtime, so a rebuilt file reaches players at once.
 */

$dir = public_path('images/trident-of-poseidon');
$img = static fn (string $path): string => $path === '' ? '' : asset("images/trident-of-poseidon/{$path}").'?v='.(is_file("{$dir}/{$path}") ? filemtime("{$dir}/{$path}") : 0);
/** @var array<string, mixed> $art */
$art = is_file("{$dir}/art.json") ? (array) json_decode((string) file_get_contents("{$dir}/art.json"), true) : [];
$fx = (array) ($art['fx'] ?? []);
$list = static fn (string $key): array => array_map($img, (array) ($fx[$key] ?? []));
$one = static fn (string $key): string => $img((string) ($fx[$key] ?? ''));
$plaqueSize = is_file("{$dir}/plaque.webp") ? getimagesize("{$dir}/plaque.webp") : false;

$names = [
    'A' => [__('Hippocampus'), '#ffd35a'], 'B' => [__('Sea-war helmet'), '#ff6a3d'], 'C' => [__('Conch horn'), '#ffb35c'],
    'D' => [__('Amphora'), '#5aa8ff'], 'E' => [__('Crab'), '#ff4b3a'], 'F' => [__('Pufferfish'), '#ffd84a'],
    'G' => [__('Sea turtle'), '#5fe08a'], 'H' => [__('Starfish'), '#ff9a2e'], 'I' => [__('Nautilus'), '#4fe6e0'],
    'S' => [__('Scatter'), '#7ff3ff'],
];
$symbols = [];
foreach ($names as $letter => [$name, $colour]) {
    $symbols[$letter] = ['name' => $name, 'img' => $img((string) ($art['symbols'][$letter] ?? '')), 'colour' => $colour];
}
$frame = (array) ($art['frame'] ?? []);

return [
    'sound' => 'tides',
    // Recorded sound: public/audio/trident-of-poseidon/ (audio.json), built by scripts/audio/build.mjs.
    // The pack plays a cue's recording once it is decoded, its synthesised sound until then.
    'audio' => 'trident-of-poseidon',
    // Background music: the recorded shallows and, in free spins, the abyss, over the sea.
    'music' => true,
    'kit' => 'tides',
    'logo' => $img((string) ($art['logo'] ?? '')),
    'backgrounds' => [
        'day' => ['landscape' => $img('bg-day-landscape.webp'), 'portrait' => $img('bg-day-portrait.webp')],
        'night' => ['landscape' => $img('bg-night-landscape.webp'), 'portrait' => $img('bg-night-portrait.webp')],
    ],
    // In front of the background: kelp in each lower corner (the page's "branch" slots), and
    // jellyfish in the Abyss (its "lantern" slots). The kit adds the reef, light shafts, fish and bubbles.
    'scenery' => ['branch' => $img((string) ($art['scenery']['kelp'] ?? '')), 'lantern' => $img((string) ($art['scenery']['jelly'] ?? ''))],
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
        'window' => [.31, .075, .14, .075]],
    'banners' => array_map($img, (array) ($art['banners'] ?? [])),
    // colour: the float text and sparks when the symbol pays.
    'symbols' => $symbols,
    // The pearls, by value: [from, colour], highest first (slot-timeline.js starTier).
    'stars' => array_map($img, (array) ($art['pearls'] ?? [])),
    'tiers' => [[100, 'abyss'], [20, 'gold'], [6, 'aqua'], [0, 'moon']],
    'fragments' => [],
    // Poseidon: { pose: { src, cx, ar, k, tip, clip? } } for idle, point, strike, roar, summon and
    // waiting. tip: his trident's tip (x, y, of the image), where the water jets start; clip: the
    // pose in motion (scripts/art/host-drawn.py), with its gestures and its way in and out
    // (host-clips.php). His point is idle's figure with his hand and head moved.
    'host' => (require __DIR__.'/../../host-clips.php')($dir, $img, (array) ($art['host'] ?? [])),
    'hostReactions' => [
        'win' => ['point', 2600, 3],
        'big' => ['roar', 4600, 6],
        'free' => ['summon', 3400, 4],
        'strike' => ['strike', 1500, 3],
    ],
    // Not in this sea: caramel flames and dew drops (the kit's water does that job).
    'effects' => ['flames' => false, 'dew' => false],
    // A winning tumble takes a little longer: the whirlpools gather the winners before they burst.
    'pace' => ['hold' => 760, 'frost' => 300, 'after' => 220],
    'text' => [
        // Measured: free spins come 1 in 380 spins, 1 in 184 with the ante (docs/slots/trident-of-poseidon-maths.md).
        'anteOften' => __('about twice as often'),
        'freeSpins' => __('Pearls that land in a winning free spin join the Tide, and the Tide multiplies every winning free spin after.'),
        'tideName' => __('The Tide'),
        // The game info (slot-game.js rules()).
        'overview' => __('Trident of Poseidon is a {cols}-reel, {rows}-row video slot set in Poseidon’s sunken kingdom. Symbols pay anywhere on the grid, winning symbols tumble away for new ones to fall in, and pearl multipliers can surface on any spin. In free spins, down in the Abyss, every winning pearl feeds the Tide, a multiplier that only ever rises.'),
        'multiplierTitle' => __('Pearl multipliers and the Tide'),
        'multipliers' => [
            __('Pearls are multiplier symbols. In the base game each pearl carries a value from {baseMultMin}× to {baseMultMax}×; in free spins pearls can reach {multMax}×.'),
            __('Base game: when a spin’s tumbling sequence ends with a win, the values of all pearls on the grid are added together and multiply the win from symbols. Pearls on a spin without a win have no effect.'),
            __('Free spins: the Tide starts at 0. When a free spin ends with a win, the values of the pearls on the grid are added to the Tide, and that spin’s win is multiplied by the whole Tide.'),
            __('The Tide never decreases: it multiplies every winning free spin until the feature ends. A winning free spin while the Tide is still 0 is paid without a multiplier.'),
        ],
        'volatility' => __('High volatility: on average this game pays less often, but its wins can be considerably larger.'),
    ],
    'fx' => [
        'frostBurst' => $one('splash-burst'),
        'frostRing' => $one('splash-ring'),
        'twinkle' => $one('twinkle'),
        'fireworks' => $one('splash-burst'),
        'rays' => $one('rays'),
        'comet' => $one('water-jet'),
        'crystals' => $list('droplets'),
        'sprinkles' => $list('treasure'),
    ],
    // Only the kit uses these.
    'kitArt' => [
        'whirlpool' => $one('whirlpool'),
        'sunrays' => $one('sunrays'),
        'surge' => $one('surge'),
        'bubbles' => $list('bubbles'),
        'fish' => $list('fish'),
        'reef' => $img((string) ($art['scenery']['reef'] ?? '')),
        'dolphin' => isset($art['dolphin']['src']) ? ['src' => $img((string) $art['dolphin']['src']), 'ar' => $art['dolphin']['ar']] : null,
        'tideRing' => $img((string) ($art['tide_ring'] ?? '')),
    ],
];
