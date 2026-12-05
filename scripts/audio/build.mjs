/**
 * Builds a game's served sound from the raw deliveries.
 *
 *   node scripts/audio/build.mjs tutti-frutti
 *   node scripts/audio/build.mjs deep-dive/jackpot-reef     (a game with skins: one folder per skin)
 *
 * Reads storage/app/audio/{game}/ (one file per cue, named as in docs/audio/{game}-prompts.md;
 * extra takes as {cue}-2, {cue}-3) and scripts/audio/{game}.json, and writes public/audio/{game}/:
 * the files, unchanged, and audio.json, which the page reads (resources/views/games/slot.blade.php)
 * and the sound pack plays from (public/js/orange/sound-files.js).
 *
 * The files are served as delivered (no re-encoding, so no ffmpeg). What playing them needs is in
 * audio.json, per take:
 * - offset and end: where the sound starts (its leading silence skipped) and where its tail ends;
 * - peak: its loudest moment (s), where a build-up is cut to land on its burst;
 * - gain (dB): brings the take to its cue's target loudness at the speakers. Every take of a cue
 *   is levelled on its own, so the game can rotate them;
 * - loop (music and ambience): the loop's start and end, and how long the end is crossfaded
 *   into the start (found with scripts/audio/find-loop.mjs).
 *
 * The config ({game}.json):
 * - chain: the dB between a file and the speakers on each bus (the pack's bus gain and the page's
 *   master), so targets are what the player hears;
 * - ceiling (dBFS, default -1): no take's peak goes above it at the speakers, whatever its target;
 * - cues: { target, measure ('mmax' the loudest 400 ms, the default for effects, or 'lufs'
 *   integrated, for loops), bus ('sfx' or 'music'), loop }.
 * Targets started from the synthesised pack's measured levels, so the mix stays as it was.
 *
 * Needs Node 22+ and Google Chrome (headless; it decodes and measures in the browser's engine).
 */
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { openChrome } from './lib/chrome.mjs';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const game = process.argv[2];
if (!game || !/^[a-z0-9-]+(\/[a-z0-9-]+)?$/.test(game)) {
    console.error('usage: node scripts/audio/build.mjs <game>');
    process.exit(1);
}
const config = JSON.parse(fs.readFileSync(path.join(root, `scripts/audio/${game}.json`), 'utf8'));
const rawDir = path.join(root, `storage/app/audio/${game}`);
const outDir = path.join(root, `public/audio/${game}`);
const round = (v, d) => Math.round(v * 10 ** d) / 10 ** d;

// Each cue's takes: {cue}.mp3, {cue}-2.mp3, … (wav works too)
const raw = fs.readdirSync(rawDir).filter((f) => /\.(mp3|wav)$/i.test(f)).sort();
const takesOf = (cue) => raw.filter((f) => new RegExp(`^${cue}(-\\d+)?\\.(mp3|wav)$`, 'i').test(f))
    .sort((a, b) => a.length - b.length || a.localeCompare(b));
const missing = Object.keys(config.cues).filter((cue) => takesOf(cue).length === 0);
const unknown = raw.filter((f) => !Object.keys(config.cues).some((cue) => takesOf(cue).includes(f)));
if (unknown.length) console.warn(`not a cue in ${game}.json, skipped: ${unknown.join(', ')}`);
if (missing.length) console.warn(`not delivered yet (the synth plays these; a missing song, the nearest delivered one): ${missing.join(', ')}`);

const chrome = await openChrome();
const manifest = { cues: {} };
let problems = 0;
try {
    await chrome.load(path.join(root, 'scripts/audio/lib/measure.js'));
    fs.rmSync(outDir, { recursive: true, force: true });
    fs.mkdirSync(outDir, { recursive: true });
    for (const [cue, spec] of Object.entries(config.cues)) {
        const takes = [];
        for (const file of takesOf(cue)) {
            const m = await chrome.evaluate(`measureAudio(${JSON.stringify(fs.readFileSync(path.join(rawDir, file)).toString('base64'))})`);
            const level = spec.measure === 'lufs' ? m.lufs : m.mmax;
            const chain = config.chain[spec.bus ?? 'sfx'];
            // To its target, but its peak no higher than the ceiling at the speakers (-1 dBFS)
            const ceiling = config.ceiling ?? -1;
            let gain = round(spec.target - level - chain, 1);
            if (m.peak + gain + chain > ceiling) {
                const capped = round(ceiling - m.peak - chain, 1);
                console.warn(`${file}: held ${round(gain - capped, 1)} dB under its target, so its peak stays at ${ceiling} dBFS`);
                gain = capped;
            }
            const take = spec.loop
                ? { file, gain, loop: spec.loop }
                // Keep 5 ms before the first sound, so its attack stays whole
                : { file, offset: round(Math.max(0, m.lead - 0.005), 3), end: round(Math.min(m.duration, m.end + 0.02), 3), gain, peak: m.loudest };
            if (spec.loop && spec.loop.end + (spec.loop.fade ?? 0) > m.duration) {
                console.error(`${file}: the loop's end and crossfade pass the file's end (${m.duration} s)`);
                problems++;
            }
            console.log(`${file.padEnd(16)} ${String(m.duration).padStart(6)} s  ${spec.measure ?? 'mmax'} ${String(level).padStart(6)}  gain ${String(gain).padStart(5)} dB${take.offset ? `  skip ${take.offset} s` : ''}`);
            fs.copyFileSync(path.join(rawDir, file), path.join(outDir, file));
            takes.push(take);
        }
        if (takes.length) manifest.cues[cue] = takes;
    }
} finally {
    chrome.close();
}
fs.writeFileSync(path.join(outDir, 'audio.json'), JSON.stringify(manifest, null, 1) + '\n');
console.log(`${Object.keys(manifest.cues).length} cues → public/audio/${game}/audio.json`);
if (problems) process.exit(1);
