# Deep Dive: sound prompts

Audience: whoever generates the sound. Read the rules in [README.md](README.md) first. Every prompt is complete; copy it as is.

**The game:** a crash game. A submarine dives and the multiplier climbs until it is crushed; players cash out before that. Deep Dive has two skins, and each has its own sound. The player picks the skin.

**The moments, in both skins:**

| File | When it plays |
|---|---|
| `tick` | betting opens for the next dive |
| `bet` | the player places a bet |
| `start` | the dive begins |
| `win` | the player cashes out |
| `loss` | the player's bet is lost |
| `mine` | a sea mine closes in on the sub: a warning (it may hit, or pass) |
| `crash` | the dive ends: a sea mine hits the submarine (everyone hears it) |
| `bed` | the ambience under the music, always |

**Status (2026-12-05): delivered and in the game, both skins.**
- **Delivered:** generated with ElevenLabs, in `storage/app/audio/deep-dive/jackpot-reef/` and `…/gothic-nightmare/`, each with `sources.json` (each file's original name).
- **Built:** `node scripts/audio/build.mjs deep-dive/jackpot-reef` (and `deep-dive/gothic-nightmare`). Levels and loop points are in `scripts/audio/deep-dive/`.
- **The scene:** `resources/views/crash/scenes/dive/scene.php` maps each skin to its folder (`audio`).
- **The crash:** each skin's crash recording is timed so that its loudest moment lands on the picture's flash, the page's `--boom-at` (`BOOM_AT` in `sound-jackpot.js` and `sound-gothic.js`). Since the sea mines (2026-12-11), that is the mine's blast at 0.35 s in both skins: the nearest mine lunges at the hull and touches it at 0.25 s. A take's sound before its loudest moment is cut to fit, so the boom must come early in the file.
- **The sea mines (2026-12-11), not delivered yet:**
  - `mine` (both skins): until it is delivered, the packs synthesise it.
  - Jackpot Reef's sea-mine `crash`: until then, the old implosion take plays, timed to the blast.
- **Jackpot Reef's band:**
  - The four loops play at 110, 118, 126 and 136 bpm, crossfading as the sub goes deeper.
  - `music-1` loops 12 bars almost exactly.
  - `music-0`, `music-2` and `music-3` change more as they go, so they loop 12–13 bars with a two-beat crossfade at the seam.
- **Gothic Nightmare's waltz:** loops 12 bars of 3/4 (24.5 s) with a two-beat crossfade. A tighter 6-bar loop (12 s, a near-exact match) is the fallback if the seam shows.
- **Extra takes:** `bet` has three takes for Gothic and two for Jackpot; the game rotates them.

---

## Jackpot Reef

Delivery: `storage/app/audio/deep-dive/jackpot-reef/`.

**The sound:** lively, sunny and a little cheesy, like a party on a tropical reef. A tropical pop band plays and follows the dive: steel drum, marimba, slap-pop bass, bright drums and punchy brass stabs. The deeper the sub goes, the wilder the band. The effects are coins, a cash register, fanfares, bubbles, a slide whistle and a sad trombone.

**Reject a take if:**
- it is scary, dark or aggressive;
- the music has vocals;
- it sounds like reggae or dub;
- an effect is harsh or distorted.

### tick.wav · 1 s

```text
A bright steel drum plays three quick rising notes, ding-ding-ding, with a small glittering sparkle at the end. Cheerful tropical game notification, clean and bright, polished casino game sound.
```

### bet.wav · 0.6 s · keep 3

```text
A few gold coins drop into a metal slot with a satisfying clink, followed by two quick rising marimba plinks. Cheerful, crisp, short, polished casino game sound.
```

### start.wav · 2 s

```text
A cartoon submarine starts its dive: a quick snare drum roll into a cymbal crash and a punchy brass hit, then a deep rushing whoosh of water as the sub plunges down, with a stream of bubbles. Upbeat, fun and energetic, polished casino game sound.
```

### win.wav · 2.5 s

```text
A big happy cash-out: a cash register bell ka-ching, a shower of gold coins pouring onto a pile, and a short triumphant tropical brass fanfare ending on a big bright chord with a steel drum flourish. Joyful, fun, polished casino win sound.
```

### loss.wav · 2 s

```text
A comedic sad trombone plays four descending notes, wah, wah, wah, waaah, the last one wobbling. Light-hearted cartoon fail sound, soft and friendly.
```

### crash.wav · 3 s

```text
A cartoon submarine is crushed deep under the sea: the metal hull groans and strains, a rivet pops off with a ping, the metal cracks and crumples, then a big muffled underwater boom with a cymbal crash, gold coins scattering everywhere and a slide whistle falling down. Comic, punchy and satisfying.
```

### crash.wav, the sea-mine version · 3 s

From 2026-12-11, a sea mine hits the sub instead of the hull imploding (see [docs/art/deep-dive-prompts.md](../art/deep-dive-prompts.md)). This take replaces the one above. Before delivering it, rename the old raw file to `crash-implode.wav`.

The warning beeps are `mine.wav` now. The boom must come within the first 0.3 s: the game times it to the blast, 0.35 s after the crash, and cuts what comes before.

```text
A cartoon sea mine slams into a submarine deep under the sea: a quick hollow metal clonk, then straight away a big muffled underwater boom with a cymbal crash, a rush of bubbles, gold coins scattering everywhere and a slide whistle falling down. Comic, punchy and satisfying.
```

### mine.wav · 0.6 s

Plays as each sea mine rises at the sub during the dive, a moment before it passes a hair from the hull. Several play in a round, faster as the dive goes deeper. Make it short and tense but light: it must not tire.

```text
Two quick high electronic warning beeps, like a cartoon submarine's sonar alarm, bright and clean, with a tiny underwater bubble at the end. Tense but playful, short, polished casino game sound.
```

### bed.wav · 20 s · loop

```text
Calm underwater ambience on a sunny tropical reef: gentle water movement, soft bubbles rising in the distance, faint muffled clicks of reef life and a warm submerged hush. Seamless loop.
```

### Music: four loops, one per depth

The game crossfades from one to the next as the sub goes deeper. All four use the same band and key, and speed up.

#### music-0.wav · betting, between dives

```text
Instrumental tropical pop groove for a cheerful casino game, 110 BPM, C major, 4/4. A catchy steel drum hook, marimba, slap-pop bass, light drums with shaker and short brass stabs. Sunny, playful and a little cheesy, relaxed: waiting for the next round. Loopable, steady, no intro and no ending.
```

#### music-1.wav · diving

```text
Instrumental tropical pop groove for a cheerful casino game, 118 BPM, C major, 4/4. A catchy steel drum hook, marimba, slap-pop bass, a full drum kit with shaker and punchy brass stabs. Sunny and upbeat with more drive: the adventure has begun. Loopable, steady, no intro and no ending.
```

#### music-2.wav · deep

```text
Instrumental tropical pop groove for a cheerful casino game, 126 BPM, C major, 4/4. The steel drum hook gets faster, the brass section plays punchy riffs, busy slap-pop bass, marimba runs, driving drums with open hi-hats and congas. Exciting and building, a party getting wilder. Loopable, steady, no intro and no ending.
```

#### music-3.wav · the abyss

```text
Instrumental tropical pop groove for a cheerful casino game, 136 BPM, C major, 4/4. Maximum party energy: the steel drum hook an octave up, big brass riffs, double-time hi-hats, cymbal crashes on every phrase, congas, timbales and a pumping slap-pop bass. Thrilling and euphoric, on the edge. Loopable, steady, no intro and no ending.
```

---

## Gothic Nightmare

Delivery: `storage/app/audio/deep-dive/gothic-nightmare/`.

**The sound:** a dark storybook fairy tale, whimsical and spooky, never gory. A music box, a harpsichord, a church bell, a pipe organ and a theremin in a vast cathedral reverb, and a slow waltz in D minor.

**Reject a take if:**
- it has screams, jump scares or gore;
- it is horror-film harsh or distorted;
- the music has vocals or a modern beat.

### tick.wav · 1 s

```text
A delicate music box plays three tinkling notes in a minor key, with a soft echo in a vast stone cathedral. Whimsical and eerie, a dark storybook game sound, clean and polished.
```

### bet.wav · 0.6 s · keep 3

```text
Two quick harpsichord notes, plink-plonk, dry and crisp, with a touch of cathedral echo. Quirky, whimsical gothic storybook game sound.
```

### start.wav · 2.5 s

```text
A deep church bell tolls once, a dark pipe organ chord swells beneath it, and a theremin wails eerily downward as something sinks into dark water. Spooky, whimsical gothic storybook, in a vast cathedral reverb.
```

### win.wav · 2.5 s

```text
A music box flourish climbs and resolves happily to a major chord, with a glittering celesta sparkle and a warm pipe organ note beneath it. Enchanted and magical, sweet relief in a dark fairy tale, cathedral reverb.
```

### loss.wav · 2 s

```text
A music box winding down and slowing to a stop, its last notes stretching and drooping slightly out of tune. Melancholy and whimsical, a gothic storybook sound.
```

### crash.wav · 3.5 s

```text
A cracked church bell clangs once, thunder rolls, a dissonant pipe organ stab, and old ship timbers groan and splinter underwater, fading into a long cathedral echo. A dark storybook nightmare, dramatic and theatrical.
```

### mine.wav · 0.8 s

Plays as each sea mine rises at the sub during the dive, a moment before it passes a hair from the hull. Several play in a round, faster as the dive goes deeper: short and eerie, never a scare.

```text
A cracked music box plays two quick warning notes a tritone apart, high and slightly out of tune, with a soft echo in a vast stone cathedral. Eerie and tense but whimsical, a dark storybook game sound.
```

### bed.wav · 20 s · loop

```text
Haunting ambience in a sunken gothic cathedral under the sea: slow deep water currents, distant muffled creaks of old timber, faint wind moaning through stone arches and a far-off bell resonance. Eerie and calm. Seamless loop.
```

### music.wav · the waltz, all the time

```text
Instrumental dark storybook waltz, 88 BPM, D minor, 3/4, chords D minor, B-flat, G minor, A. A music box melody over harpsichord, pizzicato strings and a soft pipe organ, with an eerie theremin line and a distant church bell, in a large cathedral reverb. Whimsical, macabre and enchanting, a gothic fairy tale. Loopable, steady, no intro and no ending.
```
