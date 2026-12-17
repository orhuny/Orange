<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;

/*
 * The hosts in motion: a theme hands each pose's clip, its gestures and its way in and out to the
 * page (resources/views/games/slot/host-clips.php), which plays them (host-clips.js).
 */

/** A theme's `host`, read with the public folder at $dir (its own scope: theme.php sets $art and $dir). */
function hostOf(string $theme, string $dir): array
{
    app()->usePublicPath($dir);

    return (static fn (): array => require resource_path("views/games/slot/themes/{$theme}/theme.php"))()['host'];
}

dataset('hosts', [
    'Poseidon' => ['trident-of-poseidon', 'poseidon', 'point'],
    'the Queen' => ['sugar-orchard', 'queen', 'kiss'],
]);

it('gives a pose its clip, its gestures and its way in and out, and only while their files are there', function (string $theme, string $host, string $win): void {
    $dir = sys_get_temp_dir().'/host-clips-'.bin2hex(random_bytes(4));
    $art = "{$dir}/images/{$theme}";
    mkdir("{$art}/clips", 0777, true);
    $pose = fn (string $name): array => ['src' => "host/{$host}-{$name}.webp", 'cx' => 0.5, 'ar' => 1.0, 'k' => 1];
    file_put_contents("{$art}/art.json", json_encode(['host' => ['idle' => $pose('idle'), $win => $pose($win), 'waiting' => $pose('waiting')]]));
    $clip = fn (string $name, float $secs = 6.0, bool $loop = true): array => ['src' => "clips/{$host}-{$name}.webm", 'x' => -0.04, 'y' => -0.2, 'w' => 1.08, 'h' => 1.2, 'secs' => $secs, 'loop' => $loop];
    file_put_contents("{$art}/clips/clips.json", json_encode([
        'idle' => $clip('idle'), 'idle-glance' => $clip('idle-glance', 3.0), 'idle-laugh' => $clip('idle-laugh', 3.0),
        $win => $clip($win, 3.0), "{$win}-enter" => $clip("{$win}-enter", 0.667, false), "{$win}-leave" => $clip("{$win}-leave", 0.583, false),
        'waiting-yawn' => $clip('waiting-yawn', 3.0),
    ]));
    foreach (['idle', 'idle-glance', $win, "{$win}-enter", 'waiting-yawn'] as $made) { // the laugh and the way out aren't there
        file_put_contents("{$art}/clips/{$host}-{$made}.webm", 'webm');
    }

    try {
        $poses = hostOf($theme, $dir);
        $idle = $poses['idle']['clip'];
        expect($idle)->toMatchArray(['x' => -0.04, 'y' => -0.2, 'w' => 1.08, 'h' => 1.2, 'loop' => true]);
        expect((string) $idle['src'])->toEndWith("images/{$theme}/clips/{$host}-idle.webm?v=".filemtime("{$art}/clips/{$host}-idle.webm"));
        expect((string) $poses['idle']['src'])->toContain("images/{$theme}/host/{$host}-idle.webp");
        // Its gestures go with the pose's own clip, by name; one whose file is missing is left out.
        expect(array_keys($idle['moves']))->toBe(['glance']);
        expect($idle['moves']['glance'])->toMatchArray(['secs' => 3.0]);
        // The way into the win and out of it go with it too (here only the way in is there).
        expect(array_keys($poses[$win]['clip']['moves']))->toBe(['enter']);
        expect($poses[$win]['clip']['moves']['enter'])->toMatchArray(['loop' => false, 'secs' => 0.667]);
        // No gesture without the pose's own clip to come back to.
        expect($poses['waiting'])->not->toHaveKey('clip');
    } finally {
        File::deleteDirectory($dir);
    }
})->with('hosts');

it('has a whole loop of three seconds in every built clip, and a file for each', function (string $theme, string $host): void {
    $dir = public_path("images/{$theme}");
    $clips = json_decode((string) file_get_contents("{$dir}/clips/clips.json"), true);
    $art = json_decode((string) file_get_contents("{$dir}/art.json"), true);

    expect($clips)->toHaveKey('idle');
    foreach ($clips as $name => $clip) {
        expect(is_file("{$dir}/{$clip['src']}"))->toBeTrue("{$name}: {$clip['src']} is missing");
        expect($clip['src'])->toBe("clips/{$host}-{$name}.webm");
        // Every pose of a clip is one the page has.
        expect($art['host'])->toHaveKey(explode('-', (string) $name)[0]);
        if ($clip['loop']) {
            // A loop lasts a whole number of motions (3 s each), so it comes round to its first frame.
            expect(fmod(round($clip['secs'] * 24), 72.0))->toBe(0.0, "{$name}: {$clip['secs']} s");
        }
        // Its box reaches over the whole still, which it starts and ends on.
        expect($clip['x'])->toBeLessThanOrEqual(0.0)
            ->and($clip['y'])->toBeLessThanOrEqual(0.0)
            ->and($clip['x'] + $clip['w'])->toBeGreaterThanOrEqual(1.0)
            ->and($clip['y'] + $clip['h'])->toBeGreaterThanOrEqual(0.99);
    }
})->with('hosts')->skip(
    fn (): bool => ! is_file(public_path('images/trident-of-poseidon/clips/clips.json')) || ! is_file(public_path('images/sugar-orchard/clips/clips.json')),
    'The clips are not built.',
);
