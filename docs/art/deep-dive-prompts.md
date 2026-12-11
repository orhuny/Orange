# Deep Dive: art prompts

Audience: whoever generates Deep Dive's art. Where the art goes and how it is built: [README.md](README.md).

Deep Dive's first art was made before this pipeline and has no prompts. This file starts with the sea mines (2026-12-11). A sea mine hits the sub at the crash point, and other mines drift past during the dive as near misses.

## How to use them

- Each prompt is complete: copy it as it is. Attach the file it names as the style reference.
- Deliver the highest-resolution PNG you can get, named as below, in `storage/app/art/deep-dive/`. I cut out, align, resize and pack them.
- The two mines in a sheet must match exactly except for the light. If they don't, generate it again or send several takes.
- Prompts 1 and 2 are for the Jackpot Reef skin; prompts 3 and 4 are for the Gothic Nightmare skin.

---

**1. Jackpot Reef mine, calm and armed** → `mine-jackpot.png` · 2:1 · attach `public/images/deep-dive/sub-jackpot.webp`
> Glossy, polished 2D cartoon game art for a premium mobile casino game, in the same style as the attached golden submarine: smooth rounded shapes, soft airbrushed 3D-like shading, bright specular highlights, neat round rivets, rich saturated colours, crisp clean edges. A sprite sheet of one cartoon naval sea mine drawn twice, side by side, at the same size and in the same pose: a chubby round sphere of glossy charcoal-black iron, a riveted polished-brass band around its middle, seven or eight short stubby contact horns with shiny brass caps spread evenly over its surface, a small round red glass warning lamp on top, and a small brass mooring ring at the very bottom centre. Seen straight from the front, slightly from above. Left: dormant, the lamp a dark unlit red. Right: exactly the same mine, armed: the lamp lit bright red and the horn caps glowing hot orange-red. Nothing else changes between the two. A wide gap between them, no grid lines. Family-friendly: no skull, no face. Isolated on a perfectly flat solid magenta background (#FF00FF): no gradient, no texture, no shadow on the background, no other objects. Any glow stays inside the mine's outline, with no halo or light spill on the background. Keep a clear margin all round. No text, no letters, no numbers, no watermark, no UI, no border.

**2. Jackpot Reef mooring chain** → `mine-chain-jackpot.png` · 9:16 · attach prompt 1's result
> Glossy, polished 2D cartoon game art in the same style as the attached sea mine. A single straight anchor chain hanging perfectly vertically down the centre of the image, from the very top edge to the very bottom edge: about ten oval links alternating face-on and edge-on, glossy charcoal-black iron with warm brass highlights to match the mine. Every link is the same size and evenly spaced. The chain runs off both the top and the bottom edge so it can be repeated end to end. Isolated on a perfectly flat solid magenta background (#FF00FF): no gradient, no texture, no shadow, nothing else. No text, no letters, no watermark, no UI, no border.

**3. Gothic Nightmare mine, dormant and armed** → `mine-gothic.png` · 2:1 · attach `public/images/deep-dive/sub-gothic.png`
> Hand-drawn gothic storybook illustration in the same style as the attached striped submarine: scratchy hand-inked black linework with cross-hatching, a desaturated palette of bone white, ash grey, dusty violet and rusty iron, crooked whimsical shapes. A sprite sheet of one old sea mine drawn twice, side by side, at the same size and in the same pose: a lopsided, slightly squashed sphere of dark rusty iron covered in mismatched riveted patches held on with crude stitches, a band of black and bone-white stripes around its middle, crooked contact horns of different lengths sticking out all round (a couple curling at the tip), a small caged lantern on top, and a rusty mooring ring at the very bottom centre. Seen straight from the front, slightly from above. Left: dormant, the lantern glass dull and dark. Right: exactly the same mine, armed: the lantern blazing a sickly yellow-green, the horn tips glowing the same green, and thin green light leaking through the seams between the patches. Nothing else changes between the two. A wide gap between them, no grid lines. Spooky but playful, family-friendly: no skull, no face. Isolated on a perfectly flat solid magenta background (#FF00FF): no gradient, no texture, no shadow on the background, no other objects. Any glow stays inside the mine's outline, with no halo or light spill on the background. Keep a clear margin all round. No text, no letters, no numbers, no watermark, no UI, no border.

**4. Gothic Nightmare mooring chain** → `mine-chain-gothic.png` · 9:16 · attach prompt 3's result
> Hand-drawn gothic storybook illustration in the same style as the attached sea mine: scratchy hand-inked black linework with cross-hatching. A single anchor chain hanging straight down the centre of the image, from the very top edge to the very bottom edge: about ten hand-forged links of rusty black iron alternating face-on and edge-on, slightly irregular but all about the same size and evenly spaced. The chain runs off both the top and the bottom edge so it can be repeated end to end. Isolated on a perfectly flat solid magenta background (#FF00FF): no gradient, no texture, no shadow, nothing else. No text, no letters, no watermark, no UI, no border.

**Not generated (done in code):**
- the mine's halo and blinking light;
- the drifting and swaying;
- the chain's length;
- the near misses;
- the hit, which plays each skin's existing explosion sprite from its flash frame onward. An underwater blast already looks like that sprite: the flash, then a gas bubble round the torn hull.
