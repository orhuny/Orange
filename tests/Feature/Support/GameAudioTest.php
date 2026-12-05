<?php

declare(strict_types=1);

use App\Support\GameAudio;

it("reads a game's built sound, every take with a versioned url", function (): void {
    $manifest = GameAudio::manifest('lucky-duck');

    expect($manifest)->not->toBeNull()
        ->and($manifest['cues'])->toHaveKeys(['tick', 'bet', 'start', 'win', 'loss', 'shot', 'crash', 'bed', 'music-0', 'music-1', 'music-2', 'music-3'])
        ->and($manifest['cues']['bet'])->toHaveCount(3)
        ->and($manifest['cues']['crash'][0]['url'])->toContain('audio/lucky-duck/crash.mp3?v=')
        ->and($manifest['cues']['crash'][0])->toHaveKeys(['gain', 'offset', 'end', 'peak'])
        ->and($manifest['cues']['music-0'][0])->toHaveKey('loop');
})->skip(fn (): bool => ! is_file(public_path('audio/lucky-duck/audio.json')), "Lucky Duck's sound is not built.");

it('has nothing for a game without built sound, or a folder that is not one', function (?string $folder): void {
    expect(GameAudio::manifest($folder))->toBeNull();
})->with([
    'no sound yet' => ['dice'],
    'none asked for' => [null],
    'outside public/audio' => ['../images'],
    'too deep' => ['a/b/c'],
]);
