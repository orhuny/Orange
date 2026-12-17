<?php

declare(strict_types=1);

/*
 * A theme's host poses with their clips, for the page (themes/{theme}/theme.php `host`): each
 * pose of art.json `host` with its URL, and its clip where one has been made (clips/clips.json,
 * built by scripts/art/host-drawn.py or stones-of-the-titan-drawn.py), which host-clips.js plays
 * in place of the still. A pose's gestures ({pose}-{move} there, e.g. idle-glance) go with its
 * clip as `moves`, by name: the page slips one in now and then between its loops. Two names are
 * not gestures: `enter` and `leave` (point-enter), the way into the pose and back out of it to
 * idle, which the page plays once as the host takes it and leaves it. A clip whose file is
 * missing is left out.
 *
 * Returns a function: theme.php files are required more than once in a request.
 */

return static function (string $dir, callable $img, array $poses): array {
    /** @var array<string, array<string, mixed>> $clips */
    $clips = is_file("{$dir}/clips/clips.json") ? (array) json_decode((string) file_get_contents("{$dir}/clips/clips.json"), true) : [];
    $there = static fn (array $clip): bool => is_file("{$dir}/".($clip['src'] ?? ''));
    $host = [];
    foreach ($poses as $pose => $meta) {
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

    return $host;
};
