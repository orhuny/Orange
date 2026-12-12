# Tutti Frutti: the big-win reveal (art prompts, round 3)

Audience: whoever generates the art for Tutti Frutti. Each prompt is complete once you paste in the girl's lines from the table.

**Status (2026-12-12): delivered and in the game.** All 10 are in `round3/`. Redo before launch:
- **Celeste:** her chest came out as a blurred smear, in a skin tone that doesn't match her arms, with a scrap of pink dress left at her armpit.
- **Jade (better):** her stars are small, and her chest is waxy and has no detail next to the rest of her.
A replaced file goes live with `python -I scripts/art/process-tutti-frutti.py --only-girls` (about 5 minutes).

## The feature

On a big win (BIG WIN and up: 15× the bet or more), both girls flash the player instead of dancing. Each girl pulls the top of her dress down to her waist and celebrates topless. Two large glittering **star pasties** in her colour cover her nipples. The image file itself is covered; the game never draws the stars over bare skin. A stray or extracted PNG is therefore never explicit.

- **New file per girl:** `char-{girl}-reveal.png`, 10 images in all. Put them in `C:\Git\Orange\storage\app\art\tutti-frutti\round3\`.
- **The game shows it:** on a big win, as a surprise during her dance (see "How the game uses it"). A girl without a reveal pose keeps dancing.
- **18+ switch:** the reveal is behind the operator setting `adult_content`, off by default. Operators and markets that won't list a game with nudity keep the dressed game.

## Rules (read before generating)

1. **Mainstream image tools will refuse this.** ChatGPT image, Gemini, Midjourney and Firefly block toplessness, even with pasties. Use a generator whose terms allow adult artistic nudity. The easiest is a local Stable Diffusion XL or Flux setup (ComfyUI, Forge or Automatic1111). Don't try to word around a tool's filter.
2. **Best route: inpaint over her dance pose.** Open `char-{girl}-dance.png` from round 2 (round 1 for Bella and Marina). Mask her torso from the collarbones to the waist, both arms and the dress, then inpaint with the prompt below at a denoise of about 0.6–0.75. Her face, hair, finish, scale and feet then stay exactly as they are, so she doesn't jump when the pose changes. If the arms won't change at that strength, raise it or mask less.
3. **Or generate from scratch** with a tool that takes reference images. Attach `char-{girl}-idle.png` and `sym-a-peach.png`, as in round 2, and use the full prompt.
4. **Covered, always.** The stars must be fully opaque, solidly on the skin, and large enough to hide each nipple and areola with a margin. No nipple shape may show through or past a star. Reject any image where a star slips, is see-through, or is missing.
5. **Adults only.** Every girl is a woman in her late twenties or early thirties with a mature, womanly figure. Reject any result that looks young.
6. **Same as before:** the full figure from head to toe, with her feet at the same height as in her other poses. She faces left (Marina faces right). No text, no logos, no effects around her: the game adds the sparkle. Transparent PNG.

---

## The girls' lines

Paste the girl's lines over `{HER}` and `{STARS}`.

| File | {HER} | {STARS} |
|---|---|---|
| `char-bella-reveal.png` | `identical face, emerald-green eyes, coral-red lips, sleek jet-black high ponytail with the hot-pink hibiscus, white cat-eye sunglasses on her head, gold hoop earrings, sun-kissed bronze skin, gold sandals and gold bangles, the same cocktail in her left hand; the halter of her hot-pink satin mini dress is untied and its top folded down to her gold belt, the skirt with its side slit still on` | `hot-pink` |
| `char-marina-reveal.png` | `identical face, sapphire-blue eyes, freckles, berry-red lips, long copper-red waves over one shoulder, dangling gold-and-turquoise earrings, white sandals with gold buckles, gold cuff and gold anklet, the same gold cocktail shaker in her left hand; her turquoise satin one-shoulder ruched mini dress has slipped down to her waist, the skirt still on` | `turquoise` |
| `char-aurora-reveal.png` | `identical face, hazel-green eyes, peach-coral lips, long strawberry-blonde waves with the gold peach-shaped clip, rose-gold hoop earrings, peaches-and-cream skin, rose-gold sandals and anklet, the same peach bellini in her left hand; the puffed off-the-shoulder top of her coral-peach satin mini dress is pulled down to her waist, the skirt still on` | `coral-peach` |
| `char-stella-reveal.png` | `identical face, sky-blue eyes, red lips, platinum-blonde vintage waves, gold star earrings, the same oversized white sun hat with its yellow ribbon, gold platform sandals, the same pineapple cocktail in her left hand; the ruffled top of her sunshine-yellow off-the-shoulder mini dress is pulled down to its gold belt, the skirt still on` | `sunshine-yellow` |
| `char-rosa-reveal.png` | `identical face, warm brown eyes, ruby-red lips, honey-caramel balayage waves with the red rose behind her ear, gold drop earrings, golden tanned skin, red sandals and gold bracelets, the same pomegranate spritz in her left hand; the halter of her ruby-red sequin mini dress is untied and its top folded down to her waist, the skirt still on` | `ruby-red` |
| `char-gemma-reveal.png` | `identical face, dark-brown eyes with winged liner, terracotta lips, the long black braid with its tiny gold beads, gold chandelier earrings, warm brown skin, gold sandals and gold bangles, the same mango cocktail in her left hand; the embroidered sweetheart top of her mango-orange satin mini dress is pulled down to her waist, the skirt still on` | `mango-orange` |
| `char-jade-reveal.png` | `identical face, dark almond eyes with winged liner, berry-pink lips, sleek long black hair with blunt bangs, the gold choker with its lime-green gem, porcelain skin, white patent sandals, the same lime mojito in her left hand; the corset-style top of her lime-green satin mini dress is unlaced and lowered to her waist, its thin straps off her shoulders, the skirt still on` | `lime-green` |
| `char-celeste-reveal.png` | `identical face, grey-blue eyes, nude-pink lips, the chestnut-brown chin-length bob with its cobalt silk headband, sapphire drop earrings, olive skin, silver sandals, the same blueberry cocktail in her left hand; her cobalt-blue satin wrap mini dress is untied and its top slipped off her shoulders to her waist, the wrap skirt with its slit still on` | `cobalt-blue` |
| `char-luna-reveal.png` | `identical face, dark eyes with violet eyeshadow, plum lips, the big natural afro of glossy curls, large gold hoop earrings, deep brown skin, gold sandals and gold arm cuff, the same violet cocktail in her left hand; the top of her long-sleeved violet sequin mini dress is peeled down to her waist with her arms out of the sleeves, the skirt still on` | `violet` |
| `char-perla-reveal.png` | `identical face, soft grey eyes, rose-pink lips, rose-gold hair in its sleek high bun, pearl earrings and the pearl necklace, fair rosy skin, pearl-strapped sandals, the same lychee martini in her left hand; her pearl-white cowl-neck satin mini dress has slipped off her shoulders down to her waist, the skirt with its rose trim still on` | `iridescent pearl-white` |

**Marina only:** she faces the right of the image. In both prompts below, change "toward the left" to "toward the right".

---

## The full prompt (from scratch) · attach char-{girl}-idle and sym-a-peach

```text
The same adult woman as in the first attached image, in her late twenties or early thirties with a mature, womanly hourglass figure: {HER}. New pose: she celebrates a huge win with a cheeky burlesque flash: she has playfully pulled the top of her dress down to her waist and throws her arms up in triumph, her drink raised high in her left hand without spilling, her right arm flung up and out, hips swung to one side, laughing with delight and her head tilted back, her hair flying. She is topless above the waist except for two large five-pointed star pasties of glittering {STARS} sequins edged in polished gold, one on each breast, each star fully opaque and firmly in place, completely covering her nipple and areola with a generous margin; no nipple or areola is visible anywhere. Glamorous cabaret pin-up, cheeky, joyful and celebratory, sexy but not explicit. Draw no sparkles, hearts or effects around her: the game adds them. The full figure from head to toe, three-quarter view turned toward the left, feet at the same height and the head and body the same size in the frame as in the first attached image. Match the finish of the second attached image. Premium AAA slot game art, high-end stylised 3D character render, crisp and clean like a premium mobile-game heroine: glossy satin, glittering sequins, polished gold jewellery, smooth skin with a soft healthy glow, saturated colours, crisp specular highlights, bright clean summer sunlight from the upper left, a soft turquoise rim light from the right, tack-sharp edges, no blur, no depth of field, high detail. No text, no logos, no outline, no cast shadow, no floor, no frame. On a transparent background, exported as a PNG with transparency. The whole figure, including anything she raises, is in frame with a clear margin.
```

**Negative prompt (SDXL / Flux):**

```text
visible nipples, visible areola, nipple outline, see-through pasties, transparent stars, missing pasty, uncovered breast, nudity below the waist, underwear, explicit, sexual act, young-looking, teen, childlike face, petite childlike body, extra fingers, extra limbs, deformed hands, blurry, depth of field, text, watermark, logo, frame, floor, cast shadow
```

## The inpainting prompt (over her dance pose)

Mask her torso, arms and dress top, as in rule 2.

```text
The same adult woman, late twenties to early thirties, mature womanly figure, {HER}. She has playfully pulled the top of her dress down to her waist and celebrates topless above the waist, except for two large five-pointed star pasties of glittering {STARS} sequins edged in polished gold, one on each breast, fully opaque and firmly in place, completely covering each nipple and areola with a generous margin. Arms raised in triumph, her drink held high in her left hand. Cheeky burlesque cabaret glamour, joyful, sexy but not explicit. Premium stylised 3D slot game character render matching the rest of the image exactly: same skin tone and glow, glossy satin, glittering sequins, crisp specular highlights, bright summer light from the upper left, soft turquoise rim light from the right, tack-sharp, no blur.
```

Use the same negative prompt.

---

## How the game uses it

- **Build:** `process-tutti-frutti.py` takes each girl's `reveal` from `round3/` when it is there, measured like her other poses (feet, centre). A girl without one keeps dancing.
- **The switch:** the operator config key `adult_content` (`1`, `true` or `yes`; off by default). Orange's `/play-api/session` reports it, its host page passes it to the game in `player_info.adult_content`, and only then does the game load the reveal poses. An operator hosting the game itself sends `adult_content: true` in its own `player_info` (docs/operator-integration.md).
- **The surprise:** nothing in the game announces it: not the rules, the picker or the lobby. On a big win both girls start to dance; about a second in, in a flash of sparkle and twinkles, her girl drops her top, then her friend a beat later. The big win dims the screen, so the kit copies each girl into its overlay where she stands, under the rays and the plaque, bright against the dark (`spotlight()` in `slot-kit-riviera.js`). When the overlay closes they finish in their reveal and go back to idle.
- **Not built, on purpose:** no teasers, near-miss strips, unlock meters or "win big to see more". Hooks that dangle the reveal to keep people spinning are what regulators treat as encouraging extended play.
