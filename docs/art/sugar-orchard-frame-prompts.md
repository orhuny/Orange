# Sugar Orchard: the Queen Bee in motion (frame prompts, round 5)

Audience: whoever makes the Queen Bee's animation drawings. Each prompt is complete once you paste in the line from the tables.

## The idea

The Queen comes alive the way the Tutti Frutti girls and the Titan did ([tutti-frutti-frame-prompts.md](tutti-frutti-frame-prompts.md), [stones-of-the-titan-frame-prompts.md](stones-of-the-titan-frame-prompts.md)). Her picture is held, you make drawings that each change one part of it, and I lay them over the picture by time and turn them into a clip. Every clip starts and ends on her picture, so the game can swap between the still and the clip without a jump.

What moves, and how:
- **Her face** moves through drawings: she opens her eyes, blinks, smiles, glances at the reels, laughs and winks.
- **Her antennae bob at full speed.** One drawing takes them off her picture, so I can lift them out and swing them from their roots myself, 24 frames a second.
- **Her hair sways and her gown shimmers.** Two drawings paint her hair and her gown flat red, which shows me exactly where they are. I then make her curls sway and run a soft sheen of light across the satin.
- **Her breathing** needs no drawing: I move her whole picture.
- **Her hand and head** move in small steps that cut from drawing to drawing, as a cartoon does. The Titan showed that a dissolve between two places of a limb shows two limbs at once.
- **Her wings stay the game's own.** The page flutters them behind her already, and her clip plays in front of them.

**Her looks stay as they are.** Every drawing is an edit of the picture already in the game.

**Start with the pilot:** idle and its gestures, drawings 1 to 15. I build her combiner and clips on them and show you the result. Her other poses (cheer, wow, honey, kiss, waiting), and a win built on her idle picture so she never dissolves into another figure, come after, with what the pilot teaches.

**Status (2026-12-17):** the pilot is built. All 15 drawings came in exact. `scripts/art/host-drawn.py queen` makes her idle clip and her five gestures (glance, giggle, kiss, air kiss, tilt) into `public/images/sugar-orchard/clips/`. The drawings were made on her first idle picture (`char-queen-idle`), not on `char-queen-idle-b`, which the game used to show, so the game's idle is now `char-queen-idle` (`scripts/art/process-sugar-orchard.py`). Next: her other poses and a win built on idle.

## Your pictures

Edit `storage/app/art/sugar-orchard/video-in/queen-{pose}.png`, made by `scripts/art/host-video-frames.py`. Each is the pose as the game has it, 1080 × 1920, on flat **chroma-key green** (`#00FF00`) that I remove. Green, because nothing of her is green, and magenta sits too close to her pink lips.

The game shows her from her antennae down to about mid-thigh; the rest of her gown is hidden behind the panels. Drawings may still change it: nothing there is lost.

## Rules (read before drawing)

1. **Use Gemini's image editing** (the Gemini app). It changes only what you ask and leaves the rest of the picture exact to the pixel. ChatGPT image redraws the whole picture on every edit.
2. **Turn off the visible watermark** (in the Gemini app: Settings, Media watermark).
3. **Every drawing starts from her own picture, never from another drawing.** Start a new chat and attach the picture to every request. An edit of an edit drifts in colour: Tutti Frutti's hip swings, made from another drawing, came back warmer.
4. **One drawing per request:** attach the picture, paste the prompt with its line, download the result.
5. **Only the named part changes.** Redo a drawing in which anything else moved or changed: her face, hair, flower, antennae, jewellery, gloves, gown, her size, position or colours, or the background. Redo one in which a hand grew or lost fingers.
6. **She stays as she is dressed:** the same strapless striped gown and long gloves, nothing more revealing.
7. **Keep it a tall 9:16 picture on the same flat green.** The tool may give it back at another size: that's fine.
8. **Delivery:** PNG, named as in the tables (`queen-idle-1.png`), in `C:\Git\Orange\storage\app\art\sugar-orchard\frames\`. Batches are fine.

## The prompt · attach `video-in/queen-idle.png`

```text
Edit this image. Change only this: {CHANGE} Everything else stays exactly as it is: the same woman with the same face, long curly brown hair, white flower, gold tiara with its two bee antennae, amber earrings, long brown satin gloves and strapless gold-and-brown striped satin gown with its honeycomb belt, the same pose, the same size and position in the picture, the same glossy 3D cartoon style, colours and lighting, and the same perfectly flat bright chroma-key green background with no shadow, floor or gradient. Do not move, crop, zoom or redraw anything else, and keep the image the same shape. No text, and no effects beyond what this change asks for.
```

## Idle · `queen-idle-1` to `-8` (the pilot)

In her picture she winks. Drawing 1 opens her eyes, so in motion she looks at the player and winks now and then, instead of winking all the time.

| Drawing | {CHANGE} |
|---|---|
| `queen-idle-1` | `both her eyes are open, looking at the viewer, with the same warm smile; she no longer winks.` |
| `queen-idle-2` | `both her eyes are half closed, halfway through a blink, with the same warm smile.` |
| `queen-idle-3` | `both her eyes are fully closed in a relaxed blink, with the same warm smile.` |
| `queen-idle-4` | `her smile is clearly wider and brighter, her lips parted a little to show a hint of her teeth; her eyes stay exactly as they are.` |
| `queen-idle-5` | `the two bee antennae on her tiara, with their round amber tips, are gone; her hair and the gold tiara continue where they were, and above her head is the same flat green background.` |
| `queen-idle-6` | `her long curly brown hair, and nothing else, is painted over in one flat, solid, unshaded pure red (#FF0000), like a stencil, with no texture, highlights or shine; her face, the white flower, the tiara, the antennae, her earrings and everything else stay exactly as they are.` |
| `queen-idle-7` | `her striped satin gown with its honeycomb belt, and nothing else, is painted over in one flat, solid, unshaded pure red (#FF0000), like a stencil, with no texture, stripes, highlights or shine; her skin, gloves, hair and everything else stay exactly as they are.` |
| `queen-idle-8` | `the fingers of her raised hand (on our right) curl gently inward toward her palm, as in a playful little come-here wave; her arm and her hand stay exactly where they are.` |

- **5 takes the antennae away.** Redo it if her hair or tiara changed, or a bit of an antenna is left behind.
- **6 and 7 are stencils** for me, not frames. The red must cover the whole of its part and nothing else. Redo one in which the red spills onto her face, skin, gloves or the background, or leaves part of her hair or gown uncovered.

**How I'll play idle** (6 seconds, looping):
- She breathes softly; her antennae bob from their roots (lifted off with 5) and her curls sway gently (6).
- She opens her eyes (1) and blinks every few seconds (2, 3). Her smile brightens and fades (4).
- A soft sheen runs across the satin of her gown now and then (7).
- Once a loop she beckons with her raised hand (8) and ends with a wink: her picture.

## Her gestures · `queen-idle-9` to `-15`

Now and then, between her idle loops, she does one of these, each a short clip of its own. Each starts and ends on her picture. Same prompt, same picture.

| Drawing | {CHANGE} |
|---|---|
| `queen-idle-9` | `both her eyes are open and glance toward the right edge of the picture, as if something there caught her attention, with the same warm smile; her head stays exactly where it is.` |
| `queen-idle-10` | `she laughs with delight: her mouth open in a bright laugh showing her teeth, both eyes crinkled shut with joy; her head stays exactly where it is.` |
| `queen-idle-11` | `her lips are puckered in a small air kiss toward the viewer; her eyes stay exactly as they are.` |
| `queen-idle-12` | `her raised hand (on our right) is brought halfway back toward her face, at the height of her chin, palm still turned up; her arm bends more at the elbow and her shoulder stays where it is.` |
| `queen-idle-13` | `her raised hand (on our right) is at her lips, her gloved fingertips touching them, as she blows a kiss: her lips puckered, her eyes on the viewer; her arm bends at the elbow and her shoulder stays where it is.` |
| `queen-idle-14` | `her head tilts a little toward her raised hand (to our right), her curls and earrings falling with it, her eyes on the viewer with a playful smile; her body and arms stay exactly where they are.` |
| `queen-idle-15` | `her head tilts further toward her raised hand (to our right), about twice as far as a small tilt, her curls and earrings falling with it, her eyes on the viewer with a playful smile; her body and arms stay exactly where they are.` |

- **12 and 13 move her arm.** Redo one in which her hand grew or lost fingers, her glove changed, or her other arm moved.
- **14 and 15 tilt her head.** Redo one in which her face changed beyond the smile, or her body moved. 15 must tilt further than 14, in the same direction.

**The gestures, as I'll play them** (3 seconds each):
- **Glance:** she looks over at the reels (9), back at the player (1), smiles (4) and winks.
- **Giggle:** she smiles (4) and giggles in bursts (10), her shoulders bouncing.
- **Blown kiss:** her hand comes to her lips (12, 13), she blows the kiss and her hand opens back out to the player, cut from drawing to drawing, as a little heart of honey-gold sparkles floats off her palm. Then she winks.
- **Air kiss:** she purses her lips for a second (11), then smiles (4).
- **Head tilt:** she tilts her head toward her hand (14, 15), holds it with a smile and comes back (14).

## What I do with the drawings

Like the Titan's: line each drawing up with her picture, take only what changed, key it, and lay it over the picture by a timing sheet. For the Queen, I add:
- **lifting off** her antennae with 5, and swinging them myself;
- **hair sway and the satin's sheen** inside the stencils 6 and 7;
- **effects I draw myself:** the sparkling heart of the blown kiss, honey-gold glints;
- **her own picture under it all:** the transparent still, so every edge stays exactly as in the game.

In the game, the shared slot page (`public/js/orange/host-clips.js`, which also plays the Titan's) plays her clip over her still while her wings flutter behind it. The stills stay with reduced motion and on a device too slow for video.
