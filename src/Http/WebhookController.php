<?php

declare(strict_types=1);

namespace Siberfx\TelegramBot\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Siberfx\TelegramBot\BotManager;
use Siberfx\TelegramBot\Jobs\ProcessUpdate;
use Symfony\Component\HttpFoundation\IpUtils;
use Throwable;

final class WebhookController
{
    public function __invoke(Request $request, BotManager $manager, string $bot): JsonResponse
    {
        abort_unless($this->ipAllowed($request), 403);
        abort_unless($manager->has($bot), 404);

        abort_unless($this->secretValid($request, $manager->config($bot)), 403);

        if ($this->tooLarge($request)) {
            return new JsonResponse(['ok' => false, 'error' => 'Payload too large.'], 413);
        }

        $payload = $request->json()->all();

        if (! isset($payload['update_id'])) {
            return new JsonResponse(['ok' => false, 'error' => 'Invalid update.'], 400);
        }

        if (config('telegram-bot.queue.enabled')) {
            ProcessUpdate::dispatch($bot, $payload)
                ->onConnection(config('telegram-bot.queue.connection'))
                ->onQueue(config('telegram-bot.queue.queue'));

            return new JsonResponse(['ok' => true]);
        }

        $telegram = $manager->bot($bot);

        try {
            $telegram->handle($payload);
        } catch (Throwable $e) {
            $telegram->recordFailure($payload, $e);

            if (! config('telegram-bot.webhook.swallow_exceptions', true)) {
                throw $e;
            }

            report($e);
        }

        return new JsonResponse(['ok' => true]);
    }

    /** @param array<string, mixed> $config */
    private function secretValid(Request $request, array $config): bool
    {
        $secrets = array_values(array_filter(
            [(string) ($config['webhook_secret'] ?? ''), ...array_map('strval', (array) ($config['webhook_previous_secrets'] ?? []))],
            static fn (string $secret): bool => $secret !== '',
        ));

        if ($secrets === []) {
            return true;
        }

        $given = (string) $request->header('X-Telegram-Bot-Api-Secret-Token');

        // Compare against every secret (no early exit) to keep timing uniform.
        return array_reduce($secrets, static fn (bool $valid, string $secret): bool => hash_equals($secret, $given) || $valid, false);
    }

    private function ipAllowed(Request $request): bool
    {
        $allowed = config('telegram-bot.webhook.allowed_ips');

        if ($allowed === null || $allowed === [] || $allowed === '') {
            return true;
        }

        $ranges = array_values(array_filter(array_map('trim', (array) $allowed)));

        return $request->ip() !== null && IpUtils::checkIp($request->ip(), $ranges);
    }

    private function tooLarge(Request $request): bool
    {
        $limit = (int) config('telegram-bot.webhook.max_payload_size', 1024) * 1024;

        if ($limit <= 0) {
            return false;
        }

        // Check the header first so oversized bodies are never parsed.
        return (int) $request->headers->get('Content-Length', '0') > $limit
            || strlen($request->getContent()) > $limit;
    }
}
