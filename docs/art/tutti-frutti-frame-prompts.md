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
| `{girl}-idle-3` | `her smile is a little wider and warmer, her eyes still on the viewer.` |
| `{girl}-idle-4` | `a light sea breeze lifts the loose strands of her hair and the hem of her dress a little.` |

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

---

## What I do with the drawings

Not built yet: I build it on Bella's and Marina's idle drawings, since the tool's real output decides the details. The plan:
- **Line up:** key out the background and line each drawing up with her picture, because a tool often shifts or resizes it by a few pixels.
- **Take only what changed:** I cut the moving part out with a soft edge and lay it over her picture, so her body never flickers between drawings. Two changes in different places stack, so she can blink while she smiles.
- **Time:** a timing sheet per pose, written in the script:
  - about 12 drawings a second, with a soft blend of one or two frames between drawings;
  - the clip starts and ends on her picture, so it loops and swaps with the still without a jump.
- **Move her whole:** breathing, hops, bounces and the dance's rock move her whole picture, with no drawing needed.
- **Encode:** the same transparent WebM as the video clips, listed in `public/images/tutti-frutti/clips/clips.json`, with a check sheet per clip in `video-out/`. The game plays it as it is (`slot-kit-riviera.js`, "Her clips").
- **Redo:** I name any drawing whose moving part shows a seam on her picture (a colour or lighting shift, a hand that doesn't meet its arm) for you to make again.
