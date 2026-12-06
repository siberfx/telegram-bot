<?php

declare(strict_types=1);

namespace Siberfx\TelegramBot\Console;

use Illuminate\Console\Command;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Str;
use Siberfx\TelegramBot\BotManager;
use Siberfx\TelegramBot\Events\UpdateFailed;
use Symfony\Component\Console\Attribute\AsCommand;
use Throwable;

/**
 * Verify a bot is ready to serve traffic. Exits with 1 when a check fails,
 * so it can gate deployments or run from the scheduler:
 *
 *     Schedule::command('telegram-bot:health')->everyFiveMinutes();
 */
#[AsCommand(name: 'telegram-bot:health')]
final class HealthCommand extends Command
{
    protected $signature = 'telegram-bot:health
        {--bot= : Only check this bot (defaults to every configured bot)}';

    protected $description = 'Check the configuration, Telegram connectivity, cache and webhook of your bots';

    private int $failures = 0;

    private int $warnings = 0;

    public function handle(BotManager $manager): int
    {
        $names = $this->option('bot') ? [(string) $this->option('bot')] : $manager->names();

        foreach ($names as $name) {
            $this->components->info("Telegram bot [{$name}]");
            $this->checkBot($manager, $name);
        }

        if ($this->failures > 0) {
            $this->components->error("{$this->failures} check(s) failed, {$this->warnings} warning(s).");

            return self::FAILURE;
        }

        $this->components->info($this->warnings > 0 ? "Healthy with {$this->warnings} warning(s)." : 'All checks passed.');

        return self::SUCCESS;
    }

    private function checkBot(BotManager $manager, string $name): void
    {
        if (! $manager->has($name)) {
            $this->failed('Configuration', "Telegram bot [{$name}] is not configured.");

            return;
        }

        $config = $manager->config($name);

        try {
            $manager->token($config) !== ''
                ? $this->passed('Token', ($config['token'] ?? null) ? 'configured' : 'read from token_file')
                : $this->failed('Token', 'TELEGRAM_BOT_TOKEN (or token_file) is not set.');
        } catch (Throwable $e) {
            $this->failed('Token', $e->getMessage());
        }

        $routes = $config['routes'] ?? null;
        is_string($routes) && is_file($routes)
            ? $this->passed('Routes file', $routes)
            : $this->warned('Routes file', 'Not found, the bot has no handlers.');

        $bot = $manager->bot($name);

        try {
            $me = $bot->me();
            $this->passed('Telegram API (getMe)', '@'.($me['username'] ?? '?'));
        } catch (Throwable $e) {
            $this->failed('Telegram API (getMe)', $e->getMessage());
        }

        $this->checkCache($config);

        try {
            $info = $bot->webhookInfo();

            if (($info['url'] ?? '') === '') {
                $this->passed('Webhook', 'not set (long polling)');
            } elseif (isset($info['last_error_message']) && $info['last_error_message'] !== '') {
                $this->warned('Webhook', "{$info['url']}: last error \"{$info['last_error_message']}\"");
            } else {
                $this->passed('Webhook', "{$info['url']} (pending: ".($info['pending_update_count'] ?? 0).')');
            }
        } catch (Throwable $e) {
            $this->failed('Webhook', $e->getMessage());
        }

        if ($this->laravel->isProduction()) {
            $this->checkProduction($config);
        }
    }

    /** @param array<string, mixed> $config */
    private function checkCache(array $config): void
    {
        try {
            $cache = $this->laravel->make('cache')->store($config['cache']['store'] ?? null);
            $key = ($config['cache']['prefix'] ?? 'telegram-bot').':health:'.Str::random(8);
            $cache->put($key, 'ok', 10);
            $value = $cache->get($key);
            $cache->forget($key);

            $value === 'ok'
                ? $this->passed('Cache', (string) ($config['cache']['store'] ?? config('cache.default')))
                : $this->failed('Cache', 'Written value could not be read back.');
        } catch (Throwable $e) {
            $this->failed('Cache', $e->getMessage());
        }
    }

    /** @param array<string, mixed> $config */
    private function checkProduction(array $config): void
    {
        if (($config['token'] ?? null) && ! ($config['token_file'] ?? null) && $this->laravel->configurationIsCached()) {
            $this->warned('Token storage', 'The token is inside the config cache; consider token_file.');
        }

        if (($config['webhook']['enabled'] ?? true) && ! ($config['webhook_secret'] ?? null)) {
            $this->warned('Webhook secret', 'TELEGRAM_WEBHOOK_SECRET is not set, anyone can post updates.');
        }

        if ((int) ($config['webhook']['rate_limit'] ?? 0) <= 0) {
            $this->warned('Webhook rate limit', 'Disabled.');
        }

        if (($config['webhook']['swallow_exceptions'] ?? true)
            && ! $this->laravel->make(Dispatcher::class)->hasListeners(UpdateFailed::class)
            && ! ($config['logging']['channel'] ?? null)) {
            $this->warned('Error visibility', 'Exceptions are swallowed and nothing listens to UpdateFailed.');
        }

        if (! ($config['conversations']['encrypt'] ?? false)) {
            $this->warned('Conversations', 'Payloads are not encrypted.');
        }
    }

    private function passed(string $check, string $detail): void
    {
        $this->components->twoColumnDetail($check, "<fg=green>OK</> {$detail}");
    }

    private function warned(string $check, string $detail): void
    {
        $this->warnings++;
        $this->components->twoColumnDetail($check, "<fg=yellow>WARN</> {$detail}");
    }

    private function failed(string $check, string $detail): void
    {
        $this->failures++;
        $this->components->twoColumnDetail($check, "<fg=red>FAIL</> {$detail}");
    }
}
