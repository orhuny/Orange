<?php

declare(strict_types=1);

/*
 * Stones of the Titan's look and sound (config('slots.themes'), games.config.theme =
 * stones-of-the-titan). Symbols are keyed by the model's letters (StonesOfTheTitan::SYMBOLS);
 * M, the meteor, comes in four colours by value (`tiers`) and the page prints its value.
 *
 * The art is built by scripts/art/process-stones-of-the-titan.py into
 * public/images/stones-of-the-titan/, with art.json; until a file is delivered the script
 * draws a placeholder in its place. The screen is the "throne" layout
 * (resources/views/games/slot/layouts/throne.blade.php). The shared page plays it like the
 * other slots (the fx keys keep the page's names: frostBurst is the shatter, comet the
 * meteor's trail); what only the Titan's cosmos has is in the kit,
 * public/js/orange/slot-kit-cosmos.js (`kit`, `kitArt`). Every URL carries the file's mtime,
 * so a rebuilt file reaches players at once.
 */

$dir = public_path('images/stones-of-the-titan');
$img = static fn (string $path): string => $path === '' ? '' : asset("images/stones-of-the-titan/{$path}").'?v='.(is_file("{$dir}/{$path}") ? filemtime("{$dir}/{$path}") : 0);
/** @var array<string, mixed> $art */
$art = is_file("{$dir}/art.json") ? (array) json_decode((string) file_get_contents("{$dir}/art.json"), true) : [];
$fx = (array) ($art['fx'] ?? []);
$list = static fn (array $from, string $key): array => array_map($img, (array) ($from[$key] ?? []));
$one = static fn (string $key): string => $img((string) ($fx[$key] ?? ''));
$plaqueSize = is_file("{$dir}/plaque.webp") ? getimagesize("{$dir}/plaque.webp") : false;
$tumbleSize = is_file("{$dir}/tumble.webp") ? getimagesize("{$dir}/tumble.webp") : false;

$names = [
    'A' => [__('Caged star'), '#ffd35a'], 'B' => [__('Orrery'), '#5a8dff'], 'C' => [__("Titan's shield"), '#ff4a5a'],
    'D' => [__('Sword in the meteorite'), '#4ce08a'], 'E' => [__('Ammonite'), '#ff9a3c'], 'F' => [__('Sun geode'), '#ffd23f'],
    'G' => [__('Amethyst'), '#b77bff'], 'H' => [__('Runestone'), '#3ff0e0'], 'I' => [__('Comet shard'), '#e4f6ff'],
    'S' => [__('Scatter'), '#ffe9a6'],
];
$symbols = [];
foreach ($names as $letter => [$name, $colour]) {
    $symbols[$letter] = ['name' => $name, 'img' => $img((string) ($art['symbols'][$letter] ?? '')), 'colour' => $colour];
}
$frame = (array) ($art['frame'] ?? []);
$meteors = array_map($img, (array) ($art['meteors'] ?? []));
// The Titan's poses, and a pose's clip where one has been made (clips/clips.json,
// scripts/art/stones-of-the-titan-drawn.py): the kit plays it in place of the still. Its gestures
// ({pose}-{move} there, e.g. idle-glance) go with it as `moves`, by name: the kit slips one in now
// and then between its loops. Two names are not gestures: `enter` and `leave` (command-enter), his
// way into the pose and back out of it to idle, which the kit plays once as he takes it and leaves it.
/** @var array<string, array<string, mixed>> $clips */
$clips = is_file("{$dir}/clips/clips.json") ? (array) json_decode((string) file_get_contents("{$dir}/clips/clips.json"), true) : [];
$there = static fn (array $clip): bool => is_file("{$dir}/".($clip['src'] ?? ''));
$host = [];
foreach ((array) ($art['host'] ?? []) as $pose => $meta) {
    $host[$pose] = ['src' => $img((string) $meta['src'])] + (array) $meta;
    $clip = $clips[$pose] ?? null;
    if (is_array($clip) && $there($clip)) {
        $host[$pose]['clip'] = ['src' => $img((string) $clip['src'])] + $clip;
        foreach ($clips as $key => $move) {
            if (is_array($move) && str_starts_with((string) $key, "{$pose}-") && $there($move)) {
                $host[$pose]['clip']['moves'][substr((string) $key, strlen((string) $pose) + 1)] = ['src' => $img((string) $move['src'])] + $move;
            }
        }
    }
}

return [
    'layout' => 'throne',
    'sound' => 'cosmos',
    // Recorded sound: public/audio/stones-of-the-titan/ (audio.json), built by scripts/audio/build.mjs.
    // The pack plays a cue's recording once it is decoded, its synthesised sound until then.
    'audio' => 'stones-of-the-titan',
    // Background music: the pack's ambience, a man humming with echo (sound-cosmos.js).
    'music' => true,
    'kit' => 'cosmos',
    'logo' => $img((string) ($art['logo'] ?? '')),
    'backgrounds' => [
        'day' => ['landscape' => $img('bg-day-landscape.webp'), 'portrait' => $img('bg-day-portrait.webp')],
        'night' => ['landscape' => $img('bg-night-landscape.webp'), 'portrait' => $img('bg-night-portrait.webp')],
    ],
    // Crystal outcrops in the lower corners (the page's "branch" slots). No lanterns: the kit's
    // asteroids drift instead.
    'scenery' => ['branch' => $img((string) ($art['scenery']['crystals'] ?? '')), 'lantern' => ''],
    'pedestal' => $img((string) ($art['pedestal'] ?? '')),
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
        'window' => [.36, .06, .19, .06]],
    // The throne layout's art: the tumble-win plaque and the feature cards.
    'tumblePlaque' => $img((string) ($art['tumble'] ?? '')),
    'tumbleRatio' => $tumbleSize ? round($tumbleSize[0] / $tumbleSize[1], 4) : 4.2,
    'cards' => array_map($img, (array) ($art['cards'] ?? [])),
    'banners' => array_map($img, (array) ($art['banners'] ?? [])),
    // colour: the float text and sparks when the symbol pays.
    'symbols' => $symbols,
    // The meteors, by value: [from, colour], highest first (slot-timeline.js starTier).
    'stars' => $meteors,
    'tiers' => [[100, 'sun'], [20, 'ember'], [6, 'jade'], [0, 'ice']],
    'introStars' => [$meteors['ember'] ?? '', $meteors['sun'] ?? ''],
    'fragments' => [],
    // The Titan: { pose: { src, cx, ar, k, feet, palm?, fist?, star?, head?, clip? } } for idle,
    // command, crush, roar, summon and waiting, full length (the throne layout stands him on
    // his rock by `feet`). Command is his aim, idle's own figure with the sceptre raised at the
    // reels, standing exactly where idle stands (the theme's style changes between the two
    // quickly). The points are where the kit's effects leave or reach his hands; `clip` is the
    // pose in motion (see $clips above).
    'host' => $host,
    'hostReactions' => [
        'win' => ['command', 2400, 3],
        'big' => ['roar', 4800, 6],
        'free' => ['summon', 3600, 5],
        'crush' => ['crush', 1700, 4],
    ],
    // A win lifts him a little and he settles, slowly; the shared springy hop is for a little host.
    'hostHop' => 'rise',
    // Not in the cosmos: caramel flames and dew drops (the kit's starfire does that job).
    'effects' => ['flames' => false, 'dew' => false],
    // A winning tumble takes its time: cracks race across the winners before they shatter.
    'pace' => ['hold' => 720, 'frost' => 360, 'after' => 240],
    'text' => [
        // The same tables as Trident of Poseidon: free spins come 1 in 380 spins, 1 in 184 with the ante.
        'anteOften' => __('about twice as often'),
        'freeSpins' => __('Meteors that land in a winning free spin join the Eclipse, and the Eclipse multiplies every winning free spin after.'),
        'tideName' => __('The Eclipse'),
        'superBuy' => __('Super Eclipse'),
        // The game info (slot-game.js rules()).
        'overview' => __('Stones of the Titan is a {cols}-reel, {rows}-row video slot set at the edge of the cosmos, before the obsidian Titan. Symbols pay anywhere on the grid, winning symbols tumble away for new ones to fall in, and meteor multipliers can strike on any spin. In free spins every winning meteor feeds the Eclipse, a multiplier that only ever grows.'),
        'multiplierTitle' => __('Meteor multipliers and the Eclipse'),
        'multipliers' => [
            __('Meteors are multiplier symbols. In the base game each meteor carries a value from {baseMultMin}× to {baseMultMax}×; in free spins meteors can reach {multMax}×.'),
            __('Base game: when a spin’s tumbling sequence ends with a win, the values of all meteors on the grid are added together and multiply the win from symbols. Meteors on a spin without a win have no effect.'),
            __('Free spins: the Eclipse starts at 0. When a free spin ends with a win, the values of the meteors on the grid are added to the Eclipse, and that spin’s win is multiplied by the whole Eclipse.'),
            __('The Eclipse never decreases: it multiplies every winning free spin until the feature ends. A winning free spin while the Eclipse is still 0 is paid without a multiplier.'),
        ],
        'volatility' => __('High volatility: on average this game pays less often, but its wins can be considerably larger.'),
        'headlines' => [[__('THE ECLIPSE'), __('MULTIPLIES EVERY WIN')]],
    ],
    'fx' => [
        'frostBurst' => $one('shatter-burst'),
        'frostRing' => $one('shockwave'),
        'twinkle' => $one('twinkle'),
        'fireworks' => $one('shatter-burst'),
        'rays' => $one('corona'),
        'comet' => $one('meteor-trail'),
        'crystals' => $list($fx, 'embers'),
        'sprinkles' => $list($fx, 'treasure'),
    ],
    // Only the kit uses these.
    'kitArt' => [
        'cracks' => $one('cracks'),
        'vortex' => $one('vortex'),
        'corona' => $one('corona'),
        'sweep' => $one('sweep'),
        'stardust' => $list($fx, 'stardust'),
        'asteroids' => $list((array) ($art['scenery'] ?? []), 'asteroids'),
        'eclipseRing' => $img((string) ($art['eclipse_ring'] ?? '')),
        // The backgrounds and where their streams of light fall (the build script finds them),
        // for the shader that makes the streams flow.
        'flow' => [
            'day' => ['landscape' => $img('bg-day-landscape.webp'), 'portrait' => $img('bg-day-portrait.webp'),
                'maskLandscape' => $img((string) ($art['flow']['day']['landscape'] ?? '')), 'maskPortrait' => $img((string) ($art['flow']['day']['portrait'] ?? ''))],
            'night' => ['landscape' => $img('bg-night-landscape.webp'), 'portrait' => $img('bg-night-portrait.webp'),
                'maskLandscape' => $img((string) ($art['flow']['night']['landscape'] ?? '')), 'maskPortrait' => $img((string) ($art['flow']['night']['portrait'] ?? ''))],
        ],
    ],
];
