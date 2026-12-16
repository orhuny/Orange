# Tutti Frutti: the girls in motion, drawn frame by frame (prompts, round 5)

Audience: whoever makes the girls' animation drawings. Each prompt is complete once you paste in the line from the tables.

## The idea

This round replaces the video clips of round 4 ([tutti-frutti-video-prompts.md](tutti-frutti-video-prompts.md)) with drawings, made the way TV cartoons are:
- each pose's picture is the **held drawing**: her body stays exactly that picture in every frame;
- you make a few **drawings** of the parts that move: her eyes in a blink, a smile, an arm in a toast, the sparks of a sparkler;
- I lay each drawing's moving part over the held picture, time them like a cartoon's exposure sheet, and turn them into a clip that starts and ends on her picture.

The game plays these clips exactly like video clips. Its side is already built.

**What to expect:** cartoon-style movement, in small steps (about 12 drawings a second with soft blends), not the fluid motion of video. Blinks, smiles, winks, kisses, toasts and sparkles read well. Whole-body movement (breathing, a hop, the dance's rock from side to side) needs no drawing: I move her whole picture.

**Start small.** Make Bella's and Marina's idle drawings first (`bella-idle-1` to `-4`, `marina-idle-1` to `-4`) and deliver them. I build the combiner on them and show you the result before you make the rest.

**Status (2026-12-16):**
- All 10 girls' idle drawings are in, and every girl's idle clip plays in the game. Each drawing was edited in place: nothing but the named part changed. Bella's and Marina's first smiles were barely visible, so idle-3 and idle-4 ask for a clearer change, and their idle-3 was redone with it.
- **Her gestures** play: now and then, between her idle loops, she does one ([below](#her-gestures--girl-idle-5-to--15)). Every girl has all eight: the breeze, wink, air kiss, giggle, glance, lip bite, sip (Marina: her shaker) and the dance. All 110 drawings idle-5 to idle-15 were edits in place: none had to be lined up, and none drifted.
- **Colour in the hip swings:** idle-13 and -14 are edits of an edit, and there the tool redraws her hips and legs a shade warmer or lighter than her picture: 3 to 9 levels for most girls, which reads as part of the move. Luna's first 13 and 14 were clearly warmer (+14 red on her legs; her legs went orange and her dress pink on every other beat). They were redone with the colour line [below](#her-gestures--girl-idle-5-to--15), and her legs now match drawing 12 within 1 level.
- Next: win and kiss for every girl.

**Order after that:** the idle drawings of the other 8 girls, then win and kiss for every girl (the poses players see most), then dance and party, then tease and waiting. The 18+ reveal stays a still: mainstream tools refuse it.

## Your pictures

Edit the same frames as round 4: `storage/app/art/tutti-frutti/video-in/{girl}-{role}.png`. Each is the pose as the game draws it, 1080 × 1920, on a flat **key colour** that I remove:
- green (`#00FF00`) for most girls;
- magenta (`#FF00FF`) for Jade, Marina and Stella, whose outfits are too close to green.

## Rules (read before drawing)

1. **Use Gemini's image editing** (the Gemini app, free within its daily limit). It changes only what you ask and leaves the rest of the picture alone, which is what this needs. ChatGPT image redraws the whole picture on every edit: her face and outfit shift a little each time.
2. **Turn off the visible watermark** (in the Gemini app: Settings, Media watermark). A logo left in a corner does no harm: I only take the part of her that changed.
3. **Every drawing starts from the pose's own picture, never from another drawing.** Start a new chat for each pose and attach the picture to every request. Edits of edits drift.
4. **One drawing per request:** attach the picture, paste the prompt with its line, download the result.
5. **Only the named part changes.** Redo a drawing in which anything else moved or changed: her face, hair, outfit, size, position or colours, or the background. Redo one in which a hand grew or lost fingers.
6. **Keep it a tall 9:16 picture on the same flat key colour.** The tool may give it back at another size: that's fine.
7. **Delivery:** PNG (JPG only if the tool gives nothing else), named as in the tables (`bella-idle-1.png`), in `C:\Git\Orange\storage\app\art\tutti-frutti\frames\`. Batches are fine.

## The prompt · attach `video-in/{girl}-{role}.png`

```text
Edit this image. Change only this: {CHANGE} Everything else stays exactly as it is: the same woman with the same face, hair, outfit, jewellery and whatever she holds, the same pose, the same size and position in the picture, the same art style, colours and lighting, and the same perfectly flat {KEY} background with no shadow, floor or gradient. Do not move, crop, zoom or redraw anything else, and keep the image the same shape. No text, and no effects beyond what this change asks for.
```

- **{KEY}:** `bright chroma-key green` for most girls; `bright magenta` for Jade, Marina and Stella.
- **{SIDE}** inside a change: `left`, except for Marina: `right` (she faces the other way).

## The drawings (paste over {CHANGE})

Each table lists one pose's drawings for every girl, then how I play them. Where Bella or Marina has her own version of a pose, it follows the main tables.

### Idle · `{girl}-idle`

| Drawing | {CHANGE} |
|---|---|
| `{girl}-idle-1` | `her eyelids are half closed, halfway through a blink.` |
| `{girl}-idle-2` | `her eyes are fully closed in a relaxed blink.` |
| `{girl}-idle-3` | `her smile is clearly wider and warmer, her lips parted a little to show a hint of her teeth, her eyes still on the viewer.` |
| `{girl}-idle-4` | `a sea breeze clearly lifts the loose strands of her hair and the hem of her dress, so they flutter out to one side.` |

She breathes, blinks every few seconds, her smile warms and fades, and the breeze comes and goes.

### Win · `{girl}-win` (glass up, fist pumped, laughing with a wink)

| Drawing | {CHANGE} |
|---|---|
| `{girl}-win-1` | `both her eyes are open, laughing with delight.` |
| `{girl}-win-2` | `her pumping fist is pulled down to her waist with the elbow bent, as in a "yes!".` |
| `{girl}-win-3` | `her raised glass is lifted a little higher in a toast; nothing spills.` |

She laughs and winks, pumps her fist twice with a little hop, then raises her toast.

### Kiss · `{girl}-kiss` (her hand in front of her lips, blowing a kiss)

| Drawing | {CHANGE} |
|---|---|
| `{girl}-kiss-1` | `her fingertips touch her puckered lips and her eyes are closed, as she kisses her fingers.` |
| `{girl}-kiss-2` | `her hand has swept further out toward the {SIDE} of the picture, her arm almost straight, her palm open and facing up, her lips still puckered.` |
| `{girl}-kiss-3` | `her lips relax into a warm smile and her eyes are open, looking at the viewer.` |

She kisses her fingers and blows. Her arm sweeps out and she smiles while the game's hearts fly, then her hand comes back.

### Tease · `{girl}-tease` (fingers crossed by her chin, biting her lip)

| Drawing | {CHANGE} |
|---|---|
| `{girl}-tease-1` | `her eyes look straight at the viewer.` |
| `{girl}-tease-2` | `she has let go of her lip: an excited, hopeful smile with her lips parted.` |
| `{girl}-tease-3` | `her crossed fingers are squeezed tighter and lifted a little closer to her chin.` |

She squeezes her crossed fingers and bounces on her toes. She glances at the player, smiles in hope, then bites her lip again.

### Dance · `{girl}-dance` (arm raised high with her drink, laughing)

| Drawing | {CHANGE} |
|---|---|
| `{girl}-dance-1` | `her raised arm, and what it holds, sways a little toward the other side above her head; nothing spills.` |
| `{girl}-dance-2` | `her hair and the hem of her dress swing out the other way, as if she has just swayed back.` |
| `{girl}-dance-3` | `her eyes are open and sparkling, laughing straight at the viewer.` |

She rocks from side to side on the beat. Her arm, hair and dress swing with each beat, and she laughs at the player.

### Party · `{girl}-party` (her glass raised with a lit sparkler, her other arm open wide)

| Drawing | {CHANGE} |
|---|---|
| `{girl}-party-1` | `the sparkler's sparks are a fresh burst in a new pattern, different from this picture's.` |
| `{girl}-party-2` | `the sparkler's sparks are another fresh, wider burst, in a pattern different from this picture's.` |
| `{girl}-party-3` | `her open hand is curled in, beckoning the viewer closer.` |
| `{girl}-party-4` | `her mouth is open wider, calling out with joy, her eyes bright.` |

The sparks crackle all the time. She beckons twice and calls out.

### Waiting · `{girl}-waiting` (her fruit at her lips, one eyebrow raised)

| Drawing | {CHANGE} |
|---|---|
| `{girl}-waiting-1` | `the fruit is lowered a little from her lips, and she gives a slow, teasing closed-lip smile.` |
| `{girl}-waiting-2` | `her eyelids are half closed in a slow, teasing blink.` |
| `{girl}-waiting-3` | `her lips are parted a little more and the fruit just touches her lower lip; she does not bite it.` |

She lowers the fruit with a smile and blinks slowly. She brings the fruit back until it touches her lip, and never bites.

### Bella's and Marina's own poses

These come from round 1, so some differ from the main tables. Use these lines in place of the main ones. Their other poses use the main tables.

| Drawing | {CHANGE} |
|---|---|
| `bella-win-1` | `both her eyes are open, laughing with delight.` |
| `bella-win-2` | `her pointing arm is a little straighter and her fingertip a little further out to the left, a playful jab.` |
| `bella-win-3` | `her cocktail is tipped a little toward the viewer, as in a toast; nothing spills.` |
| `marina-win-1` | `her gold shaker is tilted to the left, mid-shake.` |
| `marina-win-2` | `her gold shaker is tilted to the right, mid-shake.` |
| `marina-win-3` | `she winks at the viewer with one eye closed, laughing.` |
| `marina-tease-1` | `the gold shaker in her hands is tilted up, mid-shake.` |
| `marina-tease-2` | `the gold shaker in her hands is tilted down, mid-shake.` |
| `marina-tease-3` | `she bites her lower lip in excitement.` |
| `marina-party-1` | `the pink petals and gold confetti in the air have drifted a little lower and spread wider, falling.` |
| `marina-party-2` | `the petals and confetti have drifted lower still and further from her hand.` |
| `marina-party-3` | `her open hand is drawn back near her shoulder, ready to throw, and there are no petals or confetti in the air.` |
| `marina-party-4` | `she laughs with her mouth open, her eyes on the viewer.` |
| `marina-waiting-1` | `the copper strand is wound one more turn around her finger, her hand a little higher.` |
| `marina-waiting-2` | `the gold shaker is lifted a little off her shoulder, as if tapping it.` |
| `marina-waiting-3` | `one eyebrow is raised, with a teasing smile straight at the viewer.` |

- **Bella's win** is her wink pose: pointing at the player, her cocktail up.
- **Marina's win** is her cheer: shaker high, her other hand on her chest. Her shaker drawings alternate quickly, so she shakes it.
- **Marina's tease** is her shake: the shaker in both hands. She shakes faster and faster and bites her lip.
- **Marina's party:** the petals fall (drawings 1, 2), she winds up (drawing 3) and throws them again (her picture), and she laughs.
- **Marina's waiting:** she twirls her hair and taps the shaker on her shoulder, with a raised eyebrow.

That is 23 drawings a girl, 230 in all. Idle is 4 a girl, 40 in all.

### Her gestures · `{girl}-idle-5` to `-15`

More drawings of her **idle** picture (`video-in/{girl}-idle.png`, the same picture as idle-1 to -4), for her gestures. Now and then, between her idle loops, she does one of them, each a short clip of its own: she winks, blows an air kiss, giggles, glances at the reels, bites her lip, sips her drink, or dances a little on the spot. A gesture appears in the game for a girl once all of its drawings are in.

Drawings 5 to 11 use the usual prompt and rules:

| Drawing | {CHANGE} | Gesture |
|---|---|---|
| `{girl}-idle-5` | `she winks at the viewer: one eye closed, the other open, with a playful smile.` | wink (also ends the glance) |
| `{girl}-idle-6` | `her lips are puckered in a small air kiss toward the viewer, her eyes still on the viewer.` | air kiss |
| `{girl}-idle-7` | `she laughs with delight: her mouth open in a bright laugh showing her teeth, her eyes crinkled with joy.` | giggle |
| `{girl}-idle-8` | `her eyes glance toward the {SIDE} edge of the picture, as if something there caught her attention; her head stays exactly where it is.` | glance |
| `{girl}-idle-9` | `she bites her lower lip playfully and raises one eyebrow, her eyes on the viewer.` | lip bite |
| `{girl}-idle-10` | `the hand holding her drink is raised halfway toward her lips, the glass upright; nothing spills.` | sip |
| `{girl}-idle-11` | `she takes a small sip: the rim of her glass is at her lips and her eyes are half closed with pleasure; nothing spills.` | sip |

Marina holds no drink: her 10 and 11 shake the shaker on her shoulder instead.

| Drawing | {CHANGE} |
|---|---|
| `marina-idle-10` | `the gold shaker on her shoulder is lifted off it and tilted up, mid-shake.` |
| `marina-idle-11` | `the gold shaker on her shoulder is lifted off it and tilted down, mid-shake.` |

**The dance (drawings 12 to 15)** moves her arms and hips, so it has its own prompt. It keeps her feet where they are instead of keeping her pose:

```text
Edit this image. Change only this: {CHANGE} Everything else stays exactly as it is: the same woman with the same face, hair, outfit, jewellery and whatever she holds, her feet in exactly the same place, the same size and position in the picture, the same art style, colours and lighting, and the same perfectly flat {KEY} background with no shadow, floor or gradient. Do not crop or zoom, keep all of her inside the picture, and keep the image the same shape. No text, and no effects beyond what this change asks for.
```

| Drawing | Attach | {CHANGE} |
|---|---|---|
| `{girl}-idle-15` | her idle picture | `she starts to dance: both her arms are lifted to shoulder height with the elbows bent, whatever she holds still in her hand and upright (nothing spills), and a happy smile.` |
| `{girl}-idle-12` | her idle picture | `she dances: both her arms are raised above her head, whatever she holds still in her hand and upright (nothing spills), and a big happy smile.` |
| `{girl}-idle-13` | **your drawing 12** | `her hips swing out toward the left edge of the picture and her upper body leans a little the other way, as in a dance; her raised arms stay exactly as they are. Her skin and her outfit keep exactly the colours, brightness and saturation they have in this image: nothing warmer, lighter or pinker.` |
| `{girl}-idle-14` | **your drawing 12** | `her hips swing out toward the right edge of the picture and her upper body leans a little the other way, as in a dance; her raised arms stay exactly as they are. Her skin and her outfit keep exactly the colours, brightness and saturation they have in this image: nothing warmer, lighter or pinker.` |

- **13 and 14 are edits of drawing 12, not of the picture** (the one exception to rule 3): her raised arms must be the same in all three, or they would jump between them. Make 12 first, then attach it for 13 and 14.
- **Their last sentence is the colour line.** It was added after the first round: an edit of an edit drew her hips and legs a shade warmer, and Luna's clearly so. The game shows 13 and 14 in turn with 12, so a change of colour flickers.
- Redo a dance drawing in which her feet moved, she got bigger or smaller, a hand or arm went out of the picture, or her skin or outfit changed colour against drawing 12.

**Bella's and Marina's dance came first**, as a pilot: their feet stayed put, their size held, and the drink and the shaker stayed in hand, so the dance is made the same way for the other girls. For Jade and Stella, use the magenta background as everywhere.

That is 11 more drawings a girl, 110 in all.

**The gestures, as I play them** (each 3 seconds, the dance 4.5):
- **Breeze** (drawings 1 to 4, already in): she smiles, her eyes close slowly, the breeze plays in her hair and hem, and she opens her eyes.
- **Wink** (3, 5): she smiles and winks.
- **Air kiss** (6, 3): she purses her lips for a second, then smiles.
- **Giggle** (7, 3): she smiles and giggles in bursts, her shoulders bouncing.
- **Glance** (8, 3, blink): she looks over at the reels for a second, then back at the player with a smile and a blink.
- **Lip bite** (9, blink): she bites her lip with an eyebrow raised.
- **Sip** (10, 11, 3): she raises her glass, sips, lowers it and smiles. Marina shakes her shaker instead.
- **Dance** (15, 12, 13, 14): her arms come up and her hips swing left and right to the beat, four times a second, dipping on each beat. Then her arms come down.

---

## What I do with the drawings

`python -I scripts/art/tutti-frutti-drawn.py [name ...]` (ffmpeg on the PATH, or `FFMPEG=`). A name is a clip (`bella-idle-wink`) or a pose (`bella-idle`: its own clip and its gestures). With no names it does every clip whose drawings are in `frames/` and that is missing or older than its picture or drawings. Per pose:
- **Line up:** a drawing that comes back at another size is resized to her picture, then shifted and scaled to fit it best.
  - A drawing edited in place needs neither, and is told by its pixels: it keeps the rest of her exactly. Even a dance drawing keeps 10% or more of her to the pixel, while a drawing moved or scaled at all keeps under 1%.
  - Left to the search, Luna's hip swing came out 3.5% smaller and 22 px higher: with most of her redrawn, a wrong fit can look better on average.
- **Take only what changed:** where the drawing differs from her picture by more than 10 levels, and on through every touching pixel that differs by more than 2, to where the tool's edit fades back into her picture. That is then grown by 4 px and feathered, so the cut's edge lies where the two agree. The rest of her is always the picture itself, so her body never flickers between drawings.
  - The second step is for big edits. A dance drawing redraws her legs a shade lighter and blends them back into the picture at her ankle strap. Cut at 10 levels alone, the lighter leg stopped in a visible line above her ankles, and a patch that happened to lie close to the picture (behind her knee) showed the picture through.
- **Check for redraws:** a drawing whose unchanged part still differs from her picture is reported: the tool redrew all of her, so it needs redoing as an edit.
- **Key each drawing on its own:** the key colour comes out of every drawing while its edges are crisp, and the drawings are blended with real transparency. A fabric half faded in over the key colour would mix with it into an olive no keyer can take back out.
- **Time:** the pose's timing sheet (`SHEETS` in the script) lays the drawings over her picture at 24 frames a second. Several drawings can show at once where they don't overlap, so she can blink while she smiles.
  - A blink snaps in: half closed for a frame, shut for three, half for two.
  - A smile or a gust fades in and out.
  - The clip starts and ends on her picture, so it loops and swaps with the still without a jump.
- **Move her whole:** she breathes and sways.
  - **Breathing:** her head and shoulders rise by 1% of her height and settle, once every 3 seconds. Her legs stay planted, and her waist and chest stretch between.
  - A clip whose highest drawing comes near the top of the picture breathes less deep, so a glass held high stays inside the picture. Stella's and Jade's dance glasses come within 13 to 17 px of the top.
  - **Sway:** she leans 0.4° from her soles to one side and then the other, over the 6 seconds.
  - **Bounces:** the giggle's shoulders and the dance's dips on the beat work the same way. Hops and the dance pose's rock will too.
  - **Any length:** a clip breathes as many times as fit, and each breath ends still. It sways once, through the middle at the same speed as the 6-second sway, so a 3-second gesture sways half as far. Every idle clip therefore starts as the one before it ends, still or moving, and the game can follow her idle with a gesture and the gesture with her idle without a jolt.
- **Encode:**
  - The clip passes through a lossless intermediate (`drawn/{girl}-{role}.mkv`, deleted afterwards unless `--keep`) to `tutti-frutti-video.py`.
  - That makes the transparent WebM in `public/images/tutti-frutti/clips/`, listed in `clips.json`. Its quality is CRF 35 (`--crf`): a third smaller than the converter's 30 and the same to the eye.
  - It writes two check sheets in `video-out/`: `{girl}-{role}-check.png` (frames of the clip) and `{girl}-{role}-cels.png` (each drawing's cut).
  - The game plays the clip as it is (`slot-kit-riviera.js`, "Her clips").

**Idle** has a timing sheet: 6 s, with a blink at 0.9 s and another while she smiles at 4.1 s, her smile warming from 1.9 to 5.3 s, and a gust from 2.9 to 4.0 s. Each gesture has its own (`idle-wink` and so on, [Her gestures](#her-gestures--girl-idle-5-to--15)). The other poses get theirs when their first drawings arrive; until then the script lists those drawings and leaves the pose a still.

**Her gestures in the game** (`slot-kit-riviera.js`, "Her clips"):
- Her idle clip then plays without looping on its own. Each time it ends, the game plays it again or, 4 times in 10, a gesture: every one once, in a new order, before any comes again.
- A gesture loads while the loop before it plays (1.0–1.3 MB, the dance 2.0–2.3 MB), so a player downloads only the gestures they see. One that hasn't arrived waits for a later loop.
- After the gesture she is back in her idle loop.
- **Measured with Bella's breeze:**
  - The switches show nothing. Her idle clip's last frame and the gesture's first differ by 2.1 levels on average, against 1.6 where her idle loop wraps round. The gesture's last frame and her idle clip's first also differ by 2.1. The difference is resampling noise along her outline, with no shift.
  - Exactly one clip is ever on show.
  - 1 or 2 frames dropped in 800.
- **Measured with all of Bella's and Marina's gestures** (a gesture after every loop, for a minute):
  - Each did six different gestures, none twice, with exactly one clip on show. Bella's dance played its whole 4.5 s.
  - The switches into and out of the dance, the sip and the shake differ by 1.3–4.0 levels, against 1.7 where her idle loop wraps round. Again it is noise along her outline, with no shift or change of size: the dance's clip is bigger (her arms go up), so it is scaled a little differently.
  - After a minute without a spin both went to their waiting pose, as before; their gestures pick up again when they return to idle.

**Her shadow under a playing clip** is not a filter on the video: a filter is redrawn with every frame of the video. On this PC's GeForce GT 710 that dropped 15–60% of the frames, so the game fell back to the stills. Two static layers cut to the still's silhouette draw the shadow and the free-spins and hover glow instead (`style.blade.php`). Frames dropped after start-up went to about 1 in 12 s.

**Measured on Bella's and Marina's idle clips:**
- **Swap:** the first frame on screen differs from the still by under a pixel along her outline, plus a faint halo. Mean 2–5 levels, with or without free spins.
- **Movement:** her head rises about 7 px and sways about ±4 px on a 1080p screen.
- **Size:** 2.3 MB and 1.9 MB.
- **Decoding:** about 5–7% of one CPU core.
- **In the game:** they play at the landscape and phone layouts and with free spins on, stop for the other poses and start again in idle, with no errors.
