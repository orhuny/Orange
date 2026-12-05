<?php

declare(strict_types=1);

namespace App\Support;

/**
 * A game's recorded sound, for its page: public/audio/{folder}/audio.json (built by
 * scripts/audio/build.mjs) with each take's versioned url. The page hands it to its sound pack
 * (public/js/orange/sound-files.js plays it); a game without one synthesises everything.
 *
 * See docs/audio/README.md.
 */
final class GameAudio
{
    /**
     * @return array{cues: array<string, list<array<string, mixed>>>}|null null when the folder has no built sound
     */
    public static function manifest(?string $folder): ?array
    {
        if ($folder === null || preg_match('#^[a-z0-9-]+(/[a-z0-9-]+)?$#', $folder) !== 1) {
            return null;
        }
        $dir = "audio/{$folder}";
        $file = public_path("{$dir}/audio.json");
        if (! is_file($file)) {
            return null;
        }
        $decoded = json_decode((string) file_get_contents($file), true);
        $cues = is_array($decoded) && is_array($decoded['cues'] ?? null) ? $decoded['cues'] : [];
        $out = [];
        foreach ($cues as $cue => $takes) {
            foreach ((array) $takes as $take) {
                if (! is_array($take) || ! is_string($take['file'] ?? null) || ! is_file(public_path("{$dir}/{$take['file']}"))) {
                    continue;
                }
                $out[(string) $cue][] = $take + ['url' => asset("{$dir}/{$take['file']}").'?v='.filemtime(public_path("{$dir}/{$take['file']}"))];
            }
        }

        return $out === [] ? null : ['cues' => $out];
    }
}
