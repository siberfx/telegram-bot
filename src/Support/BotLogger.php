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

    private ?LoggerInterface $auditChannel = null;

    /**
     * @param  array<string, mixed>  $options  The "logging" config
     * @param  array<string, mixed>  $audit  The "audit" config
     */
    public function __construct(
        private readonly Container $container,
        private readonly array $options = [],
        private readonly array $audit = [],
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

    /**
     * Audit trail of what the bot did, on whose behalf: one entry per outgoing
     * request with the method, target chat, initiating user and outcome.
     *
     * @param  array<string, mixed>  $context
     */
    public function audit(string $method, mixed $result, ?Throwable $error, array $context): void
    {
        if (! ($this->audit['enabled'] ?? false)) {
            return;
        }

        $context = ['action' => $method, 'ok' => $error === null] + $context + [
            'message_id' => is_array($result) ? ($result['message_id'] ?? null) : null,
            'error_code' => $error instanceof TelegramApiException ? $error->errorCode : null,
            'at' => now()->toIso8601String(),
        ];

        $this->auditChannel ??= $this->container->make('log')->channel($this->audit['channel'] ?? null);
        $this->auditChannel->info('Telegram bot action', array_filter($context, static fn (mixed $v): bool => $v !== null));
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
