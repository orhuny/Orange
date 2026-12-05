# Sugar Orchard: sound prompts

Audience: whoever generates the sound. Read the rules in [README.md](README.md) first, and its slot table for when each sound plays. Every prompt is complete; copy it as is.

Delivery: `storage/app/audio/sugar-orchard/`.

**Status (2026-12-05): delivered and in the game.**
- **Delivered:** all 31 sounds, generated with ElevenLabs. They are in `storage/app/audio/sugar-orchard/`; `sources.json` records each file's original name.
- **Built:** `node scripts/audio/build.mjs sugar-orchard` builds them into `public/audio/sugar-orchard/`. The levels (from the synthesised pack's own, which is louder than Tutti Frutti's) and the loop points are in `scripts/audio/sugar-orchard.json`.
- **To redo a sound:** regenerate it with its prompt below, replace the file, and rerun the build.
- **Music is on now:** its theme had effects only until the music came. The day's tune loops 8 bars (18.5 s at 104 BPM; it fades out from 28 s). The night's tune loops 12 bars (23.6 s).
- **`pop-3`:** very spiky, so it plays 3 dB under its target to keep its peak at −1 dBFS. A take with a softer attack could be louder.
- **The build-up** peaks at 0.65 s; the game cuts it there and lands that peak on the burst.

**The game:** a 6×5 pay-anywhere slot with tumbles, set in a candy orchard at golden hour. Fruit and sweets burst in a sugar-frost explosion when they win. The host is the Queen Bee, and her worker bees fly out to the winners. Multipliers are candy stars. The scatter is a gift basket. Free spins are the orchard at night, with lanterns and fireflies.

**The sound:** sweet, sunny and charming, a storybook candy world. A little orchard band plays: marimba, pizzicato strings, a glockenspiel tune, warm upright bass, shaker and claps. The effects are soft wooden thunks, juicy pops, crunchy sugar, glassy chimes, bells and fanfares.

**The user's standing feedback:** the spin must be soft, round and sweet, never a slot-machine clatter or a ringing bell. A gentle candy shuffle with bubbly bloops works best.

**Reject a take if:**
- it sounds like a mechanical slot machine (reels, levers, bells ringing on every spin);
- it is shrill, metallic or harsh;
- it has a steel drum, a nylon guitar or a lounge feel (that is Tutti Frutti's sound);
- the music has vocals.

### spin.wav · 0.5 s · keep 3

```text
A soft, sweet candy shuffle with two round, bubbly bloops gliding upward and a faint glockenspiel twinkle. Gentle, cute and satisfying, a soft and short mobile puzzle game sound.
```

### land.wav · 0.5 s · keep 3

```text
A soft wooden thunk of a little crate of candy settling, with a tiny sugary rattle. Warm, gentle, rounded and short, sweet game sound.
```

### win-0.wav · 0.6 s

```text
A single soft wooden marimba tap with a tiny coin tick. Neutral and understated, a quiet game tally sound.
```

### win-1.wav · 0.8 s

```text
Two quick sweet marimba notes rising and a light glockenspiel sparkle. Cheerful candy game sound, small and bright.
```

### win-2.wav · 1 s

```text
A bright rising marimba and glockenspiel arpeggio with a crunchy sugar sparkle and a soft hand clap. Happy candy orchard game win sound.
```

### win-3.wav · 1.5 s

```text
A cheerful rising run of marimba, pizzicato strings and glockenspiel, ending in a bright chime and a handful of coins. Sweet, joyful candy orchard win sound.
```

### win-4.wav · 2 s

```text
A joyful little fanfare of glockenspiel, marimba and soft French horns rising to a bright chord, with claps, sparkles and a shower of coins. Sweet, celebratory candy orchard win sound.
```

### build.wav · 1.5 s

```text
A sugary rising swell: frost crackling as it forms a crust, over a rising shimmer of glockenspiel and soft strings that ends abruptly at its peak. Sweet, tense anticipation.
```

### pop-1.wav · 0.6 s · keep 3

```text
A juicy candy bursting with a soft pop and a crunchy sugar crackle, tiny crystals tinkling. Satisfying, sweet and short.
```

### pop-2.wav · 0.8 s

```text
Several candies bursting at once: juicy pops, a crunchy sugar-frost shatter and sparkling sugar crystals scattering. A satisfying, sweet candy explosion.
```

### pop-3.wav · 1.2 s

```text
A big sugar-frost explosion: a crisp crunchy shatter, juicy pops, a soft boom and a shower of glittering sugar crystals tinkling down. Very satisfying, sweet and celebratory.
```

### buzz.wav · 0.6 s

```text
A little swarm of cute honeybees whooshing past quickly, soft friendly buzzing with a playful flutter of wings. Light, charming and short.
```

### flame.wav · 1.5 s

```text
A warm roaring whoosh as caramel flames ignite, then burning sugar crackling and bubbling. Sweet, hot and exciting.
```

### scatter.wav · 1 s

```text
A bright, sweet handbell rings one clear note with a warm ring-out, over a soft wooden thump like a gift basket landing. Magical and cheerful.
```

### star.wav · 0.8 s

```text
A glassy, sparkling chime as a candy star lands, with a soft twinkle. Magical, sweet and short.
```

### stars.wav · 1.2 s

```text
A quick airy rush upward with a glittering glockenspiel trill, like sparkling candy stars flying away. Magical and sweet.
```

### multiply.wav · 1.5 s

```text
A bright fanfare hit of French horns and glockenspiel with a sparkling cymbal swell, as a multiplier lands on a win. Exciting, sweet and celebratory.
```

### retrigger.wav · 1.5 s

```text
A cheerful handbell call and a quick marimba run up the scale, with sparkles. An exciting bonus moment in a sweet candy game.
```

### fs-start.wav · 4 s

```text
A snare drum roll building into a joyful fanfare of French horns, glockenspiel and pizzicato strings, with a cymbal crash and sparkles. A magical candy orchard bonus round begins: exciting and celebratory.
```

### fs-end.wav · 3 s

```text
A gentle cadence on marimba, pizzicato strings and glockenspiel, settling on a warm major chord with a soft sparkle. A contented, sweet ending.
```

### big-big.wav · 3 s

```text
A celebratory fanfare of bright French horns and glockenspiel with a cymbal crash, happy claps and a pouring of coins. A big win in a sweet candy game.
```

### big-mega.wav · 4 s

```text
A bigger celebratory fanfare: full French horns, timpani hits, glockenspiel and marimba runs, cymbals, claps and a cascade of coins and sparkles. A mega win in a sweet candy game, exciting and joyful.
```

### big-epic.wav · 5 s

```text
A grand orchestral fanfare with French horns, timpani, glockenspiel and warm strings, swelling cymbals, claps, and a long shower of coins and glittering sugar crystals. An epic win in a sweet candy game, euphoric.
```

### big-max.wav · 6 s

```text
The biggest win of all: a triumphant full orchestra fanfare with French horns, timpani rolls, glockenspiel, chimes and sparkles, rising a key higher, huge cymbal swells and an endless cascade of coins. A sweet candy game at maximum celebration.
```

### tick.wav · 0.5 s

```text
A single small coin tick with a tiny sparkle. Light, bright and very short.
```

### big-end.wav · 2.5 s

```text
A kick drum and a cymbal crash with a warm French horn chord and a bell ringing out. The satisfying final hit of a big win in a sweet candy game.
```

### click.wav · 0.5 s · keep 3

```text
A tiny soft wooden tap, like tapping the lid of a candy jar. Subtle, cute interface sound.
```

### intro.wav · 2.5 s

```text
A sweet game intro: a soft whoosh falling, then at half a second a kick drum and a bright French horn and glockenspiel flourish as a logo lands, quick juicy pops, sparkling chimes, a soft rising whoosh of wings and a high twinkle. Charming, magical and polished.
```

### bed.wav · 20 s · loop

```text
A sunny candy orchard at golden hour: a gentle breeze in the fruit trees, soft distant birdsong, a lazy honeybee drifting by and leaves rustling. Warm and peaceful ambience. Seamless loop.
```

## Music (off in the game today; generate last)

### music-base.wav · the base game

```text
Instrumental sweet and sunny orchard tune, 104 BPM, F major, 4/4. Marimba, pizzicato strings, a glockenspiel melody, warm upright bass, shaker and light claps. Playful, charming and feel-good, a storybook candy world. Loopable, steady, no intro and no ending.
```

### music-free.wav · free spins, the orchard at night

```text
Instrumental magical night-time orchard tune, 122 BPM, F major, 4/4. Marimba, pizzicato strings, a glockenspiel melody and upright bass, with lively claps, a soft drum groove and twinkling celesta like fireflies among lanterns. Exciting, enchanted and festive. Loopable, steady, no intro and no ending.
```
