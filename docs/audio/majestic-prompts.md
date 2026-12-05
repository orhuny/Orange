# Majestic Games intro: sound prompt

Audience: whoever generates the sound. Read the rules in [README.md](README.md) first. Every prompt is complete; copy it as is.

**Where it plays:** once, when the lobby opens (`resources/views/play/provider-intro.blade.php`), never inside a game. The crown is drawn in and lands at 0.95 s, the letters of MAJESTIC GAMES rise from 1.2 s, a gleam sweeps across at 2.0 s, and the intro ends at about 3 s. This is the studio's sonic logo, the sound that operators and players will associate with us, so it is worth many takes.

**The sound:** regal and polished. A shimmer rises into a warm, golden impact as the crown lands, then a bright gleam and a long, elegant tail.

**Reject a take if:**
- it reminds you of a TV channel, film studio or console start-up sound you know;
- it is brassy-loud or aggressive;
- the impact comes much before or after the first second;
- it sounds cheap or arcade-like.

Delivery: `storage/app/audio/majestic/`.

**Status (2026-12-05): delivered and playing in the lobby intro.**
- **The takes:** four came from one generation. `intro-sting.mp3` is take (2), the only one that rises for about a second into its impact, as the prompt asks. The other three hit at once; they are kept as `alt-take-0`, `-1` and `-3` but not built. To use one, rename it to `intro-sting.mp3` and rebuild.
- **Built:** `node scripts/audio/build.mjs majestic` (`scripts/audio/majestic.json`), at a little above the old chime's level.
- **Playing:** `resources/views/play/provider-intro.blade.php` fetches it as the intro starts and times it so that its impact lands as the crown does (0.95 s), skipping into the rise if decoding took a moment. If it can't be decoded before the crown lands, the synthesised bells play as before.

### intro-sting.wav · 3.5 s · keep 2

```text
Premium sonic logo for a luxury game studio. A soft glittering shimmer rises for one second into a regal, warm impact: a deep soft boom, a lush orchestral swell and a rolled major chord of bright golden bells. At two seconds a crisp sparkling gleam glides across, followed by a long, elegant hall reverb tail. Confident, polished, cinematic and refined, high-end studio mix.
```
