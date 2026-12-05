# Trident of Poseidon: sound prompts

Audience: whoever generates the sound. Read the rules in [README.md](README.md) first, and its slot table for when each sound plays. Every prompt is complete; copy it as is.

Delivery: `storage/app/audio/trident-of-poseidon/`.

**Status (2026-12-05): delivered and in the game.**
- **Delivered:** all 31 sounds, generated with ElevenLabs, in `storage/app/audio/trident-of-poseidon/` with `sources.json` (each file's original name). The three that begin "A deep drum strike" were told apart by length: 3 s `big-big`, 4 s `big-mega`, 2.5 s `big-end`.
- **Built:** `node scripts/audio/build.mjs trident-of-poseidon`. Levels (from the synthesised pack's own) and loop points are in `scripts/audio/trident-of-poseidon.json`.
- **Music is on now:** its theme had effects only until the music came.
  - The shallows (83 bpm) and the abyss (100 bpm) each loop 8 bars (23.1 s and 19.2 s), with a two-beat crossfade at the seam.
  - Neither track repeats closely, so each loop's end was set by exact bar arithmetic, keeping the beat across the seam, rather than by matching the waveform.

**The game:** a 6×5 pay-anywhere slot with tumbles, under the sea. The base game is in the sunlit shallows; free spins sink into the glowing Abyss. Poseidon, with a coral crown, rises from a column of water as the host, and his sea creatures dart out to the winners. Multipliers are pearls that land in their shells. In free spins, the Tide grows as a running multiplier.

**The sound:** majestic, mysterious and wet. Harp plucks and glass bells over a deep, warm pad. Water is everywhere: splashes, bubbles and a rising swell. A soft low drum and an airy whoosh mark every strike, and a wordless choir rises out of the deep for free spins.

**Reject a take if:**
- it has thunder, lightning crackles or electric zaps (this is the sea, never the sky);
- it has a bright pop or cartoon feel;
- the water sounds like a toilet, a drain or a drink being slurped;
- the music has words (a wordless choir is fine).

### spin.wav · 0.5 s · keep 3

```text
A soft swirl of water with two low, round, bubbly blips. A gentle, calm underwater game sound, smooth and short.
```

### land.wav · 0.5 s · keep 3

```text
A soft, muffled underwater thud with a single tiny bubble. Gentle, rounded and short.
```

### win-0.wav · 0.6 s

```text
A single soft harp pluck with a tiny bubble. Neutral and understated, a quiet underwater tally sound.
```

### win-1.wav · 0.8 s

```text
Two rising harp plucks and a glassy bell note with a few bubbles. A light, bright underwater win sound.
```

### win-2.wav · 1 s

```text
A rising harp arpeggio with shimmering glass bells and a bubbly splash. A pleasant underwater win sound.
```

### win-3.wav · 1.5 s

```text
A rising harp glissando into a ringing glass bell chord, a splash and a stream of bubbles, with a soft low drum hit. A rewarding underwater win sound.
```

### win-4.wav · 2 s

```text
A sweeping harp glissando, ringing glass bells, a warm swell of strings and a deep drum hit with a big splash and coins. A majestic underwater win sound.
```

### build.wav · 1.5 s

```text
A rising underwater swell: water surging and rushing upward with a growing shimmer of glass bells, ending abruptly at its peak. Tense, majestic anticipation.
```

### pop-1.wav · 0.6 s · keep 3

```text
A watery splash and a burst of bubbles popping. Clean, satisfying and short.
```

### pop-2.wav · 0.8 s

```text
A bigger splash with many bubbles bursting and a glassy shimmer. A satisfying underwater burst.
```

### pop-3.wav · 1.2 s

```text
A huge splash like a wave crashing, a deep whoosh, bubbles boiling up and glass bells ringing. A powerful, satisfying underwater burst.
```

### buzz.wav · 0.6 s

```text
A quick swish of a fish darting through the water, leaving a trail of tiny bubbles. Light, fast and short.
```

### flame.wav · 1.5 s

```text
A whirlpool churning: water swirling and rushing in a circle as bubbles boil up. Powerful and exciting, underwater.
```

### scatter.wav · 1 s

```text
A shimmering bell rings one clear note over a warm harp chord, with a soft splash, in a deep underwater reverb. Magical and mysterious.
```

### star.wav · 0.8 s

```text
A pearl settles into a seashell: a glassy chime and a single bubble. Precious, delicate and short.
```

### stars.wav · 1.2 s

```text
A rush upward through water with a glassy trill and bubbles rising. Magical and quick.
```

### multiply.wav · 1.5 s

```text
A surge of water and a deep drum strike, with glass bells ringing and a rising harp. A powerful, majestic underwater hit.
```

### retrigger.wav · 1.5 s

```text
A rising call of harp and bells, with a splash. An exciting bonus moment under the sea.
```

### fs-start.wav · 4 s

```text
The sea opens: a harp glissando sweeps upward as a deep wordless choir rises out of the abyss, then a deep drum strike and a huge swell of water. Epic, mysterious and majestic.
```

### fs-end.wav · 3 s

```text
A gentle harp cadence settling on a warm chord, with soft bubbles rising to the surface. Calm and contented.
```

### big-big.wav · 3 s

```text
A deep drum strike and a big splash, then a majestic fanfare of French horns over harp and glass bells, with coins tumbling. A big win under the sea.
```

### big-mega.wav · 4 s

```text
A deep drum strike and a crashing wave, then a majestic fanfare of French horns and timpani over a harp glissando and glass bells, with a wordless choir swelling and coins pouring. A mega win under the sea, exciting.
```

### big-epic.wav · 5 s

```text
A huge orchestral fanfare of French horns, timpani and strings with a wordless choir, crashing waves, harp glissandi, ringing glass bells and a long shower of coins. An epic win under the sea, euphoric and majestic.
```

### big-max.wav · 6 s

```text
The biggest win of all: a colossal orchestral fanfare with a full wordless choir, French horns and timpani rolls, rising a key higher, enormous waves crashing, harp glissandi, bells and an endless cascade of coins. Godlike, majestic, maximum celebration under the sea.
```

### tick.wav · 0.5 s

```text
A soft glassy plink with a tiny bubble. Light and very short.
```

### big-end.wav · 2.5 s

```text
A deep drum strike, a splash, a warm wordless choir chord and a ringing bell. The majestic final hit of a big win under the sea.
```

### click.wav · 0.5 s · keep 3

```text
A tiny soft tap with a small bubble. Subtle underwater interface sound.
```

### intro.wav · 2.5 s

```text
A majestic underwater game intro: a whoosh falling, then at half a second a deep strike and a splash as a logo lands, a rising swell of water as a sea god rises up, a glassy chime and a breath of wordless choir. Mysterious and majestic.
```

### bed.wav · 20 s · loop

```text
A calm sunlit shallow sea heard from under the water: gentle currents, light bubbles rising, soft distant whale-like tones and a faint shimmer. Peaceful underwater ambience. Seamless loop.
```

## Music (off in the game today; generate last)

### music-base.wav · the sunlit shallows

```text
Instrumental calm underwater fantasy music, 83 BPM, D minor, 4/4. Flowing harp arpeggios, glass bell tones, a deep warm synth pad and a soft low hand drum. Majestic, serene and mysterious, sunlight through shallow water. Loopable, steady, no intro and no ending.
```

### music-free.wav · free spins in the Abyss

```text
Instrumental epic deep-sea fantasy music, 100 BPM, D minor, 4/4. Deep pulsing low drums, a driving harp ostinato, a dark choir-like pad, glowing bell tones and swelling low strings. Mysterious, powerful and tense, the glowing abyss. Loopable, steady, no intro and no ending.
```
