# Trident of Poseidon: Poseidon in motion (frame prompts, round 2)

Audience: whoever makes Poseidon's animation drawings. Each prompt is complete once you paste in the line from the tables.

## The idea

Poseidon comes alive the way the Titan did ([stones-of-the-titan-frame-prompts.md](stones-of-the-titan-frame-prompts.md)). His picture is held, you make drawings that each change one part of it, and I lay them over the picture by time and turn them into a clip. Every clip starts and ends on his picture, so the game can swap between the still and the clip without a jump.

What moves, and how:
- **Light moves at full speed.** His glowing water markings, his eyes and the trident's prongs change brightness through drawings that dissolve into each other frame by frame.
- **Water, hair and cloth move at full speed.** Three drawings paint the water he rises from, his hair and beard, and his cloak flat red, which shows me exactly where they are. I then make the water churn, his hair drift as in a current and the cloak billow, 24 frames a second. One more drawing of each water and hair shape lets them change shape, not just sway.
- **His breathing** needs no drawing: I move his whole picture, his chest and shoulders rising.
- **His face and limbs** move through drawings in small steps. Big moves (the trident, his hand) cut from drawing to drawing as a cartoon does, never dissolve: the Titan showed that a dissolve between two places of a sceptre shows two sceptres at once.

**His win is built on his idle picture.** Today a win swaps his idle still for the pointing still with a crossfade, two different figures dissolving into each other. On the Titan that looked bad, so here the pointing hand is drawn from idle: his open hand closes into a point at the reels and nothing else changes.

**His looks stay as they are.** Every drawing is an edit of the picture already in the game.

**Start with the pilot:** idle and its gestures, drawings 1 to 22. I build his combiner and clips on them and show you the result. The loops of his other poses (strike, roar, summon, waiting) come after, with what the pilot teaches.

**Status (2026-12-17):** the pilot is built, and so is round 3 (smoother moves, below: drawings 23 to 26). All 22 drawings came in exact (no drift, no line-up needed). `scripts/art/host-drawn.py poseidon` makes his idle clip, his gestures (strike, sphere and surge; the glance and laugh were dropped with his face moves), his point and its way in and out, into `public/images/trident-of-poseidon/clips/`. His point is now idle's figure with drawing 21 (`storage/app/art/trident-of-poseidon/made/`). Next: the loops of strike, roar, summon and waiting.

## Your pictures

Edit `storage/app/art/trident-of-poseidon/video-in/poseidon-{pose}.png`, made by `scripts/art/host-video-frames.py`. Each is the pose as the game has it, 1080 × 1920, on flat **magenta** (`#FF00FF`) that I remove:
- **Magenta, not green**, because his water, markings and scales run from cyan into green.
- **He's a little smaller than the frame**, with magenta to his right for a pointing finger and above him for a lifted trident. Keep him exactly where he is.

The game shows him from the trident's tip down into the top of the water he rises from; the water column below is hidden behind the panels. Drawings may still change it: nothing there is lost.

## Rules (read before drawing)

1. **Use Gemini's image editing** (the Gemini app). It changes only what you ask and leaves the rest of the picture exact to the pixel. ChatGPT image redraws the whole picture on every edit.
2. **Turn off the visible watermark** (in the Gemini app: Settings, Media watermark).
3. **Every drawing starts from his own picture, never from another drawing.** Start a new chat for each pose and attach the picture to every request. An edit of an edit drifts in colour.
4. **One drawing per request:** attach the picture, paste the prompt with its line, download the result.
5. **Only the named part changes.** Redo a drawing in which anything else moved or changed: his face, hair, crown, armour, cloak, trident, the water, his size, position or colours, or the background. Redo one in which a hand grew or lost fingers.
6. **He stays our Poseidon:** no fish tail, no spiked or pointed crown (his crown is red coral with a pearl), no lightning, no sky and no marble columns.
7. **Keep it a tall 9:16 picture on the same flat magenta.** The tool may give it back at another size: that's fine.
8. **Delivery:** PNG, named as in the tables (`poseidon-idle-1.png`), in `C:\Git\Orange\storage\app\art\trident-of-poseidon\frames\`. Batches are fine.

## The prompt · attach `video-in/poseidon-idle.png`

```text
Edit this image. Change only this: {CHANGE} Everything else stays exactly as it is: the same sea god with the same face, eyes, long white hair and beard, red coral crown with its pearl, glowing turquoise water markings, scale-armour shoulder, blue cloak with gold trim, gold armbands, the swirl of sea water he rises from, and the golden trident with the sea serpent coiled around its shaft, the same pose, the same size and position in the picture, the same detailed painted 3D style, colours and lighting, and the same perfectly flat bright magenta background with no shadow, floor or gradient. He has no fish tail and no spiked crown. Do not move, crop, zoom or redraw anything else, and keep the image the same shape. No text, no lightning, and no effects beyond what this change asks for.
```

## Idle · `poseidon-idle-1` to `-11` (the pilot)

| Drawing | {CHANGE} |
|---|---|
| `poseidon-idle-1` | `the glowing turquoise water markings on his arms, chest and shoulders shine brighter, almost white at their centres and bright aqua at their edges, with a soft aqua glow on the skin right around them. The markings keep exactly the same paths and shapes; only their light changes.` |
| `poseidon-idle-2` | `the glowing water markings on his arms, chest and shoulders dim to a faint, deep teal glow, darker than now, as if the power of the sea drew back for a moment. The markings keep exactly the same paths and shapes; only their light changes.` |
| `poseidon-idle-3` | `his eyes glow: his irises light up a bright sea green with a soft aqua glow around them, casting a faint aqua light on his brow and cheekbones; his eyes stay on the viewer.` |
| `poseidon-idle-4` | `the three prongs of his golden trident shine: a bright aqua-white light runs along the edges of the prongs and a soft aqua glow surrounds the trident's head. The trident keeps exactly its shape, size and place.` |
| `poseidon-idle-5` | `a stern, commanding look: his brow lowers and draws together, his eyes narrow a little and his mouth sets firm under his moustache; his eyes stay on the viewer.` |
| `poseidon-idle-6` | `a warm, proud smile: the corners of his mouth lift under his moustache, showing a hint of his teeth, and fine laugh lines crinkle at the corners of his eyes; his eyes stay on the viewer.` |
| `poseidon-idle-7` | `the swirling sea water he rises from, with its foam, spray and bubbles, and nothing else, is painted over in one flat, solid, unshaded pure red (#FF0000), like a stencil, with no texture, highlights or glow; his body, cloak, trident and serpent stay exactly as they are, in front of the red where they are in front of the water now.` |
| `poseidon-idle-8` | `his long white hair and beard, with the strands of water flowing in them, and nothing else, are painted over in one flat, solid, unshaded pure red (#FF0000), like a stencil, with no texture, highlights or glow; his face, his coral crown and everything else stay exactly as they are.` |
| `poseidon-idle-9` | `his blue cloak with its gold trim, and nothing else, is painted over in one flat, solid, unshaded pure red (#FF0000), like a stencil, with no texture, highlights or glow; his body, his scale-armour shoulder, the water and everything else stay exactly as they are.` |
| `poseidon-idle-10` | `the sea water he rises from churns on, as a moment later: its waves and curls have turned further around the swirl and the white foam crests and spray are in new places, like a flowing whirl. The water stays about the same size and shape overall, with the same colours and light.` |
| `poseidon-idle-11` | `his long white hair and beard drift as if in a slow underwater current: the strands float a little further up and back and their waves are reshaped; the hair and beard stay about the same size.` |

- **7, 8 and 9 are stencils** for me, not frames. The red must cover the whole of its part and nothing else. Redo one in which the red spills onto his face, skin, crown or the background, or leaves part of the water, hair or cloak uncovered. His red coral crown stays coral: it is not part of the hair.
- **10 and 11 should look like the same water and hair a moment later**, not new ones. Redo one that grew, shrank, or changed colour.

**How I'll play idle** (6 seconds, looping):
- He breathes slowly and deeply; his chest and shoulders rise and fall.
- His markings breathe with him: brighter on the breath in (1), dimmer on the breath out (2).
- The water churns and foams around him, bubbles rise from it, his hair drifts and his cloak billows (7 to 11).
- His eyes glow (3) and the trident's prongs shimmer (4) now and then. Once a loop he gives a stern look (5) that warms into a smile (6).

## His gestures · `poseidon-idle-12` to `-19`

As with the Titan, the game slips a gesture in now and then between his idle loops. Each starts and ends on the idle picture.

| Drawing | {CHANGE} |
|---|---|
| `poseidon-idle-12` | `he has begun to turn his head toward the right edge of the picture: his head turned a little to the right, his eyes looking toward the right edge; his body, arms and trident stay exactly where they are.` |
| `poseidon-idle-13` | `his head is turned toward the right edge of the picture and his eyes look at the right edge with keen interest, as if at something there; his body, arms and trident stay exactly where they are.` |
| `poseidon-idle-14` | `he lifts his trident a little: the whole trident and the hand holding it (on our left) are raised about a hand's width, his arm bent a little more; the trident stays upright and keeps its shape, length and serpent.` |
| `poseidon-idle-15` | `he lifts his trident higher, ready to strike down with it: the whole trident and the hand holding it (on our left) are raised about two hands' width, his arm bent more; the trident stays upright and keeps its shape, length and serpent.` |
| `poseidon-idle-16` | `a small sphere of glowing, swirling sea water, about the size of his fist, hovers just above his open palm, with tiny bubbles inside it and a thin ring of spray around it; his hand stays exactly as it is.` |
| `poseidon-idle-17` | `a hearty laugh: his mouth open in a laugh under his moustache, showing his teeth, his head tilted back a little and his eyes crinkled with mirth; his body and arms stay exactly where they are.` |
| `poseidon-idle-18` | `the sea water he rises from surges up higher and wilder around him: taller waves, more white foam and spray flying up around his waist and cloak, and a brighter aqua light inside the water.` |
| `poseidon-idle-19` | `every glowing water marking on him blazes bright aqua-white, far brighter than now, a soft aqua glow surrounds his whole figure, and his eyes blaze bright aqua.` |

- **14 and 15 move the trident.** Redo one in which the trident changed length, lost or changed its serpent, became two, or left his hand.
- **16 adds the water sphere only.** I lift it off the picture and move it myself, so redo one in which his hand changed.

**The gestures, as I play them** (3 seconds each):
- **Strike:** he lifts the trident (14, 15) and drives it down. On the impact his markings flare (1), the prongs flash (4), and a ring of water and bubbles bursts out from the trident.
- **Sea sphere:** a sphere of water gathers above his palm (16), turns, and bursts into droplets that become bubbles.
- **Surge:** the sea rises around him (18) and his power blazes (19, kept off his eyes), then it ebbs away.

**His face stays as in his picture (2026-12-17).** You didn't like his face moving, so I no longer use the drawings that change it: his eyes (3), the stern look (5), the smile (6), the glance (12, 13), the laugh (17) and the proud look on his win (22). The glance and laugh gestures are gone.

## His win: pointing at the reels · `poseidon-idle-20` to `-22`

Still from the idle picture, with the same prompt. These take over from the pointing still (`poseidon-point`), so his body never changes on a win: only his hand and head move.

| Drawing | {CHANGE} |
|---|---|
| `poseidon-idle-20` | `the fingers of his open hand (on our right) close halfway, his index finger starting to straighten toward the right edge of the picture; his arm stays exactly where it is.` |
| `poseidon-idle-21` | `his open hand (on our right) becomes a pointing hand: his index finger points straight toward the right edge of the picture, his other fingers curled in and his thumb resting on them; his arm stays exactly where it is.` |
| `poseidon-idle-22` | `his head is turned toward the right edge of the picture and he smiles proudly at the right edge, as if pleased with something there; his body, arms and trident stay exactly where they are.` |

- Redo 20 or 21 if the hand grew or lost fingers, if the arm moved, or if the finger points anywhere but at the right edge.
- 21 and 22 change different parts, so I show them together.

**How I play it:**
- **Way in (about half a second):** his hand closes (20) and points (21), cut from drawing to drawing. His markings flare once (1). His head and face stay as in his picture.
- **While the win plays:** he holds the point; his markings breathe and the water churns.
- **Way out:** 20, then his open hand.

## Smoother moves (round 3) · `poseidon-idle-23` to `-26`

**Why.** The trident's lift and the hand's point have only two drawings each, so they jump from one to the next. Two more steps each make them move instead.

**How.** New chat. Attach two images to each request: `video-in/poseidon-idle.png` first, then the drawing named in the table (yours from the earlier rounds, in `frames/`). Paste the prompt below with the drawing's line. Same delivery folder.

```text
Edit the first image. The second image shows the same sea god a moment later. Change only {PART}, to {STEP} Everything else stays exactly as it is in the first image: the same sea god with the same face, eyes, long white hair and beard, red coral crown with its pearl, glowing turquoise water markings, scale-armour shoulder, blue cloak with gold trim, gold armbands, the swirl of sea water he rises from, and the golden trident with the sea serpent coiled around its shaft, the same size and position in the picture, the same detailed painted 3D style, colours and lighting, and the same perfectly flat bright magenta background with no shadow, floor or gradient. His head and face do not move. He has no fish tail and no spiked crown. Do not move, crop, zoom or redraw anything else, and keep the image the same shape. No text, no lightning, and no effects beyond what this change asks for.
```

| Drawing | Second image | {PART} | {STEP} |
|---|---|---|---|
| `poseidon-idle-23` | `poseidon-idle-14.png` | `the trident and the hand holding it (on our left)` | `halfway between the first image and the second: the whole trident and his hand raised about half a hand's width, his arm bent only a little more. The trident stays upright and keeps its shape, length and serpent.` |
| `poseidon-idle-24` | `poseidon-idle-15.png` | `the trident and the hand holding it (on our left)` | `halfway between the trident in poseidon-idle-14 (raised one hand's width) and the second image (raised two hands' width): the whole trident and his hand raised about one and a half hands' width. The trident stays upright and keeps its shape, length and serpent.` |
| `poseidon-idle-25` | `poseidon-idle-20.png` | `the fingers of his open hand (on our right)` | `halfway between the first image and the second: his fingers just beginning to close, curled about a quarter of the way, his index finger still loose. His arm stays exactly where it is.` |
| `poseidon-idle-26` | `poseidon-idle-21.png` | `the fingers of his hand (on our right)` | `nearly the second image but not quite: his index finger almost straight toward the right edge of the picture, his other fingers almost curled in. His arm stays exactly where it is.` |

For 24, attach `poseidon-idle-15.png` as the second image and, if the tool takes a third, `poseidon-idle-14.png` too.

**Redo a drawing when** the trident changed length, lost or changed its serpent, became two or left his hand; the hand grew or lost fingers; his head, face or anything else moved; or the step doesn't sit between its neighbours.

**Built (2026-12-17).** All four came out as clean edits: each changed only the trident and its hand, or the pointing hand, and each step sits between its neighbours (the trident's tip rises evenly, 23 and 24 about halfway). How they play, every frame one drawing:
- **Strike:** the lift goes idle → 23 → 14 → 24 → 15, two frames each (a third of a second), then he holds it. He drives it down 15 → 24 → 14 → 23 → idle, one frame each, landing on the same frame as before, into the impact.
- **Point:** on the way in, after six frames of his figure coming in, idle → 25 → 20 → 26 → 21, two frames each (the way in is 18 frames now). On the way out, five frames of the point held, then 21 → 26 → 20 → 25 → idle, two frames each, and five frames of idle (17 frames).

## What I do with the drawings

Like the Titan's: line each drawing up with its picture, take only what changed, key it, and lay it over the picture by a timing sheet. For Poseidon, I add:
- **water, hair and cloth motion** inside the stencils 7, 8 and 9, and the water's foam sparkling;
- **light and effects I draw myself:** the ring of water from the trident's strike, the sea sphere turning and bursting, bubbles;
- **his own picture under it all:** the transparent still from round 1, so the see-through spray of his water stays exactly as in the game.

In the game, the shared slot page (`public/js/orange/host-clips.js`, which also plays the Titan's) plays a pose's clip over its still. The stills stay with reduced motion and on a device too slow for video.
