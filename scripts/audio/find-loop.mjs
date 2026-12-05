/**
 * Finds loop points in a music track, for a game's config (scripts/audio/{game}.json).
 *
 *   node scripts/audio/find-loop.mjs <file>                    the tempo, best guesses first
 *   node scripts/audio/find-loop.mjs <file> <bpm> [from] [to] [beats per bar, 4] [slack s, 0.08]  the best loop per number of bars
 *
 * from/to (seconds) keep the loop clear of an intro or a fade at the end. Pick the longest loop
 * whose correlation (c) is high (above about 0.8), then listen to the seam in the game. If every
 * long loop matches poorly, the tempo may be slightly off: try the detector's exact figure (it
 * may report double the tempo) or a wider slack (0.25), and see whether the matches jump.
 *
 * The bars are taken from the loop actually found, so the loop keeps whole bars of the music's own
 * tempo even when the bpm given was a little off.
 */
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { openChrome } from './lib/chrome.mjs';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const [file, bpm, from, to, beats, slack] = process.argv.slice(2);
if (!file) {
    console.error('usage: node scripts/audio/find-loop.mjs <file> [bpm] [from] [to] [beats per bar]');
    process.exit(1);
}
const chrome = await openChrome({ port: 9352 });
try {
    await chrome.load(path.join(root, 'scripts/audio/lib/measure.js'));
    const opts = { tempo: !bpm };
    if (bpm) opts.loop = { bpm: Number(bpm), from: Number(from ?? 0), ...(to ? { to: Number(to) } : {}), beatsPerBar: Number(beats ?? 4), slack: Number(slack ?? 0.08) };
    const r = await chrome.evaluate(`measureAudio(${JSON.stringify(fs.readFileSync(file).toString('base64'))}, ${JSON.stringify(opts)})`);
    const { loops, ...rest } = r;
    console.log(JSON.stringify(rest));
    for (const l of loops ?? []) console.log(JSON.stringify(l));
} finally {
    chrome.close();
}
