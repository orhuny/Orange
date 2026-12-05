# Stones of the Titan: sound prompts

Audience: whoever generates the sound. Read the rules in [README.md](README.md) first, and its slot table for when each sound plays. Every prompt is complete; copy it as is.

Delivery: `storage/app/audio/stones-of-the-titan/`.

**Status (2026-12-05): delivered and in the game.**
- **Delivered:** all 33 sounds, generated with ElevenLabs, in `storage/app/audio/stones-of-the-titan/` with `sources.json` (each file's original name).
- **Built:** `node scripts/audio/build.mjs stones-of-the-titan`. Levels (from the synthesised pack's own) and loop points are in `scripts/audio/stones-of-the-titan.json`.
- **The crush** booms about 0.1 s after the fist flares, as the synth did, and plays louder for a bigger multiplier.
- **The eclipse** is timed so that its peak lands at 1.4 s, as the moon covers the star and the screen shakes.
- **The humming:**
  - The day's track has no sharp beats; its loudness swells every two bars of 79 bpm. It loops 8 bars (24.2 s).
  - The Eclipse's track (97.5 bpm) loops 8 bars (19.8 s).
  - Both seams are a two-beat crossfade.

**The game:** a 6×5 pay-anywhere slot with tumbles, in the Titan's realm in a golden nebula. The Titan is a giant of black obsidian with the cosmos showing through his cracks, a nebula mane and a gold sceptre. The symbols are stones and relics that shatter when they win. Multipliers are meteors, which the Titan crushes in his fist. In free spins the moon slides across the star: the Eclipse, a running multiplier.

**The sound:** vast, dark and epic. Crystal bells and a slow harp-like shimmer over a huge dark pad. Stone cracks and shatters, a deep sub-boom lands when the Titan crushes his meteors, low war drums and a heroic brass call mark the big moments, and a choir rises for the Eclipse. The music is a deep male voice humming with echo.

**Reject a take if:**
- it sounds like a superhero film trailer (no braams, no electric guitars, no dubstep drops);
- it has lasers, sci-fi bleeps or robot sounds (the cosmos here is ancient and mythic, not technological);
- it is so bass-heavy that it distorts on a phone;
- the humming has words.

## Effects

### spin.wav · 0.5 s · keep 3

```text
A low, airy cosmic sweep with two muted crystal blips. Smooth, dark and gentle, a short epic game sound.
```

### land.wav · 0.5 s · keep 3

```text
A soft, heavy stone knock with a faint crystal ring. Rounded and short.
```

### win-0.wav · 0.6 s

```text
A single soft crystal tap. Neutral and understated, a quiet tally sound.
```

### win-1.wav · 0.8 s

```text
Two rising crystal bell notes with a soft cosmic shimmer. A light, epic win sound.
```

### win-2.wav · 1 s

```text
A rising crystal bell arpeggio with a slow harp-like shimmer and a soft low drum. A pleasant epic cosmic win sound.
```

### win-3.wav · 1.5 s

```text
Rising crystal bells into a bright chord, a war drum hit, stone crumbling and glittering stardust. A rewarding epic cosmic win sound.
```

### win-4.wav · 2 s

```text
A deep war drum hit, a short heroic brass call, crystal bells ringing and stardust shimmering. A powerful epic cosmic win sound.
```

### build.wav · 1.5 s

```text
A rising cosmic swell: a deep drone climbing, stone grinding and a crystal shimmer growing, ending abruptly at its peak. Tense, epic anticipation.
```

### pop-1.wav · 0.6 s · keep 3

```text
A stone cracking and shattering into small shards, with a glassy crystal tinkle. Satisfying, crisp and short.
```

### pop-2.wav · 0.8 s

```text
Several stones shattering at once: heavy cracks, shards scattering and crystals ringing. Satisfying and powerful.
```

### pop-3.wav · 1.2 s

```text
A huge rock shattering with a deep sub-bass boom, a massive crack, and shards and crystals raining down. Powerful and very satisfying.
```

### buzz.wav · 0.6 s

```text
A quick airy swish of a small glowing meteor streaking past. Fast and short.
```

### flame.wav · 1.5 s

```text
Starfire igniting: a deep roaring cosmic whoosh with crackling embers and a glowing hum. Powerful and exciting.
```

### scatter.wav · 1 s

```text
A deep bell rings one clear note over a low drone, with a vast cosmic shimmer and a long reverb. Ominous and magical.
```

### star.wav · 0.8 s

```text
A meteor lands: a hot hiss and a glassy chime. Short and bright.
```

### stars.wav · 1.2 s

```text
Glowing meteors lift off: a rush upward with a crystal trill. Quick and cosmic.
```

### crush.wav · 1.5 s · the Titan crushes the meteors in his fist

```text
A giant fist crushing glowing meteors: a grinding crack of stone, a heavy crunch and a deep sub-bass boom. Powerful, epic and satisfying.
```

### multiply.wav · 1.5 s

```text
A blazing star slams onto the win: a war drum hit, a heroic brass blast, crystal bells and a shimmering cosmic flare. Epic and powerful.
```

### eclipse.wav · 3 s · the moon slides across the star (free spins)

```text
A moon slides across a star: a low drone slowly rising into a vast swelling hum, then a bright corona flare shimmering out. Mysterious, epic and cosmic.
```

### retrigger.wav · 1.5 s

```text
A crystal bell call and a deep war drum hit. An epic bonus moment.
```

### fs-start.wav · 4 s

```text
A cosmic shimmer sweeps up as a deep wordless choir rises, into a massive drum strike and a heroic brass chord. Epic, awe-inspiring and cosmic.
```

### fs-end.wav · 3 s

```text
A shimmering crystal cadence settling on an open, resonant chord, with distant stars twinkling. Calm and vast.
```

### big-big.wav · 3 s

```text
A massive war drum strike, a heroic brass call and crystal bells ringing, with stone shattering and stardust raining. A big win, epic and cosmic.
```

### big-mega.wav · 4 s

```text
Massive war drums, a heroic brass fanfare and timpani, a wordless choir swelling, crystal bells ringing and stones shattering, with glittering stardust. A mega win, epic and powerful.
```

### big-epic.wav · 5 s

```text
A huge orchestral fanfare with heroic brass, pounding war drums, timpani, a full wordless choir, crystal bells and a deep sub-bass boom, stardust raining down. An epic win, awe-inspiring and cosmic.
```

### big-max.wav · 6 s

```text
The biggest win of all: a colossal orchestral fanfare with a full wordless choir, heroic brass and thundering war drums, rising a key higher, crystal bells, massive stone shattering and a cosmic flare. Godlike, overwhelming, the greatest triumph.
```

### tick.wav · 0.5 s

```text
A soft crystal plink. Light and very short.
```

### big-end.wav · 2.5 s

```text
A massive drum strike, a heroic brass and wordless choir chord, and a bell ringing out. The epic final hit of a big win.
```

### click.wav · 0.5 s · keep 3

```text
A tiny stone tap. Subtle interface sound.
```

### intro.wav · 2.5 s

```text
An epic cosmic game intro: a whoosh falling, then at half a second a massive strike and stone shattering as a logo lands, a low rising swell as a giant appears, a heroic brass chord and a crystal glint. Dark, powerful and polished.
```

### bed.wav · 20 s · loop

```text
The deep cosmos: a vast low drone, faint shimmering stardust, a slow resonant hum and distant crackles of energy. Dark and majestic ambience. Seamless loop.
```

## Music: a man humming

Both loops are wordless humming. If the tool asks for lyrics, enter `mmm` only.

### music-base.wav · the nebula

```text
Dark, epic ambient music, 79 BPM, D minor, 4/4. A deep male voice hums a slow, solemn melody with his mouth closed, wordless, with a long echo, over a vast dark synth pad, slow crystal bell tones and a distant low war drum. Brooding, powerful and cosmic. Loopable, steady, no intro and no ending.
```

### music-free.wav · free spins in the Eclipse

```text
Dark, epic music, 97 BPM, D minor, 4/4. A deep male voice hums a solemn melody with his mouth closed, wordless, with a long echo, now over pounding low war drums, a wordless choir pad, swelling strings and crystal bells. Intense, rising and awe-inspiring, an eclipse in the cosmos. Loopable, steady, no intro and no ending.
```
