<?php

declare(strict_types=1);

namespace Siberfx\TelegramBot\Console;

use Illuminate\Console\Command;
use Siberfx\TelegramBot\BotManager;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Erase stored data, e.g. to honour a GDPR erasure request:
 *
 *     php artisan telegram-bot:storage:flush --user=123456 --chat=123456
 */
#[AsCommand(name: 'telegram-bot:storage:flush')]
final class StorageFlushCommand extends Command
{
    protected $signature = 'telegram-bot:storage:flush
        {--bot= : The bot (defaults to the default bot)}
        {--user=* : User ids whose user storage and conversations are erased}
        {--chat=* : Chat ids whose chat storage is erased}
        {--bot-storage : Also erase the bot-wide storage}';

    protected $description = 'Erase the user, chat or bot storage of a Telegram bot';

    public function handle(BotManager $manager): int
    {
        $name = (string) ($this->option('bot') ?: $manager->getDefaultBot());

        if (! $manager->has($name)) {
            $this->components->error("Telegram bot [{$name}] is not configured.");

            return self::FAILURE;
        }

        /** @var list<string> $users */
        $users = (array) $this->option('user');
        /** @var list<string> $chats */
        $chats = (array) $this->option('chat');

        if ($users === [] && $chats === [] && ! $this->option('bot-storage')) {
            $this->components->error('Pass at least one of --user, --chat or --bot-storage.');

            return self::INVALID;
        }

        $bot = $manager->bot($name);

        foreach ($users as $user) {
            $bot->userStorage($user)->flush();
            $bot->stopConversation($user, $user);
            $this->components->task("User storage [{$user}]");
        }

        foreach ($chats as $chat) {
            $bot->chatStorage($chat)->flush();
            $this->components->task("Chat storage [{$chat}]");
        }

        if ($this->option('bot-storage')) {
            $bot->botStorage()->flush();
            $this->components->task('Bot storage');
        }

        return self::SUCCESS;
    }
}
