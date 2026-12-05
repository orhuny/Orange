# Lucky Duck: sound prompts

Audience: whoever generates the sound. Read the rules in [README.md](README.md) first. Every prompt is complete; copy it as is.

Delivery: `storage/app/audio/lucky-duck/`.

**The game:** a crash game. A cocky mallard in a red bandana flies ever higher over a reedy marsh, and the multiplier climbs with him. A scheming red fox in a tweed jacket tries to bring him down with an old blunderbuss. Players cash out before the fox hits.

**The sound:** a countryside slapstick comedy. A cheerful bluegrass band plays (banjo rolls, slap bass, washboard, acoustic guitar, then fiddle and a whistled tune as he flies high) over the marsh air. The effects are quacks, wing flaps, a splash, coins, a deflating kazoo and the fox's blunderbuss. It is a cartoon: nothing is ever violent or realistic.

**Reject a take if:**
- a gunshot sounds like a real modern firearm or is frightening (it is an old cartoon blunderbuss: a hollow "boom");
- a dog barks (no hunting dog, ever);
- a duck sounds hurt or distressed;
- the music has vocals.

| File | When it plays |
|---|---|
| `tick` | betting opens for the next flight |
| `bet` | the player places a bet |
| `start` | the duck takes off |
| `win` | the player cashes out |
| `loss` | the player's bet is lost |
| `shot` | the fox fires and misses, while the duck flies on |
| `crash` | the fox hits: the round ends (everyone hears it) |
| `bed` | the marsh ambience under the music, always |

**Status (2026-12-05): delivered and in the game, with all four music loops.**
- **Delivered:** generated with ElevenLabs, in `storage/app/audio/lucky-duck/` with `sources.json` (each file's original name). `bet` has three takes and `shot` two; the game rotates them.
- **Built:** `node scripts/audio/build.mjs lucky-duck`. Levels and loop points are in `scripts/audio/lucky-duck.json`. `resources/views/crash/scenes/marsh/scene.php` maps the skin to its folder.
- **The crash:** the blunderbuss's boom is timed to land when the shot hits him, the page's `--boom-at` (0.18 s).
- **Music:** a loop per height, crossfading as he climbs, each a little louder.
  - `music-0`, betting: 160 bpm, 16 bars (24 s).
  - `music-1`, flying: 172 bpm, 16 bars (22.3 s).
  - `music-2`, golden: 186 bpm, 20 bars (25.8 s).
  - `music-3`, sunset and dusk: 200 bpm, 16 bars (19.2 s).
  - The higher three came as two takes each; the one that loops best is used. The others are kept in storage as `alt-music-1` to `-3` (not built).

### tick.wav · 1 s

```text
A banjo plays three quick rising notes, ding-ding-ding, followed by a single cheeky duck quack. Cheerful countryside comedy, polished casino game sound.
```

### bet.wav · 0.6 s · keep 3

```text
A coin drops into a glass jar with a bright clink, then a single banjo pluck. Cheerful, crisp and short, polished casino game sound.
```

### start.wav · 2 s

```text
A mallard duck quacks confidently and takes off from the water: quick powerful wing flaps, a splash, and a fast banjo run up the scale. Cheerful cartoon countryside comedy.
```

### win.wav · 2.5 s

```text
A cash register bell ka-ching, a handful of coins jingling, a happy duck quack and a quick, bright bluegrass banjo lick ending on a high note. Joyful countryside casino win sound.
```

### loss.wav · 1.5 s

```text
A kazoo deflating: a comical, wobbly descending note that sputters out. Light-hearted cartoon fail sound, soft and friendly.
```

### shot.wav · 1.5 s · keep 2

```text
An old-fashioned blunderbuss fires with a hollow cartoon boom, buckshot whizzes past, and a duck gives a cheeky, smug quack. Comic countryside slapstick.
```

### crash.wav · 3 s

```text
An old blunderbuss fires with a hollow cartoon boom, then a soft cartoon poof as it hits a duck, a deflated quack, a flurry of feathers fluttering down and a descending slide whistle. Silly, soft countryside slapstick comedy.
```

### bed.wav · 20 s · loop

```text
A peaceful marsh on a sunny afternoon: wind rustling through tall reeds, water gently lapping, distant ducks, frogs and songbirds, and a dragonfly passing. Calm countryside ambience. Seamless loop.
```

## Music: four loops, one per height

The game crossfades from one to the next as the duck climbs: betting, flying, golden (high up) and sunset and dusk (higher still). All four use the same band and key, and speed up.

### music-0.wav · betting, between flights

```text
Instrumental cheerful bluegrass, 160 BPM, G major, cut time. Banjo rolls, upright slap bass, washboard and strummed acoustic guitar. Relaxed and sunny, a lazy afternoon on the marsh. Loopable, steady, no intro and no ending.
```

### music-1.wav · flying

```text
Instrumental cheerful bluegrass, 172 BPM, G major, cut time. Driving banjo rolls, upright slap bass, washboard, strummed acoustic guitar and a fiddle joining with a bright melody. Upbeat and carefree, flying over the reeds. Loopable, steady, no intro and no ending.
```

### music-2.wav · golden

```text
Instrumental cheerful bluegrass, 186 BPM, G major, cut time. Fast banjo rolls, slap bass, washboard and fiddle, with a jaunty whistled melody on top. Cocky, playful and sunny, flying high in golden light. Loopable, steady, no intro and no ending.
```

### music-3.wav · sunset and dusk

```text
Instrumental fast bluegrass hoedown, 200 BPM, G major, cut time. Banjo and fiddle trading fast licks, a whistled melody, slap bass, washboard and foot stomps. Thrilling and a little tense as the sun sets, the highest flight. Loopable, steady, no intro and no ending.
```
