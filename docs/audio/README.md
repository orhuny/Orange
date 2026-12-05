# Game sound

Audience: whoever generates the sound for our games, and the developer who builds it in. Every prompt in the docs below is complete; copy it as is.

**Status (2026-12-05): not generated yet.** Today every sound is synthesised in code (`public/js/orange/sound-*.js`), with no audio files. These prompts produce studio-quality recordings to replace it. Once the files are wired in, the game plays a delivered file where one exists and falls back to the synth for anything missing, so a game can be delivered a few sounds at a time. The wiring is a code change still to do.

## The prompts, per game

| Game | Prompts | Raw delivery folder | Effects | Music loops |
|---|---|---|---|---|
| Majestic Games intro (opens the lobby) | [majestic-prompts.md](majestic-prompts.md) | `storage/app/audio/majestic/` | 1 | none |
| Deep Dive, Jackpot Reef skin (crash) | [deep-dive-prompts.md](deep-dive-prompts.md) | `storage/app/audio/deep-dive/jackpot-reef/` | 6 + ambience | 4 |
| Deep Dive, Gothic Nightmare skin (crash) | [deep-dive-prompts.md](deep-dive-prompts.md) | `storage/app/audio/deep-dive/gothic-nightmare/` | 6 + ambience | 1 |
| Lucky Duck (crash) | [lucky-duck-prompts.md](lucky-duck-prompts.md) | `storage/app/audio/lucky-duck/` | 7 + ambience | 4 |
| Dice | [dice-prompts.md](dice-prompts.md) | `storage/app/audio/dice/` | 4 | none |
| Sugar Orchard (slot) | [sugar-orchard-prompts.md](sugar-orchard-prompts.md) | `storage/app/audio/sugar-orchard/` | 28 + ambience | 2 |
| Trident of Poseidon (slot) | [trident-of-poseidon-prompts.md](trident-of-poseidon-prompts.md) | `storage/app/audio/trident-of-poseidon/` | 28 + ambience | 2 |
| Stones of the Titan (slot) | [stones-of-the-titan-prompts.md](stones-of-the-titan-prompts.md) | `storage/app/audio/stones-of-the-titan/` | 30 + ambience | 2 |
| Tutti Frutti (slot, lines) | [tutti-frutti-prompts.md](tutti-frutti-prompts.md) | `storage/app/audio/tutti-frutti/` | 28 + ambience | 2 |

Suggested order: one slot end to end first (Tutti Frutti or Stones of the Titan: both already play music), so the pipeline is proven on one game before the rest.

## Tools

- **Sound effects:** a text-to-sound-effects generator, for example ElevenLabs Sound Effects. Set the length each prompt gives. Most tools' shortest length is 0.5 s: for a shorter sound, generate 0.5 s and the developer trims it. For the ambience loops (`bed`), turn the tool's loop switch on if it has one.
- **Music:** a text-to-music generator with an instrumental setting, for example ElevenLabs Music or Suno. Turn instrumental on for every loop except Stones of the Titan's, which is a man humming. If that tool asks for lyrics there, enter `mmm` only.
- **Licence:** generate on a paid plan whose terms grant commercial use, and check them first. These games are sold to casino operators, so we must be able to show where every sound came from. Keep the account, the plan and the date of each delivery (the tool's history is enough).

## Rules (read before generating)

1. **One sound per request.** Where a prompt describes a short sequence (a strike, then a chord), that sequence is the one sound.
2. **Generate 4 takes and keep the best.** Where a heading says **keep 3**, keep three good takes. The game rotates them, so a sound heard on every spin never repeats exactly. Name them `land.wav`, `land-2.wav`, `land-3.wav`.
3. **Copy the prompt exactly.** Never add the name of a game, film, composer, band, song, brand or character, in the prompt or in the tool's settings. They are someone else's IP, and the tools refuse them anyway. The prompts only say what to hear, never what to leave out, because generators tend to add whatever a prompt names. Each game's **Reject a take if** list covers what to avoid.
4. **What plays on every spin must be soft.** `spin`, `land`, `click` and `tick` play thousands of times a session. Pick the gentlest, roundest take. Reject anything sharp, shrill, metallic or mechanical, and anything louder than its neighbours. This is the user's standing feedback on the spin sound.
5. **No words.** Not even "big win". The only voices are the ones a prompt asks for: a quack, a kiss, a hum, a choir's wordless "aah".
6. **A win no bigger than the stake is not celebrated.** Great Britain's rules for online slots ban celebrating a return equal to or below the stake. `win-0` plays for exactly those returns: a neutral tally, never a fanfare. Reject any take that sounds like a win.
7. **It starts at once and ends clean.** The sound starts on its first moment. The developer trims silence, but a slow fade-in can't be fixed. It ends on its natural tail, with nothing after it.
8. **Music loops:**
   - steady tempo, in the key and tempo the prompt gives;
   - no intro, no ending and no fade: it should sound like the middle of a track;
   - generate 60 to 90 seconds; the developer cuts a seamless loop from it on a bar line;
   - a game's loops share their instruments and key, so the game can crossfade between them.
9. **Delivery:** WAV (44.1 or 48 kHz) if the tool offers it, otherwise its best MP3. Name every file exactly as its heading, for example `win-3.wav`. Put it in the game's folder in the table above. That folder is not in git, so keep a backup, as with the art.

## The slot sounds

All four slots play the same set of moments, so their prompt docs list the same files. Tutti Frutti, the lines game, swaps a few: its doc says which.

| File | Length | When it plays |
|---|---|---|
| `spin` (keep 3) | 0.5 s | every spin starts |
| `land` (keep 3) | 0.5 s, trimmed to about 0.25 s | a column lands; the game raises the pitch column by column |
| `win-0` | 0.6 s | a win that returns the stake or less: neutral, see rule 6 |
| `win-1` | 0.8 s | a win of up to 2× the bet |
| `win-2` | 1 s | 2× to 5× |
| `win-3` | 1.5 s | 5× to 10× |
| `win-4` | 2 s | 10× and more, below a big win |
| `build` | 1.5 s | the build-up before a 5×+ win bursts; the game starts it so that its end meets `pop` |
| `pop-1` (keep 3), `pop-2`, `pop-3` | 0.6, 0.8, 1.2 s | the winning symbols burst: a small, a medium and a large win |
| `buzz` | 0.6 s | the host's helpers dart out to the winners |
| `flame` | 1.5 s | a good win (2× and more) catches fire around the winners |
| `scatter` | 1 s | a scatter lands; the game raises the pitch for each one on screen |
| `star` | 0.8 s | a multiplier lands |
| `stars` | 1.2 s | the multipliers fly off to the win |
| `multiply` | 1.5 s | the multipliers' total lands on the win |
| `retrigger` | 1.5 s | free spins are added during free spins |
| `fs-start` | 4 s | free spins begin |
| `fs-end` | 3 s | free spins end, before the total |
| `big-big`, `big-mega`, `big-epic`, `big-max` | 3, 4, 5, 6 s | the big-win banner at each tier, each grander than the last |
| `tick` | 0.5 s, trimmed to about 0.15 s | the win counting up; the game raises the pitch as it climbs |
| `big-end` | 2.5 s | the count lands on the total |
| `click` (keep 3) | 0.5 s, trimmed | a button |
| `intro` | 2.5 s | the game's opening: the logo falls and lands at 0.5 s, the host appears at about 1 s |
| `bed` | 20 s, loop | the ambience under everything |
| `music-base`, `music-free` | 60 to 90 s | the music in the base game and in free spins |

Sugar Orchard and Trident of Poseidon play effects only today: their themes have music off. Their loops are written so that music can be turned on later; generate them last.

## For the developer: building them in

- Trim the silence at the start of each file. Set the loudness per kind of sound (UI, effects, celebrations, ambience, music), and keep the soft spin-and-land level the synth has today (Sugar Orchard's spin: about −34 dB RMS). Then encode for the web into `public/audio/{game}/`.
- Tonal one-shots (`land`, `scatter`, `tick`, `line`, `amore`) are generated once. Tune each to its music's key, and let the game shift its pitch per column, per scatter, or as the count climbs.
- A tumble later in a chain plays its sounds a little higher, as the synth does now. There is no file per chain step.
- Each pack keeps its `sfx(name, arg)` and `ambience()` shape: a file where one is delivered, otherwise the synth.
- Crossfade between a game's music loops over about one bar when the intensity changes.
