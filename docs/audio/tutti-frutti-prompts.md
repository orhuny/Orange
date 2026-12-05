# Tutti Frutti: sound prompts

Audience: whoever generates the sound. Read the rules in [README.md](README.md) first, and its slot table for when each sound plays. Every prompt is complete; copy it as is.

Delivery: `storage/app/audio/tutti-frutti/`.

**Status (2026-12-05): delivered and in the game.**
- **Delivered:** all 31 sounds, generated with ElevenLabs. They are in `storage/app/audio/tutti-frutti/`; `sources.json` records each file's original name.
- **Built:** `node scripts/audio/build.mjs tutti-frutti` builds them into `public/audio/tutti-frutti/`. The levels and loop points are in `scripts/audio/tutti-frutti.json`.
- **To redo a sound:** regenerate it with its prompt below, replace the file, and rerun the build.
- **One take only:** `scatter` (its second download was the same file).
- **Worth regenerating:** `music-base` came out 30 s long and fades out from 24 s, so it loops only 8 bars (16 s). A 60–90 s take would repeat less often; find its loop with `scripts/audio/find-loop.mjs`. `music-free` loops 14 bars (27 s).
- **The juice:** the game plays `pop-1`, `pop-2` or `pop-3` for a line's juice, by how much fruit bursts.
- **Kisses (the user, 2026-12-05: "too much all the time"):**
  - Her recorded kiss is only for her own kisses: a line won with a multiplier kiss, a girl being picked, and the farewell after free spins.
  - It plays once, never doubled, and at most once every 8 s. The farewell kiss always plays.
  - A kiss locket landing, or a kiss joining Amore, plays a soft vibraphone note instead (`line`).
  - `amore` (itself a kiss) is no longer built or played.
  - Don't add a kiss to any frequent sound.

**The game:** a classic lines slot, 5 reels by 3 rows with 20 lines, at a glamorous beach club on the Italian Riviera. The base game is at noon; free spins are the Neon Night, the same terrace after dark with neon signs and heart-shaped fireworks over the bay. Two hostesses, picked by the player, flank the reels and blow kisses. The wild is the kiss, a heart-shaped locket that can carry a multiplier. The scatter is the house cocktail. In free spins every kiss fills Amore, a heart that multiplies every win.

**The sound:** chic, sunny and flirty, a Riviera beach club. A lounge band plays a bossa groove at noon and a soft house groove at night: nylon-string guitar, vibraphone, an electric piano, warm upright bass and light Latin percussion. The effects are juicy fruit splashes, glass clinks with ice, a cocktail shaker, a woman's playful kiss and soft fireworks over the sea.

**It must not sound like Sugar Orchard:** no glockenspiel, no pizzicato strings, no candy crunch or sugar crackle, no bees, no storybook feel.

**Reject a take if:**
- the kiss sounds explicit, breathy or moaning (it is playful and flirty, a "mwah");
- it sounds like a mechanical slot machine;
- it has a cartoon feel or a steel-drum calypso feel;
- the music has vocals.

## How Tutti Frutti differs from the other slots

It is a lines game, so it swaps a few of the shared slot sounds:

| File | When it plays |
|---|---|
| `land` (keep 3) | a reel stops; the game raises the pitch reel by reel |
| `tease` | two cocktails are down and the last reels spin on longer; the game fades it out when the reel stops |
| `line` | one winning line is shown on its own; the game raises the pitch for each line |
| `pop-1`, `pop-2`, `pop-3` | the fruit on a winning line bursts with juice |
| `scatter` | a cocktail lands; higher for each one |
| `kiss` (keep 3) | a hostess blows a kiss: a line won with a multiplier kiss, a girl picked, the farewell after free spins. At most once every 8 s, except the farewell |
| `amore` | not played: the game plays `line`, rising, when a kiss lands or joins Amore (see the status above) |
| `firework` (keep 2) | a heart firework over the bay at night |

It has no `build`, `buzz`, `flame`, `star` or `stars`.

## Effects

### spin.wav · 0.5 s · keep 3

```text
An airy, soft swish and one muted, round marimba note. Smooth, chic and gentle, a short game sound.
```

### land.wav · 0.5 s · keep 3

```text
A soft wooden tock, warm and muted, like a reel settling into place. Short and rounded.
```

### tease.wav · 3 s

```text
A cocktail shaker rattling with ice, faster and faster, over a soft swell of rising tension. Exciting anticipation, glamorous.
```

### line.wav · 0.5 s

```text
A single soft vibraphone note with a gentle shimmer. Elegant and short.
```

### win-0.wav · 0.6 s

```text
A single muted nylon guitar pluck. Neutral and understated, a quiet tally sound.
```

### win-1.wav · 0.8 s

```text
Two bright vibraphone notes rising, with a light clink of glasses. A chic small win sound.
```

### win-2.wav · 1 s

```text
A bright rising phrase on marimba and vibraphone with a clink of glasses and a light hand clap. A happy summer win sound.
```

### win-3.wav · 1.5 s

```text
A sunny rising run of nylon-string guitar, vibraphone and marimba, with ice clinking in glasses and a few claps. A joyful Riviera win sound.
```

### win-4.wav · 2 s

```text
A festive burst: a bright vibraphone and marimba run, glasses clinking, claps and a short lounge brass hit, with coins. A glamorous summer win sound.
```

### pop-1.wav · 0.6 s · keep 3

```text
A ripe juicy fruit bursting with a wet splash. Fresh, satisfying and short.
```

### pop-2.wav · 0.8 s

```text
Several ripe fruits bursting with juicy splashes and droplets. Fresh and satisfying.
```

### pop-3.wav · 1.2 s

```text
A big juicy splash like fruit exploding, juice spraying and droplets raining down. Fresh and very satisfying.
```

### scatter.wav · 1 s

```text
A crisp clink of two cocktail glasses with ice, ringing out on one bright note. Glamorous and short.
```

### kiss.wav · 0.6 s · keep 3

```text
A young woman blows a playful kiss, a soft flirty "mwah", close to the microphone, with a tiny sparkle. Charming, light and sweet.
```

### amore.wav · 0.8 s · not used (a kiss on every Amore step was too much)

```text
A soft kiss sound followed by a bright, warm vibraphone note and a little shimmer. Romantic and sweet.
```

### multiply.wav · 1.5 s · plays on every Amore win, so no kiss in it (removed from the prompt after delivery)

```text
A glamorous swell into a bright vibraphone and lounge brass hit, with sparkles. Exciting and romantic.
```

### retrigger.wav · 1.5 s

```text
Glasses clinking and a bright vibraphone call rising. Festive and glamorous.
```

### firework.wav · 1.5 s · keep 2

```text
A soft firework bursting over the sea at night: a muffled thump and a gentle crackle of sparkles, a little distant. Romantic and festive.
```

### fs-start.wav · 4 s

```text
The party starts: a rising run of vibraphone and marimba into a bright lounge chord, glasses clinking, a cocktail shaker and a burst of happy claps. A glamorous summer night begins, festive and exciting.
```

### fs-end.wav · 3 s

```text
A gentle falling cadence on marimba and vibraphone, settling on a warm chord, with soft sea waves. The relaxed end of a summer night.
```

### big-big.wav · 3 s

```text
A celebratory lounge brass fanfare with bright vibraphone, Latin percussion, claps and glasses clinking, and coins pouring. A big win at a glamorous beach club.
```

### big-mega.wav · 4 s

```text
A bigger celebration: a lounge brass section, bright vibraphone and marimba runs, congas and timbales, cheerful claps, glasses clinking, a cocktail shaker and a cascade of coins. A mega win at a glamorous beach club, festive.
```

### big-epic.wav · 5 s

```text
A grand festive celebration: a full lounge brass section and strings, driving Latin percussion, vibraphone runs, claps, fireworks bursting over the sea, glasses clinking and a long shower of coins. An epic win on the Riviera, euphoric.
```

### big-max.wav · 6 s

```text
The biggest win of all: a triumphant lounge big band fanfare with brass, strings and Latin percussion, rising a key higher, fireworks over the sea, glasses clinking, an endless cascade of coins and a playful kiss at the end. Glamorous, maximum celebration.
```

### tick.wav · 0.5 s

```text
A tiny soft glass tink. Light and very short.
```

### big-end.wav · 2.5 s

```text
A warm lounge brass chord with glasses clinking, ending with a playful kiss, "mwah". The glamorous final hit of a big win.
```

### click.wav · 0.5 s · keep 3

```text
A tiny soft wooden tap. Subtle interface sound.
```

### intro.wav · 2.5 s

```text
A fresh summer game intro: at half a second a juicy splash as a logo lands, a bright marimba and vibraphone run up the scale, and a playful kiss, "mwah". Glamorous, sunny and polished.
```

### bed.wav · 20 s · loop

```text
A beach club on the Italian Riviera at noon: gentle sea waves on the rocks below a terrace, a light breeze, distant seagulls and a faint clink of glasses. Sunny and relaxed ambience. Seamless loop.
```

## Music

### music-base.wav · noon

```text
Instrumental chic Riviera lounge music with a bossa nova groove, 120 BPM, A major, 4/4. Nylon-string guitar, vibraphone, warm electric piano, upright bass, soft brushed drums and shaker. Sunny, glamorous and relaxed, a summer afternoon by the sea. Loopable, steady, no intro and no ending.
```

### music-free.wav · the Neon Night

```text
Instrumental glamorous lounge house music, 124 BPM, A major, 4/4. A soft four-on-the-floor kick, a deep round bass, warm electric piano chords, vibraphone and marimba hooks and Latin percussion. Sexy, festive and stylish, a night party on a terrace by the sea. Loopable, steady, no intro and no ending.
```
