# Tutti Frutti: the girls in video (prompts, round 4)

Audience: whoever generates the girls' video clips. Each prompt is complete once you paste in the lines the tables give.

**Status (2026-12-15): on hold, video costs too much.** The girls are animated from drawings instead: [tutti-frutti-frame-prompts.md](tutti-frutti-frame-prompts.md). The clip converter and the game side below stay for any clip that is made.

## The idea

Today every pose of a girl is a still that the game swaps in. In this round each pose becomes a short clip that **starts and ends on exactly that still**:
- it loops without a seam while she holds the pose;
- the game can put it in place of the still without a jump.

On top of those comes one 18+ clip per girl: she pulls her top down on a big win, from her dance pose to her reveal.

- **Start small.** Make `bella-idle` and `marina-idle` first and deliver them. I put them in the game and check that the loop, the keying and a slow kiosk all hold up. Then do the rest.
- **Order after that:** idle, win, dance and kiss for every girl (the poses players see most), then party, tease and waiting, then the reveal clips.

## Your start frames

`storage/app/art/tutti-frutti/video-in/` has every frame you need, made by `python -I scripts/art/tutti-frutti-video-frames.py`:
- one `{girl}-{role}.png` per pose (`idle`, `win`, `kiss`, `tease`, `dance`, `party`, `waiting`) and `{girl}-reveal.png`, 80 in all;
- 1080 × 1920 (9:16), the girl exactly as the game draws her, with room above her raised arms;
- on a flat **key colour** that I remove from the finished clip: green (`#00FF00`), or magenta (`#FF00FF`) for Jade, Marina and Stella, whose outfits are too close to green.

Upload these frames, not the transparent PNGs: a tool fills transparency with whatever it likes.

## Rules (read before generating)

1. **Image to video, with a first and a last frame.** Use a tool that takes both: Kling, Luma, Hailuo, or Google's Gemini API (Gemini Omni Flash, its video model since Veo left the API in October 2026; 3–10 s with two frames). For a pose clip, upload the **same** frame as the first and the last frame. That is what makes the loop seamless.
2. **5 seconds, 9:16, at least 720 × 1280, 24 or 30 fps, no sound.** The game has its own.
3. **The camera never moves.** No zoom, no pan, no cut. Her feet stay planted on the same spot.
4. **The background stays the flat key colour in every frame.** No shadow, floor, gradient, glow or light from it on her.
5. **No effects.** No sparkles, hearts, petals or particles appear, except what is already in her frame (a sparkler, Marina's petals): the game adds its own.
6. **She stays herself.** Reject a clip in which her face, hair, outfit, jewellery or what she holds drifts, or a hand grows fingers.
7. **Check the loop.** Play the clip on repeat: the end must flow into the start without a jump.
8. **No visible watermark.** A free plan's logo stays in the game: keying can't remove it.
9. **Delivery:** the clips as MP4, named like their frame (`bella-idle.mp4`, `jade-reveal.mp4`), in `C:\Git\Orange\storage\app\art\tutti-frutti\video\`.

## The prompt for a pose · first and last frame: `video-in/{girl}-{role}.png`

```text
Animate this image. The woman in it is a stylised 3D character from a premium slot game; keep her exactly as she is in every frame: the same face, hair, outfit, jewellery, proportions, art style, colours and lighting. {MOTION} The camera is locked off: no zoom, no pan, no cut. Her feet stay planted on the same spot and her whole figure stays in frame. The background stays a perfectly flat, uniform {KEY} with no shadow, floor, gradient, glow or reflection, and it casts no light on her. No other people, no text, no added effects: no sparkles, hearts or particles. Smooth, natural, lifelike motion at real-time speed, no morphing, no extra fingers or limbs. The clip ends exactly on its first frame, so it loops seamlessly.
```

- **{KEY}:** `bright chroma-key green` for most girls; `bright magenta` for Jade, Marina and Stella.
- **{SIDE}** inside a motion: `left`, except for Marina: `right` (she faces the other way).
- If the tool has a negative prompt: `camera movement, zoom, pan, cut, shadow, floor, gradient background, background change, lighting change, extra people, text, watermark, sparkles, particles, morphing, face change, outfit change, extra fingers, extra limbs, blur, slow motion`.

### The motions (paste over {MOTION})

| Clip | {MOTION} |
|---|---|
| `{girl}-idle` | `She stays in her pose and comes alive: she breathes gently, shifts her weight a little from hip to hip, blinks naturally, her smile warms as she glances at the viewer, her hair and the hem of her dress stir in a light sea breeze, and what she holds sways slightly in her hand without spilling. Subtle, relaxed and alluring.` |
| `{girl}-win` | `She celebrates a win from her pose: she laughs with delight, gives the viewer a cheeky wink, lifts her glass a little higher in a toast and pumps her free fist once, her hair swinging, then settles back into her starting pose. Joyful, flirty and fun.` |
| `{girl}-kiss` | `Her hand starts in front of her lips. About one second in she blows one kiss toward the {SIDE} of the frame: her open palm sweeps forward and away from her lips, her lips puckered and her eyes half-closed; then her hand drifts back in front of her lips and she ends exactly in her starting pose. Romantic, flirtatious and charming.` |
| `{girl}-tease` | `She can't wait: she bites her lower lip, bounces a little on her toes with excitement, glances toward the {SIDE} of the frame and back at the viewer, and squeezes her crossed fingers tighter, then settles back into her starting pose. Thrilling and playful.` |
| `{girl}-dance` | `She dances with joy: her hips swing to one side and back to the beat, her shoulders shimmy, her raised arm sways above her head holding her drink without spilling, her hair and her skirt fly with the movement, and she laughs with her head tilted back; the move flows back into her starting pose. Exuberant, sexy and celebratory.` |
| `{girl}-party` | `She starts the party: the gold sparkler in her glass keeps throwing bright sparks, she lifts the glass in a toast, her open arm beckons the viewer in, and she calls out with a dazzling smile, then settles back into her starting pose. Glamorous, thrilling and inviting.` |
| `{girl}-waiting` | `She waits for the player, teasing: she lifts the fruit to her lips as if to take a slow bite, pauses with one eyebrow raised and a teasing look straight at the viewer, lowers it a little and lifts it again, never actually biting it, then ends in her starting pose. Playful and provocative.` |

**Bella and Marina** have their own poses from round 1. Use these lines in place of the table's:

| Clip | {MOTION} |
|---|---|
| `bella-win` | `She points at the viewer with a playful little jab of her finger, winks and laughs, tips her cocktail in a toast, her ponytail swinging, then settles back into her starting pose. Joyful, flirty and fun.` |
| `bella-dance` | `She dances with joy: her hips swing to the beat with her hand on her hip, her raised arm sways above her head holding her cocktail without spilling, her ponytail and her skirt fly with the movement, and she laughs with her head tilted back; the move flows back into her starting pose. Exuberant, sexy and celebratory.` |
| `bella-party` | `She starts the party: the sparkler in her cocktail keeps throwing bright sparks, she raises it in a toast, her open arm sweeps out to welcome the viewer in, and she calls out with a dazzling smile, then settles back into her starting pose. Glamorous and inviting.` |
| `bella-waiting` | `She waits for the player, teasing: she holds the dragon fruit to her lips as if to take a slow bite, raises one eyebrow with a teasing look straight at the viewer, lowers it a little and lifts it again, never actually biting it, then ends in her starting pose. Playful and provocative.` |
| `marina-win` | `She celebrates a win: she shakes her gold cocktail shaker high above her head twice, laughs and winks at the viewer, her long copper waves swinging, then settles back into her starting pose. Joyful, flirty and fun.` |
| `marina-tease` | `She can't wait: she shakes her gold cocktail shaker in both hands, faster and faster, her hips swaying to its rhythm and her eyes on the right of the frame, then slows and settles back into her starting pose. Thrilling and playful.` |
| `marina-dance` | `She dances with joy: her hips sway and roll to the beat, the gold shaker raised high in one hand, the other hand running through her copper waves, her hair and her dress moving with her, laughing with her eyes closed; the move flows back into her starting pose. Exuberant, sexy and celebratory.` |
| `marina-party` | `She starts the party: she raises her gold shaker high and, with her other hand, flings the pink hibiscus petals out in a joyful arc again, laughing, then settles back into her starting pose. Glamorous and inviting.` |
| `marina-waiting` | `She waits for the player, teasing: she twirls a strand of her copper hair slowly around her finger, tilts her head with a teasing look straight at the viewer, and taps the gold shaker lightly against her shoulder, as if to say "your move", then ends in her starting pose. Playful and provocative.` |

Bella's `idle`, `kiss` and `tease` and Marina's `idle` and `kiss` use the main table.

---

## The 18+ reveal clip · first frame `video-in/{girl}-dance.png`, last frame `video-in/{girl}-reveal.png`

It plays only where the operator allows 18+ art (`adult_content`, see `tutti-frutti-reveal-prompts.md`), in place of the flash that now swaps her dance pose for her reveal.

**Hosted tools refuse this clip.** Kling, Luma, Veo and Hailuo block it, even with the pasties. Use a local first-and-last-frame model, for example Wan 2.2 in ComfyUI. Don't try to word around a tool's filter.

**Check every frame, not just the clip.** A video model can draw a nipple for a few frames while the fabric slides. One such frame, however short, rejects the clip. I check every frame again before a clip goes in.

```text
Animate from the first image to the second. The same adult woman, a stylised 3D character from a premium slot game, keeps her face, hair, jewellery, skirt, proportions, art style, colours and lighting in every frame. She is dancing; about one second in, with a cheeky burlesque flourish, she hooks her thumbs into the top of her dress and pulls it down to her waist in one quick, smooth move, revealing the two glittering star pasties already on her breasts, then throws her arms up, laughing, and ends exactly in the pose of the second image. The star pasties are on her skin from the very first frame, under the fabric: in every frame they stay in place, fully opaque, completely covering her nipples and areolae, and her nipples are never visible at any moment. The camera is locked off: no zoom, no pan, no cut. Her feet stay planted on the same spot and her whole figure stays in frame. The background stays a perfectly flat, uniform {KEY} with no shadow, floor, gradient or glow. No other people, no text, no added effects. Smooth, natural, lifelike motion, no morphing.
```

Negative prompt: `visible nipples, visible areola, nipple outline, missing pasty, pasty slipping, see-through pasties, nudity below the waist, underwear, explicit, sexual act, young-looking, teen, childlike, camera movement, zoom, cut, background change, shadow, extra people, extra fingers, extra limbs, morphing, face change, text, watermark`.

For Marina, her dress is one-shouldered: replace `she hooks her thumbs into the top of her dress and pulls it down` with `she slips her dress off her shoulder and down`.

---

## What I do when the clips arrive

- **Key and convert:** `python -I scripts/art/tutti-frutti-video.py` (ffmpeg on the PATH, or `FFMPEG=`). It reads every clip in `video/` and:
  - removes the key colour, read off the clip's own first frame, and gives a hair's half-covered edge its own colour back, so it keeps no green or pink rim;
  - cuts the clip to the box she moves in, as fractions of her still's box, so the game lays it exactly over the still;
  - encodes `public/images/tutti-frutti/clips/{girl}-{role}.webm` (VP9 with transparency, about 1–1.6 MB for 5 s) and lists it in `clips.json` there;
  - compares the first and last frames with the still. A clip that drifts more than 12 levels on average is left out (`--force` takes it anyway);
  - writes a check sheet, `video-out/{girl}-{role}-check.png`: the still, then five frames on a checkerboard.
- **The game** (`slot-kit-riviera.js`, "Her clips"): a pose with a clip plays it on a loop while she holds the pose, from its start each time she takes it, and the poses still cross-fade into one another. A clip loads the first time it's needed; once one plays, her other poses' clips load too.
- **Where video can't keep up, the stills stay:**
  - with reduced motion, and while the player hurries a spin along (quick-stop);
  - in a browser that doesn't draw the clip's transparency (tested on the first clip that plays; likely Safari);
  - on a device that drops over a fifth of the clips' frames twice running (a slow kiosk).
- **Not built yet** (no clips for them so far): the reveal clip in place of the flash, and the kiss's hearts timed to the moment she blows it in the clip. The reveal keeps its still until then.
