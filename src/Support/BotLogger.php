<?php

declare(strict_types=1);

namespace Siberfx\TelegramBot\Support;

use Illuminate\Contracts\Container\Container;
use Psr\Log\LoggerInterface;
use Siberfx\TelegramBot\Exceptions\TelegramApiException;
use Throwable;

/**
 * Writes bot traffic to a dedicated log channel. Only metadata is logged
 * (ids, method names, durations, status), never message text, captions,
 * phone numbers or other user content.
 */
final class BotLogger
{
    private ?LoggerInterface $channel = null;

    /** @param array<string, mixed> $options */
    public function __construct(
        private readonly Container $container,
        private readonly array $options = [],
    ) {}

    public function enabled(string $type): bool
    {
        return ($this->options['channel'] ?? null) !== null && (bool) ($this->options[$type] ?? true);
    }

    /** @param array<string, mixed> $context */
    public function update(array $context): void
    {
        if ($this->enabled('updates')) {
            $this->log((string) ($this->options['level'] ?? 'info'), 'Telegram update received', $context);
        }
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public function request(string $method, float $durationMs, ?Throwable $error, array $context): void
    {
        if (! $this->enabled('requests')) {
            return;
        }

        $context = ['method' => $method, 'duration_ms' => round($durationMs, 1), 'ok' => $error === null] + $context;

        if ($error instanceof TelegramApiException) {
            $context['error_code'] = $error->errorCode;
            $context['description'] = $error->description;
        } elseif ($error !== null) {
            $context['error'] = $error::class;
        }

        $this->log($error === null ? (string) ($this->options['level'] ?? 'info') : 'warning', 'Telegram request sent', $context);
    }

    /** @param array<string, mixed> $context */
    public function error(Throwable $e, array $context): void
    {
        if ($this->enabled('errors')) {
            $this->log('error', 'Telegram update failed', ['exception' => $e::class, 'error' => $e->getMessage()] + $context);
        }
    }

    /** @param array<string, mixed> $context */
    private function log(string $level, string $message, array $context): void
    {
        $this->channel ??= $this->container->make('log')->channel((string) $this->options['channel']);
        $this->channel->log($level, $message, array_filter($context, static fn (mixed $v): bool => $v !== null));
    }
}
