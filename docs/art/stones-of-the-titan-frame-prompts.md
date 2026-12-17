# Stones of the Titan: the Titan in motion (frame prompts, round 2)

Audience: whoever makes the Titan's animation drawings. Each prompt is complete once you paste in the line from the tables.

## The idea

The Titan comes alive the way the Tutti Frutti girls did ([tutti-frutti-frame-prompts.md](tutti-frutti-frame-prompts.md)): each pose's picture is held, you make drawings that change one part of it, and I lay them over the picture by time and turn them into a clip. Every clip starts and ends on its picture, so the game can swap between the still and the clip without a jump.

The Titan should move **like a video**, so he does more than the girls:
- **Light and smoke move at full speed.** His cracks, eyes and the sceptre's star change brightness through drawings that dissolve into each other frame by frame. A dissolve between two states of light or smoke looks real.
- **What floats moves at full speed.** Two drawings take an object off his picture: the stones above his palm and the halo's shards. With them gone, I can lift those objects out and move them myself at 24 frames a second, smoothly, like video: the stones circle his hand and the shards float on their ring.
- **Smoke and cloth move at full speed.** Two drawings paint his mane and his cloak flat red, which shows me exactly where they are. I then make the mane drift like smoke and the cloak billow, frame by frame, and the stars in them twinkle.
- **His breathing** needs no drawing: I move his whole picture, his chest and shoulders rising while his legs stay planted.
- **His face and limbs** move through drawings in small steps with soft blends, as the girls' did. His gestures get in-between drawings so they move more like video.

**His looks stay as they are.** Every drawing is an edit of the picture already in the game, so a clip can follow its still. A more realistic look would mean new stills for all six poses first, then the drawings on those.

**Start small.** Make the idle drawings first (`titan-idle-1` to `-11`) and deliver them. I build his combiner and his clips in the game on them and show you the result before you make the rest. His smoke, cloth and moving stones are new: the pilot shows which parts need drawings and which I can move myself.

**Status (2026-12-16): the pilot works.** All 11 idle drawings came out as edits (nothing else moved; none needed redoing). His idle clip is built and plays in the game (`scripts/art/stones-of-the-titan-drawn.py`, `public/images/stones-of-the-titan/clips/`), 6 seconds, 1.3 MB. What the pilot showed:
- **No extra drawings are needed for what floats.** The stones circle his palm on their ring of light. Where a stone hid the ring, I fill the ring in from around the gap, and it dims there while the stone is away. The shards drift on the halo's ring, over what drawing 8 shows behind them.
- **A soft haze keyed off green comes out patchy.** So around the shards the halo's haze is the still's own; only what lay behind each shard comes from drawing 8. Removal drawings stay as they are.
- **Drawing 2's embers are red-orange, not amber.** In motion they read as molten lava between his breaths, so it stays.
- **The game shows his still through a filter** (more contrast and colour, a gold rim light, a dark halo and a shadow). A filter on a playing video would be redrawn every frame, too much for a kiosk, so the clip carries that look itself. In free spins the still's rim turns ember while the clip's stays gold, a small difference.

Next: his gestures (`titan-idle-12` to `-21`, below) and the loops of his other poses (further below), in either order.

**Round 2 check (2026-12-16): all 63 drawings are in, and all are clean edits** (nothing else moved, and every stencil covers its part and stays on him). Seven need redoing, with the sharpened lines now in the tables:
- `titan-command-1`, `titan-summon-1` and `titan-waiting-1` turned his black stone grey-pink, with silver cracks.
- `titan-command-2`, `titan-summon-2` and `titan-waiting-2` turned his stone crimson instead of dimming the cracks.
- `titan-command-8` turned his whole arm pale grey, not just its cracks.

Crush and roar came out right with the same lines, so it was luck of the draw. Make each again from its pose's picture, in a new chat, and replace the file.

**Round 2 built (2026-12-16): he moves in every pose.** The seven redos came out right. The new `-2`s are a little olive, so I take them only as a dimmer light of his own colours. All his clips are built and play in the game, 10.9 MB in all:
- idle (6 s, rebuilt);
- his five gestures (3 s each). After a loop of idle, now and then one of them plays, each once before any comes again;
- the loops of command, crush, roar, summon and waiting (6 s each).

What the build showed:
- **The points in the game's art data are off by up to 130 px.** I take his face, fingertip, fist and foot from the drawings instead.
- **`titan-summon-10` keyed with dark outlines.** It only tells me how much brighter the corona gets.
- **A full whirl of roar's shards crossed his face.** They sweep to and fro on their ring instead.
- **The sceptre's lift and slam are cuts, not dissolves.** A dissolve between two drawings 230 px apart shows two sceptres.
- **What's left is small.** The mane's drift (11 in idle, 7 in the other poses) dissolves, so midway its two shapes show faintly at once.

**Round 5 (2026-12-17): his face stays still, and his moves need more steps.** His face no longer moves in any clip (see "His face stays as in his picture" under his gestures). The glance and laugh gestures are gone. The sceptre's lift, the closing hand and the aim jumped in steps, so 8 more drawings were asked for in "Smoother moves (round 5)" near the end. They are in and built.

## Your pictures

Edit `storage/app/art/stones-of-the-titan/video-in/titan-{pose}.png` (made by `scripts/art/stones-of-the-titan-video-frames.py`). Each is the pose as the game has it, 1080 × 1920, standing on the same feet line, on flat **chroma-key green** (`#00FF00`) that I remove. Green, because nothing of him is green; magenta would bite into the violet edges of his cloak.

## Rules (read before drawing)

1. **Use Gemini's image editing** (the Gemini app). It changes only what you ask and leaves the rest of the picture exact to the pixel, which is what this needs. ChatGPT image redraws the whole picture on every edit.
2. **Turn off the visible watermark** (in the Gemini app: Settings, Media watermark).
3. **Every drawing starts from the pose's own picture, never from another drawing.** Start a new chat for each pose and attach the picture to every request. An edit of an edit drifts in colour: Tutti Frutti's hip swings, made from another drawing, came back warmer.
4. **One drawing per request:** attach the picture, paste the prompt with its line, download the result.
5. **Only the named part changes.** Redo a drawing in which anything else moved or changed: his face, mane, halo, armour, cloak, sceptre, size, position or colours, or the background. Redo one in which a hand grew or lost fingers.
6. **He stays the Titan:** black obsidian (never purple, grey or blue), white-gold eyes (never red), bare stone hands (no glove or gauntlet), no helmet, no horns. Never six stones together.
7. **Keep it a tall 9:16 picture on the same flat green.** The tool may give it back at another size: that's fine.
8. **Delivery:** PNG, named as in the tables (`titan-idle-1.png`), in `C:\Git\Orange\storage\app\art\stones-of-the-titan\frames\`. Batches are fine.

## The prompt · attach `video-in/titan-{pose}.png`

```text
Edit this image. Change only this: {CHANGE} Everything else stays exactly as it is: the same titan with the same face, eyes, nebula mane and beard, halo, black obsidian body and glowing cracks, armour, cloak and sceptre, the same pose, the same size and position in the picture, the same detailed 3D render style, materials, colours and lighting, and the same perfectly flat bright chroma-key green background with no shadow, floor or gradient. He stays black obsidian with white-gold eyes: never purple, grey or blue skin, never red eyes, no helmet, no horns, no glove or gauntlet. Do not move, crop, zoom or redraw anything else, and keep the image the same shape. No text, and no effects beyond what this change asks for.
```

## Idle · `titan-idle` (the pilot)

| Drawing | {CHANGE} |
|---|---|
| `titan-idle-1` | `the glowing cracks all over his body burn hotter and brighter, white-gold at their cores and amber at their edges, and their light spills softly onto the polished black stone and the gold trim around them, as if molten starlight surged up through him. The cracks keep exactly the same paths and shapes; only their glow changes.` |
| `titan-idle-2` | `the glowing cracks all over his body dim to a low, deep amber ember glow, darker than now, as if the fire inside him drew back for a moment. The cracks keep exactly the same paths and shapes; only their glow changes.` |
| `titan-idle-3` | `his eyes blaze brighter: two small, intense white-gold stars with fine short rays of light, casting a faint white-gold glow on his brow, his cheekbones and the bridge of his nose.` |
| `titan-idle-4` | `the small star in the gold cage at the top of his sceptre flares brighter, white-hot at its core, with a soft halo of light around the cage and short rays shining out between its bars; the light catches the gold of the cage.` |
| `titan-idle-5` | `his eyes narrow into a colder, more menacing glare: his heavy brow presses lower and his stone eyelids close in tighter around the glowing eyes, which stay on the viewer.` |
| `titan-idle-6` | `a contemptuous snarl: his upper lip curls up on one side to bare his clenched stone teeth, his nostrils flare, and the furrows of his brow deepen; his eyes stay on the viewer.` |
| `titan-idle-7` | `the three small glowing stones floating above his open palm are gone, and so are the curved trails of light around them; the space above his palm is the same flat green background. His hand stays exactly as it is.` |
| `titan-idle-8` | `the seven rough meteorite shards of the halo above his head are gone; the thin glowing gold ring they float on stays exactly as it is, and wherever a shard was in front of his mane, the mane continues behind it.` |
| `titan-idle-9` | `his flowing mane and beard, and nothing else, are painted over in one flat, solid, unshaded pure red (#FF0000), like a stencil, with no texture, stars, highlights or glow; his face, his armour and everything else stay exactly as they are.` |
| `titan-idle-10` | `his long star-field cloak, and nothing else, is painted over in one flat, solid, unshaded pure red (#FF0000), like a stencil, with no texture, stars, highlights or glow; his body, armour, sceptre and everything else stay exactly as they are.` |
| `titan-idle-11` | `his nebula mane and beard drift as if in a slow cosmic current: the smoky strands curl a little further up and back, their wisps reshaped like drifting smoke and the tiny stars in them carried along; the mane stays about the same size.` |

- **7 and 8 take things away.** Redo one in which his hand changed, a stone or shard is left behind, or the halo's ring went with the shards.
- **9 and 10 are stencils** for me, not frames: the red must cover the whole mane and beard (or the whole cloak) and nothing else. Redo one in which the red spills onto his face, armour or the background, or leaves part of the mane or cloak uncovered.

**How I play idle** (6 seconds, looping):
- He breathes slowly and heavily: his chest and shoulders rise and fall.
- His inner fire breathes with him: the cracks swell brighter as he inhales (1) and sink to embers as he exhales (2).
- The stones above his palm circle his hand smoothly, tumbling as they go (lifted off with 7).
- The halo's shards float and turn slowly on their ring (lifted off with 8).
- His mane and beard drift like smoke and his cloak's folds billow slowly, while the stars in them twinkle (9 and 10 show me where they are; 11 is the smoke's drift).
- The sceptre's star pulses (4) with his rage.

## His gestures · `titan-idle-12` to `-21`

As with the girls, the game slips a gesture in now and then between his idle loops. Each starts and ends on the idle picture. The in-between drawings (14, 16) are what make a move read like video instead of a jump.

| Drawing | {CHANGE} |
|---|---|
| `titan-idle-12` | `he has begun to turn his head toward the left edge of the picture: his head turned a little to the left, his glowing eyes looking toward the left edge; his body, arms and sceptre stay exactly where they are.` |
| `titan-idle-13` | `his head is turned toward the left edge of the picture and his glowing eyes glare at the left edge with scorn, as if at something there; his body, arms and sceptre stay exactly where they are.` |
| `titan-idle-14` | `the fingers of his open left hand curl halfway closed, as if closing on something; nothing floats above the hand any more and the curved trails of light are gone; his arm stays exactly where it is.` |
| `titan-idle-15` | `his left hand is clenched into a tight fist where it was open, and brilliant white-gold light bursts out between his stone fingers; the cracks on that forearm glow hotter; nothing floats above the hand and the curved trails of light are gone; his arm stays exactly where it is.` |
| `titan-idle-16` | `he lifts his sceptre a little: his right hand and the sceptre are raised about a hand's width, the foot of the sceptre off the ground and his right arm bent a little more; the sceptre stays upright.` |
| `titan-idle-17` | `he lifts his sceptre higher, ready to strike the ground with it: his right hand and the sceptre are raised about two hands' width and his right arm is bent more; the sceptre stays upright.` |
| `titan-idle-18` | `a cruel, mocking half-smile: one corner of his mouth pulled up and a sliver of his stone teeth showing, his brow still drawn down in contempt.` |
| `titan-idle-19` | `a cruel, mocking laugh: his mouth open, showing his clenched stone teeth, his head tilted back a little and his eyes narrowed with scorn; his body and arms stay exactly where they are.` |
| `titan-idle-20` | `his nebula mane and beard flare out and up like a solar flare: wilder, fuller and brighter, the smoky strands streaming outward around his head and shoulders, with more stars glittering in them.` |
| `titan-idle-21` | `every crack in his body blazes white-hot, far brighter than now, a soft white-gold glow surrounds his whole figure like heat haze, and his eyes blaze pure white.` |

**The gestures, as I play them** (3 seconds each):
- **Crush:** the stones spiral down into his palm, his hand closes (14, 15) and light bursts from his fist and dies down. Then it opens again (14, then 7) and the stones form again above it.
- **Strike:** he lifts the sceptre (16, 17) and slams it down. On the impact his cracks flare (1), the star flares (4), he jolts, and a shockwave runs out from the sceptre's foot.
- **Rage:** his mane flares (20), his cracks blaze white (21), he trembles, and it ebbs away.

**His face stays as in his picture (2026-12-17).** You didn't like his face moving, so I no longer use the drawings that change it:
- his eyes (3, in every pose), the glare and the snarl (5, 6);
- the glance (12, 13) and the laugh (18, 19): those two gestures are gone;
- the grimace in crush (`titan-crush-11`), the roar's mouth (`titan-roar-8`, `-9`) and the bored eyelids in waiting (`titan-waiting-10`).

Drawing 21 still blazes his cracks and the haze around him, but his face is kept off it, so his eyes stay as they are. The aim drawings turned his head a little: that's kept off too, so on a win only his arm and the sceptre move.

## His other poses

Command, crush, roar, summon and waiting each get a loop of their own while they show. Edit **that pose's own picture**, `video-in/titan-{pose}.png`, in a new chat per pose, with the same prompt as above. Name the drawings `titan-{pose}-N.png` (e.g. `titan-command-1.png`).

**Every pose, drawings 1 to 7** (the same lines as idle's, so his light, smoke and cloth move the same in every pose):

| Drawing | {CHANGE} |
|---|---|
| `titan-{pose}-1` | `the glowing cracks all over his body burn hotter and brighter, white-gold at their cores and amber at their edges, as if molten starlight surged up through him, with a warm amber sheen on the stone right beside them. Only the light in the cracks changes: they keep exactly the same paths and shapes, and the polished black obsidian between them stays black and glossy, never grey, white, silver or pink.` |
| `titan-{pose}-2` | `the glowing cracks all over his body dim to a low, deep amber ember glow, darker than now, as if the fire inside him drew back for a moment. Only the light in the cracks changes: they keep exactly the same paths and shapes, and the black obsidian between them stays as black as now, with no red glow on it.` |
| `titan-{pose}-3` | `his eyes blaze brighter: two small, intense white-gold stars with fine short rays of light, casting a faint white-gold glow on his brow, his cheekbones and the bridge of his nose.` |
| `titan-{pose}-4` | `the rough meteorite shards floating on the ring of his halo are gone; the thin glowing gold ring they float on stays exactly as it is, and wherever a shard was in front of his mane, the mane continues behind it.` |
| `titan-{pose}-5` | `his flowing mane and beard, and nothing else, are painted over in one flat, solid, unshaded pure red (#FF0000), like a stencil, with no texture, stars, highlights or glow; his face, his armour and everything else stay exactly as they are.` |
| `titan-{pose}-6` | `his long star-field cloak, and nothing else, is painted over in one flat, solid, unshaded pure red (#FF0000), like a stencil, with no texture, stars, highlights or glow; his body, armour, sceptre and everything else stay exactly as they are.` |
| `titan-{pose}-7` | `his nebula mane and beard drift as if in a slow cosmic current: the smoky strands curl a little further up and back, their wisps reshaped like drifting smoke and the tiny stars in them carried along; the mane stays about the same size.` |

**Then each pose's own, from 8 on:**

**Command** (`titan-command`, he points at the reels):

**Retired (round 4, 2026-12-17).** The game's command pose is now his aim (see "Aiming the sceptre at the stones" below). The pointing picture and its drawings 1 to 13 are no longer used. Their prompts stay here for the record.

| Drawing | {CHANGE} |
|---|---|
| `titan-command-8` | `the glowing cracks along his outstretched pointing arm, from the shoulder to the fingertip, blaze white-hot, far brighter than the cracks on the rest of him. Only the light in the cracks changes: they keep exactly the same paths and shapes, and the black obsidian of his arm and hand between them stays black and glossy, never grey, white or silver.` |
| `titan-command-9` | `a small, intense spark of white-gold light gathers at the tip of his pointing index finger, with a soft glow around the fingertip and short fine rays; the finger stays exactly where it is.` |
| `titan-command-10` | `the small star in the gold cage at the top of his sceptre flares brighter, white-hot at its core, with a soft halo of light around the cage and short rays shining out between its bars; the light catches the gold of the cage.` |
| `titan-command-11` | `his eyes narrow into a colder, more commanding glare: his heavy brow presses lower and his stone eyelids close in tighter around the glowing eyes, which keep looking exactly where they look now.` |

How I play it: light runs down his arm in pulses (8) and gathers at his fingertip into a spark that flares and fades (9), his glare hardens (11), the star beats (10).

**From standing to pointing** (round 3, 2026-12-17: `titan-command-12` and `-13`, from the same `video-in/titan-command.png`). A win turns him from standing to pointing at the reels. These two drawings let his arm move between the two instead of the poses just crossfading. The two poses hold the sceptre in different hands, so that change stays a quick crossfade. The arm itself moves: drawn back to his chest, then thrust out to point. When the win is over it comes back in before he turns back to standing. Both drawings move the whole arm. Check them for a hand that grew or lost fingers, and for anything else that moved (rule 5).

| Drawing | {CHANGE} |
|---|---|
| `titan-command-12` | `his outstretched pointing arm is pulled back in, ready to point: his right arm is bent sharply at the elbow with the elbow down at his side, and his right hand is a clenched stone fist held up in front of his right shoulder at chest height; the arm keeps its black obsidian stone, glowing cracks and gold armour exactly as now. Where the outstretched arm reached is now the same flat chroma-key green background, and his head, body, cloak, left hand and sceptre stay exactly where they are.` |
| `titan-command-13` | `his pointing arm is only half extended: his right arm reaches out toward the left edge of the picture, the elbow still bent and lower than now, his hand about halfway between his chest and where it points now, its index finger starting to point toward the left edge; the arm keeps its black obsidian stone, glowing cracks and gold armour exactly as now. Where the arm reached beyond that is now the same flat chroma-key green background, and his head, body, cloak, left hand and sceptre stay exactly where they are.` |

How I play it: the standing pose crossfades into 12, the arm thrusts out through 13 to the point, and his fingertip flashes (9), each drawing dissolving into the next (see Softened below). Then the pose's loop plays. When the win is over, the arm comes back in (13, then 12), and he turns back to standing from there.

**Built (2026-12-17).** Both came out as clean edits. In 13 the hand sits lower than asked, at his waist, so the arm swings out low and then up into the point. That reads as a natural arc, so I kept it. Two things showed in the build:
- **The still's faint rim around the outstretched arm stayed as a ghost** where the arm used to be. It was too faint to count as changed. I clear it around whatever a drawing moved away.
- **The way out fades in over the loop.** The loop can be anywhere in its cycle when he leaves, so the way out holds his still for four frames, fades in over the first three, and drops the loop a frame before the arm moves. Otherwise the loop's arm would show where 12 and 13 leave a gap.

**Softened (2026-12-17).** The first build cut from drawing to drawing in a quarter of a second, which read as a jolt. Both ways now take about a second:
- **Way in:** 12 holds while his figure fades in. Then 13 dissolves in over four frames, and the point dissolves in over four more, followed by the flash.
- **Way out:** five frames of his still, then the arm dissolves back through 13 to 12 over four frames each. 12 holds briefly before he turns.
- **The page's crossfade:** the theme makes it softer too. The new pose rises in over half a second with no springy bounce, and a win lifts him slowly instead of hopping (theme `hostHop: 'rise'`). More in-between drawings would make the arm smoother still.

**Crush** (`titan-crush`, his fist raised, light bursting from it):

| Drawing | {CHANGE} |
|---|---|
| `titan-crush-8` | `the light bursting out of his clenched fist blazes brighter, white-hot between his stone fingers, with longer rays and a wider glow around the fist; the fist stays exactly as it is.` |
| `titan-crush-9` | `the light in his clenched fist dims to a deep amber glow seeping out between his stone fingers, with no rays; the fist stays exactly as it is.` |
| `titan-crush-10` | `the rock fragments and sparks flying out of his clenched fist are gone; the space around the fist is the same flat green background, and his fist and its light stay exactly as they are.` |
| `titan-crush-11` | `his teeth clench harder and his lips pull back in a grimace of crushing effort, the furrows of his brow deepening; his eyes stay where they look now.` |

How I play it: the light in his fist throbs (8, 9) with his grip, and the fragments (lifted off with 10) burst out of the fist again and again, tumbling away and fading.

**Roar** (`titan-roar`, his sceptre raised, roaring):

| Drawing | {CHANGE} |
|---|---|
| `titan-roar-8` | `his roaring mouth opens even wider, his jaw dropping lower and his stone teeth bared, and the inside of his mouth glows white-gold like a furnace; the rest of his face and his head stay exactly where they are.` |
| `titan-roar-9` | `his mouth is half closed, his jaw half raised and his lips parted over his clenched stone teeth, as between two roars; the rest of his face and his head stay exactly where they are.` |
| `titan-roar-10` | `the small star in the gold cage at the top of his raised sceptre flares brighter, white-hot at its core, with a soft halo of light around the cage and short rays shining out between its bars; the light catches the gold of the cage.` |

How I play it: he holds his roar (his mouth as in the picture, since 8 and 9 moved his face) while his cracks blaze in waves (1), the star flares at each peak (10), the halo's shards (lifted off with 4) sweep to and fro along their ring, and his mane streams (7).

**Summon** (`titan-summon`, the eclipse above him, his arms spread):

| Drawing | {CHANGE} |
|---|---|
| `titan-summon-8` | `the eclipse above his head is gone: the black disc, its fiery corona and the swirl of starlight around it; the space there is the same flat green background, and his halo, mane, hands and everything else stay exactly as they are.` |
| `titan-summon-9` | `the pale ribbons of starlight spiralling around his arms and body, and nothing else, are painted over in one flat, solid, unshaded pure red (#FF0000), like a stencil, with no glow; his body, arms, armour and everything else stay exactly as they are.` |
| `titan-summon-10` | `the eclipse's fiery corona blazes brighter and wider, white-gold at its inner edge, with longer flaring rays, and the swirl of starlight around it glows brighter; the black disc stays exactly as it is.` |

How I play it: the eclipse (lifted off with 8) turns slowly in its swirl and its corona pulses brighter, as 10 shows it (10 lights the corona rather than being laid over it: keyed off the green, its glow came out with dark outlines), and the ribbons of starlight (9 shows me where) spiral up around him toward it, with light running up them.

**Waiting** (`titan-waiting`, leaning on his sceptre):

| Drawing | {CHANGE} |
|---|---|
| `titan-waiting-8` | `the index finger of his upper hand on the sceptre is lifted off it, about to tap the sceptre impatiently; his other fingers and both hands stay exactly where they are.` |
| `titan-waiting-9` | `the middle finger of his upper hand on the sceptre is lifted off it, about to tap the sceptre impatiently; his other fingers and both hands stay exactly where they are.` |
| `titan-waiting-10` | `his eyes half close in boredom: his heavy stone eyelids lowered over the glowing eyes, his brow relaxed; the rest of his face stays exactly as it is.` |
| `titan-waiting-11` | `the small star in the gold cage at the top of his sceptre flares brighter, white-hot at its core, with a soft halo of light around the cage and short rays shining out between its bars; the light catches the gold of the cage.` |

How I play it: his fingers drum on the sceptre (8, 9, in turn), the star glows lazily (11), his breath slow. (His eyelids, 10, no longer droop: his face stays as in the picture.)

## Aiming the sceptre at the stones (round 4) · attach `video-in/titan-aim.png`

**Why.** The pointing pose (`titan-command`) is a different picture from standing: the sceptre is in his other hand, the stones above his palm are gone, and his stance and cloak differ. No movement can join those two, so any change between them dissolves one figure into another. On a win he now aims the sceptre he already holds at the reels instead. Every drawing is made from his standing picture, so only his arm, the sceptre and his head move, and the stones keep circling his other palm.

**The picture.** `video-in/titan-aim.png` is the standing picture at 72% of its size, against the right edge, with his feet on the same line, so there is green on the left for the sceptre to swing into. (`scripts/art/stones-of-the-titan-video-frames.py` makes it.) Keep him exactly where he is in it: same size, same place.

**Order.** Make `titan-aim-4` (the aim itself) first and check it against the list below. Then make 1, 2 and 3, each with both images attached: `titan-aim.png` first and your `titan-aim-4.png` second. They are the steps between, so they need to see where he ends up. New chat for this round. Same delivery folder: `storage/app/art/stones-of-the-titan/frames/`.

### `titan-aim-4` · attach `titan-aim.png`

```text
Edit this image. Change only this: he aims his sceptre at the left edge of the picture like a sorcerer aiming his staff. His right arm (on our left) reaches forward and out to the left at shoulder height, his hand gripping the shaft, and the sceptre slants at about 45 degrees: its gold cage with the glowing star is high and out to the left beyond his hand, pointing at the upper left of the picture, and its lower end angles down and across in front of his body toward his left knee. The star in the cage blazes brighter, white-hot at its core, with short rays. His head turns a little toward the left edge and his glowing eyes look along the sceptre. His left hand with the three small glowing stones floating above it, his body, legs, armour, cloak, mane, beard and halo stay exactly where they are. The sceptre stays the same sceptre, with the same length, shape and gold cage. Everything else stays exactly as it is: the same titan with the same face, black obsidian body and glowing cracks, the same size and position in the picture, the same detailed 3D render style, materials, colours and lighting, and the same perfectly flat bright chroma-key green background with no shadow, floor or gradient. He stays black obsidian with white-gold eyes: never purple, grey or blue skin, never red eyes, no helmet, no horns, no glove or gauntlet. Do not move, crop, zoom or redraw anything else, and keep the image the same shape. No text, and no effects beyond what this change asks for.
```

### `titan-aim-1`, `-2`, `-3` · attach `titan-aim.png` first, then your `titan-aim-4.png`

```text
Edit the first image. The second image shows the same titan a moment later, aiming his sceptre. Change only his right arm (on our left), his right hand, his sceptre and his head, to {STEP} The sceptre stays the same sceptre, with the same length, shape and gold cage, and his hand grips it the same way as in the second image. His left hand with the three small glowing stones floating above it, his body, legs, armour, cloak, mane, beard and halo stay exactly as they are in the first image. Everything else stays exactly as it is in the first image: the same titan with the same face, black obsidian body and glowing cracks, the same size and position in the picture, the same detailed 3D render style, materials, colours and lighting, and the same perfectly flat bright chroma-key green background with no shadow, floor or gradient. He stays black obsidian with white-gold eyes: never purple, grey or blue skin, never red eyes, no helmet, no horns, no glove or gauntlet. Do not move, crop, zoom or redraw anything else, and keep the image the same shape. No text, and no effects beyond what this change asks for.
```

| Drawing | {STEP} |
|---|---|
| `titan-aim-1` | `a quarter of the way from the first image to the second: the sceptre lifted a little off the ground and leaning a little toward the left, his right arm only starting to rise, his head only just beginning to turn. The star stays as bright as in the first image.` |
| `titan-aim-2` | `halfway between the first image and the second: his right arm raised halfway toward shoulder height, the sceptre leaning halfway toward its slant in the second image, his head turned halfway. The star a little brighter than in the first image.` |
| `titan-aim-3` | `three quarters of the way from the first image to the second, nearly there but not quite: his arm almost at shoulder height, the sceptre almost at its slant in the second image, his head almost turned. The star nearly as bright as in the second image.` |

**Redo a drawing when:**
- he grew, shrank or moved in the picture, or his stones hand, cloak, legs or halo changed;
- the sceptre changed: longer, shorter, another cage, another colour, or two sceptres;
- his hand grew or lost fingers, or doesn't hold the shaft;
- in 1 to 3: the step doesn't sit between its neighbours. The star should travel steadily from where it stands to where 4 has it: about a quarter, half and three quarters of the way.

**How I'll play it:**
- **Way in (about 1 s):** standing → 1 → 2 → 3 → 4. Steps this small can cut or blend briefly without showing two sceptres. As he arrives, light runs up the shaft and the star flashes.
- **While he aims:** the star pulses, his cracks breathe, and the stones keep circling his palm. These are the same motions as standing.
- **Way out:** 4 → 3 → 2 → 1 → standing.

The body never changes, so the game no longer dissolves one figure into another. If the swing still looks jumpy, I'll ask for one or two more steps between.

**Built (2026-12-17).** All four came out as clean edits. Only his arm, the sceptre and a small patch of his face changed; the right side of the picture is untouched. How it plays:
- **His aim is idle's own figure.** The aim is built on the smaller picture. Idle's drawings, made smaller the same way, move the rest of him: his cracks breathe, the stones circle his palm, the shards drift, and his mane and cloak flow. Those drawings stay off everything the aim drawings change, so the old arm never shows through. His smoke and cloth hold still there, so they don't bend the sceptre.
- **His still for the page** is idle's own still, with drawing 4 laid over it, on a canvas wider at the left for the sceptre. The game stands it exactly where idle stands, with the same feet and the same body centre.
- **Way in (1.2 s):** six frames of idle's very figure while his figure comes in over idle (a quick 0.2 s change, since only the moving light and the stones differ). Then the drawings cut in, as a cartoon times them: three frames of 1, then two each of 2 and 3, then 4. (Round 5 below puts a step between each, two frames each.) Then light runs from his fist up the shaft, and the star flares and settles into its beat.
- **Cut, not dissolved (2026-12-17):** the first build dissolved each drawing into the next over three frames. That showed two sceptres at once through the whole swing, which looked bad. Now every frame is one drawing. The star's light also goes out before the sceptre moves on the way out; otherwise it stayed hanging where he had aimed. More steps between would make the swing smoother.
- **While he aims:** the star beats twice every 3 seconds, and the rest of him moves as when he stands.
- **Way out (0.8 s):** five frames of the aim held (the kit fades this in over the loop), then 3, 2 and 1 cut back to standing. It ends on the frame before idle's loop begins, so the change back to idle is all but a cut.
- **With his stills only** (reduced motion, or a slow device), the aiming still crossfades with idle's softly, and only the arm dissolves.
- **His head stays still (2026-12-17).** The drawings turned his head toward the sceptre. Now everything they change around his face is dropped, so his face is idle's, in the clips and in the aiming still.

## Smoother moves (round 5) · `titan-idle-22` to `-25`, `titan-aim-5` to `-8`

**Why.** The sceptre's lift, the closing hand and the aim have too few drawings: each frame is one drawing, so the move jumps from one to the next. One more drawing between each pair halves every jump.

**How.** New chat for each pose. Attach the images named in the table: the pose's picture first, then your drawings from the earlier rounds (in `frames/`). The picture comes first because every drawing starts from it (rule 3). Paste the prompt with the drawing's lines. Same delivery folder: `storage/app/art/stones-of-the-titan/frames/`. In all of them his head and face stay exactly as in the picture.

### `titan-idle-22` to `-25` · attach `video-in/titan-idle.png` first, then the drawing named

```text
Edit the first image. The second image shows the same titan a moment later. Change only {PART}, to {STEP} Everything else stays exactly as it is in the first image: the same titan with the same face, eyes, nebula mane and beard, halo, black obsidian body and glowing cracks, armour, cloak and sceptre, the same size and position in the picture, the same detailed 3D render style, materials, colours and lighting, and the same perfectly flat bright chroma-key green background with no shadow, floor or gradient. His head and face do not move or turn. He stays black obsidian with white-gold eyes: never purple, grey or blue skin, never red eyes, no helmet, no horns, no glove or gauntlet. Do not move, crop, zoom or redraw anything else, and keep the image the same shape. No text, and no effects beyond what this change asks for.
```

| Drawing | Second image | {PART} | {STEP} |
|---|---|---|---|
| `titan-idle-22` | `titan-idle-16.png` | `his right hand (on our left) and the sceptre it holds` | `halfway between the first image and the second: the whole sceptre and his hand raised about half a hand's width, the foot of the sceptre just off the ground, his arm bent only a little more. The sceptre stays upright and keeps its length, shape and gold cage.` |
| `titan-idle-23` | `titan-idle-17.png` | `his right hand (on our left) and the sceptre it holds` | `between the sceptre in titan-idle-16 (raised one hand's width) and the second image (raised two hands' width): the whole sceptre and his hand raised about one and a half hands' width, his arm bent a little more than in titan-idle-16. The sceptre stays upright and keeps its length, shape and gold cage.` |
| `titan-idle-24` | `titan-idle-14.png` | `the fingers of his open left hand (on our right)` | `halfway between the first image and the second: his fingers just beginning to close, curled about a quarter of the way. Nothing floats above the hand any more and the curved trails of light are gone. His arm stays exactly where it is.` |
| `titan-idle-25` | `titan-idle-15.png` | `the fingers of his left hand (on our right)` | `nearly the second image but not quite: his fingers almost closed into a fist, with a little white-gold light glowing between them, much less than in the second image. Nothing floats above the hand and the curved trails of light are gone. His arm stays exactly where it is.` |

For 23, attach `titan-idle-17.png` as the second image and, if the tool takes a third, `titan-idle-16.png` too.

### `titan-aim-5` to `-8` · attach `video-in/titan-aim.png` first, then the drawings named

```text
Edit the first image. The other images show the same titan a moment later, raising his sceptre to aim it. Change only his right arm (on our left), his right hand and his sceptre, to {STEP} The sceptre stays the same sceptre, with the same length, shape and gold cage, and his hand grips it the same way as in the other images. His head and face do not move or turn: they stay exactly as in the first image. His left hand with the three small glowing stones floating above it, his body, legs, armour, cloak, mane, beard and halo stay exactly as they are in the first image. Everything else stays exactly as it is in the first image: the same titan with the same face, black obsidian body and glowing cracks, the same size and position in the picture, the same detailed 3D render style, materials, colours and lighting, and the same perfectly flat bright chroma-key green background with no shadow, floor or gradient. He stays black obsidian with white-gold eyes: never purple, grey or blue skin, never red eyes, no helmet, no horns, no glove or gauntlet. Do not move, crop, zoom or redraw anything else, and keep the image the same shape. No text, and no effects beyond what this change asks for.
```

| Drawing | Other images | {STEP} |
|---|---|---|
| `titan-aim-5` | `titan-aim-1.png` | `halfway between the first image and the second: the foot of the sceptre just lifting off the ground, the sceptre leaning only slightly toward the left, his right arm barely starting to rise. The star stays as bright as in the first image.` |
| `titan-aim-6` | `titan-aim-1.png`, then `titan-aim-2.png` | `halfway between the second image and the third: his arm, his hand and the sceptre's slant halfway between where they are in those two. The star as bright as in the second image.` |
| `titan-aim-7` | `titan-aim-2.png`, then `titan-aim-3.png` | `halfway between the second image and the third: his arm, his hand and the sceptre's slant halfway between where they are in those two. The star between its brightness in those two.` |
| `titan-aim-8` | `titan-aim-3.png`, then `titan-aim-4.png` | `halfway between the second image and the third: his arm almost at shoulder height and the sceptre almost at its slant in the third image, but not quite. The star nearly as bright as in the third image.` |

**Redo a drawing when:**
- the sceptre changed length, shape or cage, became two, or left his hand; a hand grew or lost fingers;
- his head or face moved or turned, or anything else moved (rule 5);
- the step doesn't sit between its neighbours. The sceptre's foot (in 22 and 23), the fingertips (24, 25) or the star (5 to 8) should land about halfway between where the two drawings around it have them.

**Built (2026-12-17).** All eight came out as clean edits: each changed only the sceptre and its arm, or the hand, and each step sits between its neighbours (the sceptre's top rises evenly, 23 almost exactly halfway between 16 and 17). The new aim drawings left his head alone, as asked; the head turn of 1 to 4 is still dropped. How they play, every frame one drawing:
- **Strike:** the lift goes idle → 22 → 16 → 23 → 17, two frames each, then he holds it. The slam goes down 17 → 23 → 16 → 22 → idle, one frame each, landing on the same frame as before, into the impact.
- **Crush:** his hand closes idle → 24 → 14 → 25 → 15, two frames each, the fist landing as the light bursts, and opens back the same way.
- **Aim, way in (35 frames, about 1.5 s):** six frames of idle's figure while his figure comes in, then standing → 5 → 1 → 6 → 2 → 7 → 3 → 8 → 4, two frames each (two thirds of a second). The light runs up the shaft as before.
- **Aim, way out (27 frames):** five frames of the aim held, then 4 → 8 → 3 → 7 → 2 → 6 → 1 → 5, two frames each, and eight frames of idle's figure.

## What I do with the drawings

`scripts/art/stones-of-the-titan-drawn.py` takes the same steps as Tutti Frutti's combiner (`scripts/art/tutti-frutti-drawn.py`): line each drawing up with its picture, take only what changed, key it, and lay it over the picture by a timing sheet. The Titan adds:
- **lifting off** the stones and the shards with 7 and 8 (the picture minus the drawing), and moving them myself;
- **smoke and cloth motion** inside the stencils 9 and 10, with the stars in them twinkling;
- **light and effects I draw myself:** light running up the sceptre into its star, rock flying from his fist, the eclipse turning, light running up the ribbons, a flash, a shockwave, a heat haze;
- **his own picture under it all:** the transparent still from round 1, so his glow and the haze of his mane stay exactly as in the game;
- **the game's look drawn in:** the filter the page puts on his still, so the clip needs none.

Every motion repeats every 3 seconds and every clip lasts a whole number of them, so each clip starts and ends on his still and a gesture can follow his loop without a jolt. In the game, the page (`public/js/orange/host-clips.js`) plays a pose's clip over its still while he holds the pose. The stills stay with reduced motion and on a device too slow for video.
