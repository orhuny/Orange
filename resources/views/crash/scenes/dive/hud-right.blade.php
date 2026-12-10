<div class="gauge gauge-hull" title="{{ __('Hull integrity') }}" data-level="ok">
                    <div class="gauge-text">
                        <div class="gauge-label">{{ __('Hull') }}<span class="gauge-label-long"> {{ __('integrity') }}</span></div>
                        <div class="gauge-value"><span id="hullValue">100</span><small>%</small></div>
                        <div class="hull-bar"><div id="hullFill" class="hull-fill" style="width:100%"></div></div>
                    </div>
                    <svg width="38" height="44" viewBox="0 0 24 28" aria-hidden="true">
                        <defs><clipPath id="hullShieldClip"><path d="M12 2 3 5.5v7c0 6.2 3.9 10.9 9 13 5.1-2.1 9-6.8 9-13v-7L12 2z"/></clipPath></defs>
                        <path class="hull-shield-outline" d="M12 2 3 5.5v7c0 6.2 3.9 10.9 9 13 5.1-2.1 9-6.8 9-13v-7L12 2z"/>
                        <rect id="hullLevel" class="hull-shield-level" x="0" y="2" width="24" height="24" clip-path="url(#hullShieldClip)"/>
                        <path d="M8.5 13.5l2.5 2.5 4.5-5" fill="none" stroke="rgba(0,0,0,0.55)" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </div>
