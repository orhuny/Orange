<?php

namespace App\Providers;

use App\Domain\Assistant\AssistantModel;
use App\Domain\Assistant\ClaudeAssistantModel;
use App\Domain\Assistant\Models\AssistantReport;
use App\Domain\Assistant\Provider;
use App\Domain\Audit\Listeners\AuditObserver;
use App\Domain\Audit\Listeners\RecordSignIns;
use App\Domain\Audit\Services\AuditTrail;
use App\Domain\Game\Engines\Contracts\GameEngine;
use App\Domain\Game\Engines\Crash\CrashEngine;
use App\Domain\Game\Engines\EngineRegistry;
use App\Domain\Game\Events\BetPlaced;
use App\Domain\Game\Events\BetSettled;
use App\Domain\Game\Events\CashoutCompleted;
use App\Domain\Game\Events\MultiplierTick;
use App\Domain\Game\Events\RoundCrashed;
use App\Domain\Game\Events\RoundSettled;
use App\Domain\Game\Listeners\AutoCashoutOnTick;
use App\Domain\Game\Listeners\PublishLiveBets;
use App\Domain\Game\Models\Game;
use App\Domain\Game\Models\GameCategory;
use App\Domain\Game\Models\GameLimit;
use App\Domain\Game\Models\OperatorGame;
use App\Domain\Game\Models\OperatorGameLimit;
use App\Domain\Game\Services\LiveBets;
use App\Domain\Game\Services\MultiplierCalculator;
use App\Domain\Operator\Models\Operator;
use App\Domain\Operator\Models\OperatorApiKey;
use App\Domain\ProvablyFair\Models\RngSeed;
use App\Domain\Wallet\Listeners\WebhookOnGameEvents;
use App\Domain\Wallet\Models\Webhook;
use App\Models\User;
use App\Support\AccessControl;
use App\Support\PlayerLanguage;
use Filament\Actions\Exports\Models\Export;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Translation\Translator;
use Spatie\Permission\Models\Role;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(
            MultiplierCalculator::class,
            fn () => MultiplierCalculator::default(),
        );

        // One instance, so the auto-cashouts of a tick batch into one round.bets message.
        $this->app->singleton(LiveBets::class);

        $this->app->singleton(EngineRegistry::class, function (Application $app): EngineRegistry {
            // Crash as a literal fallback, so a config cache built before config/games.php
            // existed can't stop the live game.
            /** @var array<string, class-string<GameEngine>> $engines */
            $engines = (array) config('games.engines', ['crash' => CrashEngine::class]);

            return new EngineRegistry($app, $engines);
        });

        // The admin assistant's replies come from Claude, served by Anthropic or OpenRouter
        // (tests swap in a fake).
        $this->app->bind(AssistantModel::class, fn (): AssistantModel => new ClaudeAssistantModel(Provider::current()));
    }

    public function boot(): void
    {
        // Behind Cloudflare the app itself is reached over plain http, so
        // asset()/@vite would emit http:// URLs that browsers block on the
        // https page. An https APP_URL means every generated URL is https.
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        Factory::guessFactoryNamesUsing(function (string $modelName): string {
            $shortName = class_basename($modelName);

            return "Database\\Factories\\{$shortName}Factory";
        });

        // The players' languages: each area of words (lang/ui/{area}/{code}.json, keyed by the
        // English text) answers __() in Blade and in the game themes. See PlayerLanguage.
        $this->callAfterResolving('translator', function (Translator $translator): void {
            foreach (PlayerLanguage::areas() as $area) {
                $translator->addJsonPath(lang_path("ui/{$area}"));
            }
        });

        Event::listen(MultiplierTick::class, AutoCashoutOnTick::class);

        Event::listen(BetPlaced::class, [WebhookOnGameEvents::class, 'onBetPlaced']);
        Event::listen(CashoutCompleted::class, [WebhookOnGameEvents::class, 'onCashoutCompleted']);
        Event::listen(RoundCrashed::class, [WebhookOnGameEvents::class, 'onRoundCrashed']);
        Event::listen(RoundSettled::class, [WebhookOnGameEvents::class, 'onRoundSettled']);
        Event::listen(BetSettled::class, [WebhookOnGameEvents::class, 'onBetSettled']);

        Event::listen(BetPlaced::class, [PublishLiveBets::class, 'onBetPlaced']);
        Event::listen(CashoutCompleted::class, [PublishLiveBets::class, 'onCashoutCompleted']);

        // The one admin-panel permission check (spatie's own gate hook is disabled in
        // config/permission.php). Order matters: operator users can never exceed the
        // operator permission set whatever role they hold; Super Admins pass
        // everything; everyone else needs the permission through a role.
        Gate::before(function (User $user, string $ability): ?bool {
            if (! array_key_exists($ability, AccessControl::flat())) {
                return null;
            }
            if ($user->isOperatorUser() && ! in_array($ability, AccessControl::OPERATOR_PERMISSIONS, true)) {
                return false;
            }
            if (AccessControl::isSuperAdmin($user)) {
                return true;
            }

            return $user->checkPermissionTo($ability);
        });

        // The audit log: what panel users change (AuditObserver skips anything done without
        // a signed-in user, e.g. the crash loop revealing a seed), exports, and sign-ins.
        foreach ([Operator::class, OperatorApiKey::class, Game::class, GameLimit::class, OperatorGame::class, OperatorGameLimit::class,
            GameCategory::class, User::class, Role::class, RngSeed::class, Webhook::class, AssistantReport::class] as $audited) {
            $audited::observe(AuditObserver::class);
        }
        // An export is logged once, as it starts: its progress updates aren't panel actions.
        Export::created(function (Export $export): void {
            if (auth()->user() instanceof User) {
                app(AuditTrail::class)->record('exported', $export, [
                    'exporter' => class_basename((string) $export->getAttribute('exporter')),
                    'rows' => $export->getAttribute('total_rows'),
                ]);
            }
        });
        Event::listen(Login::class, [RecordSignIns::class, 'onLogin']);
        Event::listen(Logout::class, [RecordSignIns::class, 'onLogout']);
        Event::listen(Failed::class, [RecordSignIns::class, 'onFailed']);
    }
}
