# Deep Dive: art prompts

Audience: whoever generates Deep Dive's art. Where the art goes and how it is built: [README.md](README.md).

Deep Dive's first art was made before this pipeline and has no prompts. This file starts with the sea mines (2026-12-11). A sea mine hits the sub at the crash point, and other mines drift past during the dive as near misses. The logos (2026-12-12) are at the end: [The logo](#the-logo).

## Status (2026-12-11): delivered and in the game, both skins

- **Delivered:** all eight, in `storage/app/art/deep-dive/`. The game uses those takes. The extra takes in `alternates/` are not used: in two of them, blast frames run over their cell edges.
- **Built:** `python -I scripts/art/process-deep-dive.py` writes `public/images/deep-dive/mine-*.webp` and prints the measurements the scene's CSS uses. It builds only the mine files; the older art in that folder is left as it is.
  - Each mine sheet becomes two equal frames. Gothic's armed mine came 3 px to the side and is moved back.
  - Each chain becomes a strip of whole links that repeats seamlessly.
  - Each blast's 12 frames go into one 6 × 2 sheet, each frame re-centred: the generator's cells were up to 40 px off.
  - Jackpot Reef's blast is turned from light on black into light on transparent.
  - Gothic Nightmare's see-through bubble came tinted by the magenta behind it. The build keeps the bubble see-through and takes the tint out.
- **In the game:** `resources/views/crash/scenes/dive/` (`styles-mines.blade.php`, `scene.blade.php`, `script.blade.php`).
  - During the dive, one mine after another rises at the sub on a course that nearly hits it, and passes a few pixels from the nose or the tail, in turn.
    - The first reaches the sub about 2.5 s into the dive. They come more often as the dive speeds up.
    - They run on the round's clock, so every player sees the same mines.
    - As one closes in, its lamp blinks faster, its halo grows round all of it, and a warning sounds.
  - At the crash, the nearest mine snaps its chain and lunges at the hull. With none near, one darts in from a side, never from below, where the bet bar is. It touches the hull at 0.25 s; the blast's big flash and the boom come at 0.35 s.
- **To redo a piece:** replace its raw file, rerun the script, and check the numbers it prints against `styles-mines.blade.php`.

## How to use them

- Each prompt is complete: copy it as it is. Attach the file it names as the style reference.
- Deliver the highest-resolution PNG you can get, named as below, in `storage/app/art/deep-dive/`. I cut out, align, resize and pack them.
- The two mines in a sheet must match exactly except for the light. If they don't, generate it again or send several takes.
- Prompts 1, 2, 5 and 6 are for the Jackpot Reef skin; prompts 3, 4, 7 and 8 are for the Gothic Nightmare skin.
- The blast sheets (5 to 8) must keep the same centre point and scale in every frame, and the b sheet must match its a sheet. If frames come out off-centre or a different size, send several takes and I'll pick the frames.

---

**1. Jackpot Reef mine, calm and armed** → `mine-jackpot.png` · 2:1 · attach `public/images/deep-dive/sub-jackpot.webp`
> Glossy, polished 2D cartoon game art for a premium mobile casino game, in the same style as the attached golden submarine: smooth rounded shapes, soft airbrushed 3D-like shading, bright specular highlights, neat round rivets, rich saturated colours, crisp clean edges. A sprite sheet of one cartoon naval sea mine drawn twice, side by side, at the same size and in the same pose: a chubby round sphere of glossy charcoal-black iron, a riveted polished-brass band around its middle, seven or eight short stubby contact horns with shiny brass caps spread evenly over its surface, a small round red glass warning lamp on top, and a small brass mooring ring at the very bottom centre. Seen straight from the front, slightly from above. Left: dormant, the lamp a dark unlit red. Right: exactly the same mine, armed: the lamp lit bright red and the horn caps glowing hot orange-red. Nothing else changes between the two. A wide gap between them, no grid lines. Family-friendly: no skull, no face. Isolated on a perfectly flat solid magenta background (#FF00FF): no gradient, no texture, no shadow on the background, no other objects. Any glow stays inside the mine's outline, with no halo or light spill on the background. Keep a clear margin all round. No text, no letters, no numbers, no watermark, no UI, no border.

**2. Jackpot Reef mooring chain** → `mine-chain-jackpot.png` · 9:16 · attach prompt 1's result
> Glossy, polished 2D cartoon game art in the same style as the attached sea mine. A single straight anchor chain hanging perfectly vertically down the centre of the image, from the very top edge to the very bottom edge: about ten oval links alternating face-on and edge-on, glossy charcoal-black iron with warm brass highlights to match the mine. Every link is the same size and evenly spaced. The chain runs off both the top and the bottom edge so it can be repeated end to end. Isolated on a perfectly flat solid magenta background (#FF00FF): no gradient, no texture, no shadow, nothing else. No text, no letters, no watermark, no UI, no border.

**3. Gothic Nightmare mine, dormant and armed** → `mine-gothic.png` · 2:1 · attach `public/images/deep-dive/sub-gothic.png`
> Hand-drawn gothic storybook illustration in the same style as the attached striped submarine: scratchy hand-inked black linework with cross-hatching, a desaturated palette of bone white, ash grey, dusty violet and rusty iron, crooked whimsical shapes. A sprite sheet of one old sea mine drawn twice, side by side, at the same size and in the same pose: a lopsided, slightly squashed sphere of dark rusty iron covered in mismatched riveted patches held on with crude stitches, a band of black and bone-white stripes around its middle, crooked contact horns of different lengths sticking out all round (a couple curling at the tip), a small caged lantern on top, and a rusty mooring ring at the very bottom centre. Seen straight from the front, slightly from above. Left: dormant, the lantern glass dull and dark. Right: exactly the same mine, armed: the lantern blazing a sickly yellow-green, the horn tips glowing the same green, and thin green light leaking through the seams between the patches. Nothing else changes between the two. A wide gap between them, no grid lines. Spooky but playful, family-friendly: no skull, no face. Isolated on a perfectly flat solid magenta background (#FF00FF): no gradient, no texture, no shadow on the background, no other objects. Any glow stays inside the mine's outline, with no halo or light spill on the background. Keep a clear margin all round. No text, no letters, no numbers, no watermark, no UI, no border.

**4. Gothic Nightmare mooring chain** → `mine-chain-gothic.png` · 9:16 · attach prompt 3's result
> Hand-drawn gothic storybook illustration in the same style as the attached sea mine: scratchy hand-inked black linework with cross-hatching. A single anchor chain hanging straight down the centre of the image, from the very top edge to the very bottom edge: about ten hand-forged links of rusty black iron alternating face-on and edge-on, slightly irregular but all about the same size and evenly spaced. The chain runs off both the top and the bottom edge so it can be repeated end to end. Isolated on a perfectly flat solid magenta background (#FF00FF): no gradient, no texture, no shadow, nothing else. No text, no letters, no watermark, no UI, no border.

## The mine's blast

How the hit plays:
1. The armed mine darts in from a random side in about half a second, its light blinking fast.
2. Where it touches the hull, its own blast plays (prompts 5 to 8). The blast's flash covers the sub.
3. Under that flash, the sub's existing explosion sprite jumps to its torn stage. On Jackpot Reef that is the gas bubble round the torn hull with the coins; on Gothic Nightmare it is the hull torn in two. The cracking frames, which told the old implosion story, are skipped.
4. The screen flash, shake and shockwave are timed to the blast's big flash.

Each blast is 12 frames, delivered as two 3×2 sheets of 6 (a and b). The blast must spread evenly in all directions from the centre of each cell, so it fits a mine coming from any side.

- **Jackpot Reef's blast comes on black.** It is all light, so the build turns the black into transparency. The game then draws it normally: no blending, which keeps kiosks smooth. That is why nothing in it may be dark.
- **Gothic Nightmare's blast comes on magenta.** Its black ink lines would vanish on black. Its glows are drawn as flat inked shapes instead.

**5. Jackpot Reef blast, part a** → `mine-blast-jackpot-a.png` · 3:2 · attach prompt 1's result
> Glossy, polished 2D cartoon visual effect for a premium mobile casino game, matching the attached sea mine. A sprite sheet of 6 frames in a 3-column × 2-row grid, read left to right and top to bottom, showing an underwater sea-mine explosion from its very first instant. The blast starts from exactly the same point in every frame, the centre of its cell, and spreads evenly in all directions. In order: 1. a tiny white-hot spark with a few short spark lines; 2. a small star-shaped white and yellow flash; 3. a big round white-hot flash bursting outward with spiky golden rays, filling most of the cell; 4. a golden-orange fireball inside a round, glassy, expanding gas bubble, with a thin bright shockwave ring around it; 5. the gas bubble at its biggest, glowing gold inside, the shockwave ring wider and fainter, hot glowing brass shards and horn caps flying outward in every direction; 6. the bubble starting to wobble and shrink, its glow cooling to orange, the shards further out. Each frame is centred in an equal invisible cell with generous spacing and no grid lines. The biggest frames fill most of the cell but never touch its edges. Everything in the blast is light or bright: no black smoke, no dark debris. On a perfectly flat pure black background (#000000), nothing else. No text, no letters, no watermark, no UI, no border.

**6. Jackpot Reef blast, part b** → `mine-blast-jackpot-b.png` · 3:2 · attach prompt 5's result
> Glossy, polished 2D cartoon visual effect for a premium mobile casino game: the second half of the attached underwater sea-mine explosion, in the same style, at the same scale and with the same centre point. A sprite sheet of 6 frames in a 3-column × 2-row grid, read left to right and top to bottom. In order: 1. the gas bubble collapsing inward into a small, tight, bright knot with a second, smaller flash; 2. the knot bursting into a big round cloud of white foam and hundreds of small turquoise-white bubbles, with a few glowing gold embers; 3. the foam rising upward from the centre as a column of bubbles, the embers fading; 4. the bubble column thinner and higher, the foam breaking up; 5. a few last bubbles and foam wisps rising; 6. only a handful of tiny bubbles, nearly gone. Each frame is centred in an equal invisible cell with generous spacing and no grid lines. Nothing touches the cell edges. Everything in the blast is light or bright: no black smoke, no dark debris. On a perfectly flat pure black background (#000000), nothing else. No text, no letters, no watermark, no UI, no border.

**7. Gothic Nightmare blast, part a** → `mine-blast-gothic-a.png` · 3:2 · attach prompt 3's result and `public/images/deep-dive/sub-explosion.webp`
> Hand-drawn gothic storybook visual effect in the same style as the attached sea mine and explosion: scratchy hand-inked black linework with cross-hatching. Every glow is drawn as flat, hard-edged inked shapes in two or three tones, with no soft airbrushed halo. A sprite sheet of 6 frames in a 3-column × 2-row grid, read left to right and top to bottom, showing an underwater sea-mine explosion from its very first instant. The blast starts from exactly the same point in every frame, the centre of its cell, and spreads evenly in all directions. In order: 1. a tiny sickly yellow-green spark with a few jagged spark lines; 2. a small jagged star-shaped yellow-green flash; 3. a big jagged yellow-green flash bursting outward with crooked spiky rays, filling most of the cell; 4. a sickly green and bone-white fireball inside a round, ink-outlined, expanding gas bubble, with a crooked shockwave ring around it; 5. the bubble at its biggest, the ring wider and broken, rusty iron shards, bent horns and stitched patches flying outward in every direction; 6. the bubble wobbling and shrinking, its glow fading to a dull green, the shards further out. Each frame is centred in an equal invisible cell with generous spacing and no grid lines. The biggest frames fill most of the cell but never touch its edges. Spooky but playful, family-friendly. Isolated on a perfectly flat solid magenta background (#FF00FF): no gradient, no texture, no other objects. No text, no letters, no watermark, no UI, no border.

**8. Gothic Nightmare blast, part b** → `mine-blast-gothic-b.png` · 3:2 · attach prompt 7's result
> Hand-drawn gothic storybook visual effect: the second half of the attached underwater sea-mine explosion, in the same style, at the same scale and with the same centre point. Scratchy hand-inked black linework with cross-hatching; every glow is drawn as flat, hard-edged inked shapes, with no soft airbrushed halo. A sprite sheet of 6 frames in a 3-column × 2-row grid, read left to right and top to bottom. In order: 1. the gas bubble collapsing inward into a small, tight knot with a second, smaller yellow-green flash; 2. the knot bursting into a cloud of ink-black cross-hatched smoke and bone-white bubbles; 3. the smoke and bubbles rising upward from the centre as a crooked column; 4. the column thinner and higher, curling into spiral wisps; 5. a few last bubbles and spiral wisps rising; 6. only a few tiny bubbles, nearly gone. Each frame is centred in an equal invisible cell with generous spacing and no grid lines. Nothing touches the cell edges. Spooky but playful, family-friendly. Isolated on a perfectly flat solid magenta background (#FF00FF): no gradient, no texture, no other objects. No text, no letters, no watermark, no UI, no border.

**Not generated (done in code):**
- the mine's halo and blinking light;
- the drifting and swaying;
- the chain's length;
- the near misses;
- the dart in;
- the screen flash, shake and shockwave;
- switching the sub's own explosion sprite to its torn stage under the blast's flash.

The sound of the hit: Jackpot Reef's crash sound needs a new take, because the old one is the hull groaning. See [docs/audio/deep-dive-prompts.md](../audio/deep-dive-prompts.md). Gothic Nightmare's crash sound already opens with a clang and a boom, so it stays.

## The logo

Status (2026-12-12): **not generated yet.** Between rounds the game shows its name over the scene, above the countdown. Until these logos arrive, it shows the name in letters, coloured for each skin (`styles-skins.blade.php`). Lucky Duck already shows its logo there.

- One logo per skin, so each matches its look. Deliver them as `logo-jackpot.png` and `logo-gothic.png` in `storage/app/art/deep-dive/`.
- When they arrive: I cut them out and build `public/images/deep-dive/logo-{skin}.webp`. Then `logo` in `resources/views/crash/scenes/dive/scene.php` changes from one picture to one per skin.
- The logo sits over the moving scene, at 84 to 230 px tall. It must read at the small size: big simple letters and a thick outline, with no fine detail inside the letters.

**9. Jackpot Reef logo** → `logo-jackpot.png` · 2:1 · attach `public/images/deep-dive/sub-jackpot.webp`
> A game logo reading exactly "DEEP DIVE" (check the spelling) for a premium mobile casino game, in the same glossy, polished 2D cartoon style as the attached golden submarine: smooth rounded shapes, soft airbrushed 3D-like shading, bright specular highlights. Chunky, rounded, bold letters on one line, glossy polished gold with a thick deep-navy outline, a white shine along the top of each letter and a soft inner shadow at the bottom. The letters sit on a gentle downward curve, as if diving. A few round turquoise bubbles rise from the "V", and a small gold coin glints on the dot of a sparkle near the first "D". No submarine, no characters, no background scene. Isolated on a perfectly flat solid magenta background (#FF00FF): no gradient, no texture, no shadow on the background, no other objects. Any glow stays inside the letters' outline, with no halo or light spill on the background. Keep a clear margin all round. No other text, no watermark, no UI, no border.

**10. Gothic Nightmare logo** → `logo-gothic.png` · 2:1 · attach `public/images/deep-dive/sub-gothic.png`
> A game logo reading exactly "DEEP DIVE" (check the spelling) in the same hand-drawn gothic storybook style as the attached striped submarine: scratchy hand-inked black linework with cross-hatching, a desaturated palette of bone white, ash grey, dusty violet and rusty iron. Tall, crooked, whimsical letters on one line, slightly uneven in height, bone white with thick black ink outlines and cross-hatched shading, a thin band of black and bone-white stripes running through the middle of each letter. The letters sit on a gentle downward curve, as if diving. A few ink-outlined bubbles rise from the "V", and a small curl of seaweed hooks over the last "E". Spooky but playful, family-friendly: no skull, no face. No submarine, no characters, no background scene. Isolated on a perfectly flat solid magenta background (#FF00FF): no gradient, no texture, no shadow on the background, no other objects. Keep a clear margin all round. No other text, no watermark, no UI, no border.
