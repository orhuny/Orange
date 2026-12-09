<?php

declare(strict_types=1);

/*
 * The catalogue description of each game (games.description), by game code: what GET /v1/games
 * returns to operators, and the lobby's teaser under a featured game's name. The teaser is the
 * opening sentences of the first paragraph, as many as fit in about 170 characters (always the
 * first), so the first sentence must work on its own. Operators may show the first paragraph alone.
 *
 * This is the starting copy only. The migration that added the column filled it in for games that
 * already existed, and the seeders use it for new ones; from then on the text is edited per game in
 * the admin panel (Games → the game → Description), which this file never overwrites.
 *
 * Rules for the copy:
 * - Write in the register of a game sheet: the theme first, then the grid and how it pays, then the
 *   features.
 * - No figure that a setting in the panel changes: RTP, max win, win chances, prices, limits. The
 *   lobby and the game show the live ones (from the game's settings), and a description can't follow
 *   a setting. The model's own facts (the grid, the free spins, a multiplier's range) are fine.
 * - Never claim certification or a licence.
 * - Write "where available" for an optional feature (ante, buy, two bets), because a game or a casino
 *   may switch it off.
 */

return [
    'crash' => "Take the controls of a deep-sea submarine and decide how deep you dare to go. When betting closes, the sub begins its descent and the multiplier climbs from 1.00× as it sinks into the abyss. The pressure builds with every metre, though, and the hull can give way at any moment. Cash out before it implodes to collect your stake multiplied by the depth you reached.\n\n"
        .'Set Auto Cash Out to bank a win at your chosen multiplier. The server settles it for you, even if your connection drops. Auto Bet plays a run of dives hands-free, and where available a second bet lets you play two strategies in the same round. Live bets show every cash-out as it happens. Every crash point is fixed before the round begins and can be verified afterwards with the provably fair seed system.',

    'lucky-duck' => "Lucky is a cocky mallard with a clover medallion and more nerve than sense. The higher he flies, the more your bet is worth. When betting closes he takes off over the marsh and the multiplier climbs from 1.00×. Somewhere in the reeds a scheming fox is lining up his blunderbuss. Cash out before the shot rings out to collect your stake multiplied by the height Lucky reached.\n\n"
        .'The marsh band plays louder with every metre Lucky climbs. Auto Cash Out banks a win at your chosen multiplier, settled by the server even if your connection drops. Auto Bet flies a series of rounds for you, and where available a second bet lets you play two strategies in the same flight. Every result is fixed before the round begins and is provably fair.',

    'dice' => "Dice is the purest test of nerve in the collection: pick a number, choose Under or Over, and roll. Every roll lands on a number from 0.00 to 99.99, and you set your own odds, from near-certain wins to long shots that pay many times the stake. The multiplier updates the moment you move the target, so you know exactly what a win pays before you roll.\n\n"
        .'Each roll is settled the moment you play, with no reels and no waiting. Every result is drawn from your own seed pair and can be verified independently once the seed is revealed.',

    'sugar-orchard' => "Welcome to Sugar Orchard, where the trees grow toffee and peppermint and the Queen Bee watches over every spin. This 6×5 video slot pays anywhere: 8 or more matching symbols anywhere on the grid win. The Tumble feature then clears the winners away and drops new symbols in for further wins from the same spin.\n\n"
        .'Four or more basket scatters award 10 free spins, and three more during the feature add 5 extra spins. In free spins, multiplier stars worth 2× to 100× drop onto the grid, and every star on screen is added together to multiply the spin’s total win. Where available, the Ante Bet makes free spins about 1.75 times as likely, and Buy Free Spins starts the feature at once.',

    'trident-of-poseidon' => "Descend beneath the waves to Poseidon’s sunken kingdom, where the god of the sea rules the tides with his trident. Trident of Poseidon is a 6×5 pays-anywhere video slot: 8 or more matching symbols anywhere on the grid win. The Tumble feature then keeps the wins coming as new symbols fall into place.\n\n"
        .'Pearl multipliers worth 2× to 100× can surface on any spin. When a tumbling sequence ends with a win, every pearl on screen is added together to multiply it. Four or more trident scatters open 15 free spins in the Abyss. There, pearls are worth up to 500× and feed the Tide, a multiplier that only rises and applies to every winning free spin until the feature ends. Three or more scatters during free spins award 5 more. Where available, the Ante Bet doubles the chance of free spins, and Buy Free Spins starts the feature at once.',

    'stones-of-the-titan' => "At the edge of the cosmos sits the Titan, a colossus of black obsidian with starlight burning through the cracks in his skin and a caged star atop his sceptre. Stones of the Titan is a 6×5 pays-anywhere video slot: 8 or more matching cosmic relics anywhere on the grid win. The Tumble feature then clears the way for new symbols to fall.\n\n"
        .'Meteor multipliers worth 2× to 100× can strike on any spin. When a tumbling sequence ends with a win, the meteors on screen are added together to multiply it. Four or more eclipse scatters award 15 free spins, where meteors reach 500× and feed the Eclipse. This multiplier grows with every winning free spin and never falls until the feature ends. Where available, the Ante Bet doubles the chance of free spins, Buy Free Spins starts the feature at once, and the Super Eclipse buy begins with the Eclipse already at ×10.',

    'tutti-frutti' => "Spend a summer afternoon on the Riviera with Tutti Frutti, a classic 5-reel, 3-row video slot with 20 fixed paylines and a basket of glossy tropical fruit. Before you play, pick your leading lady and her friend from a line-up of ten: one blows the kisses, the other cheers every win.\n\n"
        .'Kisses are wild on reels 2 to 5 and can carry ×2, ×3 or ×5 multipliers, which add together on a winning line. Three, four or five cocktail scatters pay up to 50× the bet and award 10, 12 or 15 free spins, where Amore takes centre stage. Every kiss that lands raises the Amore multiplier by 1, and Amore multiplies every line win until the feature ends. The peach, the top symbol, pays from just two in a row. Where available, Buy Free Spins starts the feature at once.',
];
