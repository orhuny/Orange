<?php

declare(strict_types=1);

namespace App\Domain\Assistant\Tools;

use App\Models\User;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The assistant's lookups, and the one place they are run: a lookup the user's permissions
 * don't cover is refused here, whatever Claude asks for.
 */
final class ToolBox
{
    /** In the order Claude is shown them (fixed, so the request prefix stays cacheable). */
    private const TOOLS = [
        FinancialTotals::class,
        BetTotals::class,
        WalletTotals::class,
        GameSettings::class,
        OperatorList::class,
        AuditTotals::class,
    ];

    /** @var array<string, Tool> */
    private array $tools = [];

    public function __construct(Container $container)
    {
        foreach (self::TOOLS as $class) {
            $tool = $container->make($class);
            $this->tools[$tool->name()] = $tool;
        }
    }

    /** @return list<array<string, mixed>> every tool, as the API takes them */
    public function definitions(): array
    {
        return array_values(array_map(fn (Tool $tool): array => $tool->definition(), $this->tools));
    }

    public function find(string $name): ?Tool
    {
        return $this->tools[$name] ?? null;
    }

    /** @return list<string> the names of the lookups this user may run */
    public function allowedFor(User $user): array
    {
        return array_keys(array_filter($this->tools, fn (Tool $tool): bool => $user->can($tool->permission())));
    }

    /**
     * Runs one lookup for the user.
     *
     * @param  array<string, mixed>  $input
     * @return array{content: string, is_error: bool}
     */
    public function run(string $name, array $input, User $user): array
    {
        $tool = $this->find($name);
        if ($tool === null) {
            return self::error("There is no lookup called {$name}.");
        }
        if (! $user->can($tool->permission())) {
            return self::error("This user's role doesn't allow {$name} (it needs the {$tool->permission()} permission). Tell them to ask an admin if they need it.");
        }

        try {
            $result = $tool->run($input, $user);
        } catch (ToolError $e) {
            return self::error($e->getMessage());
        } catch (Throwable $e) {
            Log::error('assistant.tool.failed', ['tool' => $name, 'input' => $input, 'error' => $e->getMessage()]);

            return self::error('The lookup failed on the server. Tell the user it could not be answered right now.');
        }

        return ['content' => (string) json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION), 'is_error' => false];
    }

    /** @return array{content: string, is_error: bool} */
    private static function error(string $message): array
    {
        return ['content' => $message, 'is_error' => true];
    }
}
