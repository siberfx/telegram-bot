<?php

declare(strict_types=1);

namespace Siberfx\TelegramBot\Console;

use Illuminate\Console\Command;
use Siberfx\TelegramBot\BotManager;
use Symfony\Component\Console\Attribute\AsCommand;
use Throwable;

#[AsCommand(name: 'telegram-bot:failed')]
final class FailedCommand extends Command
{
    protected $signature = 'telegram-bot:failed
        {--bot= : The bot (defaults to the default bot)}
        {--retry= : Handle the failed update with this update_id again}
        {--flush : Forget all failed updates}';

    protected $description = 'List, retry or flush the updates a Telegram bot failed to handle';

    public function handle(BotManager $manager): int
    {
        $name = (string) ($this->option('bot') ?: $manager->getDefaultBot());

        if (! $manager->has($name)) {
            $this->components->error("Telegram bot [{$name}] is not configured.");

            return self::FAILURE;
        }

        $bot = $manager->bot($name);
        $failed = $bot->failedUpdates();

        if ($this->option('flush')) {
            $failed->flush();
            $this->components->info('Failed updates flushed.');

            return self::SUCCESS;
        }

        if ($this->option('retry') !== null) {
            $entry = $failed->find((int) $this->option('retry'));

            if ($entry === null) {
                $this->components->error("No failed update [{$this->option('retry')}].");

                return self::FAILURE;
            }

            try {
                $bot->handle($entry['update']);
            } catch (Throwable $e) {
                $this->components->error("Retry failed: {$e->getMessage()}");

                return self::FAILURE;
            }

            $failed->forget((int) $entry['update_id']);
            $this->components->info("Update [{$entry['update_id']}] handled.");

            return self::SUCCESS;
        }

        $entries = $failed->all();

        if ($entries === []) {
            $this->components->info('No failed updates.');

            return self::SUCCESS;
        }

        $this->table(
            ['update_id', 'failed_at', 'exception', 'message'],
            array_map(static fn (array $entry): array => [
                $entry['update_id'], $entry['failed_at'], $entry['exception'], $entry['message'],
            ], $entries),
        );

        return self::SUCCESS;
    }
}
