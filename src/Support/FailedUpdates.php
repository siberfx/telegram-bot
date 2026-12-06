<?php

declare(strict_types=1);

namespace Siberfx\TelegramBot\Support;

use Illuminate\Contracts\Cache\Repository as Cache;
use Throwable;

/**
 * The most recent updates whose handling failed, kept in the bot's cache so
 * they can be inspected and retried with `php artisan telegram-bot:failed`.
 */
final readonly class FailedUpdates
{
    public function __construct(
        private Cache $cache,
        private string $key,
        private int $keep = 50,
        private int $ttl = 604800,
    ) {}

    /** @param array<string, mixed> $update */
    public function record(array $update, Throwable $exception): void
    {
        if ($this->keep <= 0) {
            return;
        }

        $entries = $this->all();
        $entries[] = [
            'update_id' => $update['update_id'] ?? null,
            'exception' => $exception::class,
            'message' => mb_substr($exception->getMessage(), 0, 500),
            'failed_at' => now()->toIso8601String(),
            'update' => $update,
        ];

        $this->cache->put($this->key, array_slice($entries, -$this->keep), $this->ttl);
    }

    /** @return list<array{update_id: int|null, exception: string, message: string, failed_at: string, update: array<string, mixed>}> */
    public function all(): array
    {
        return array_values((array) $this->cache->get($this->key, []));
    }

    /** @return array{update_id: int|null, exception: string, message: string, failed_at: string, update: array<string, mixed>}|null */
    public function find(int $updateId): ?array
    {
        return array_find($this->all(), static fn (array $entry): bool => $entry['update_id'] === $updateId);
    }

    public function forget(int $updateId): void
    {
        $entries = array_values(array_filter($this->all(), static fn (array $entry): bool => $entry['update_id'] !== $updateId));

        $entries === [] ? $this->flush() : $this->cache->put($this->key, $entries, $this->ttl);
    }

    public function flush(): void
    {
        $this->cache->forget($this->key);
    }
}
