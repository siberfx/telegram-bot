<?php

declare(strict_types=1);

namespace Siberfx\TelegramBot\Events;

use Siberfx\TelegramBot\TelegramBot;
use Throwable;

/**
 * Dispatched when handling an update threw, also when the webhook swallowed
 * the exception. Listen to it to alert (Slack, mail, Sentry...).
 */
final readonly class UpdateFailed
{
    /** @param array<string, mixed> $update */
    public function __construct(
        public TelegramBot $bot,
        public array $update,
        public Throwable $exception,
    ) {}
}
