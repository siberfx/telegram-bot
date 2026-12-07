# Changelog

All notable changes to `siberfx/telegram-bot` are documented in this file.

## 0.2.1 - 2026-12-07

### Changed
- Allows Guzzle 8 (`guzzlehttp/guzzle ^7.8||^8.0`). The package does not use Guzzle directly; the test suite and PHPStan pass on Guzzle 7 and 8.

## 0.2.0 - 2026-12-06

Security and stability release. See the new [production checklist](README.md#production-checklist).

### Added
- Webhook rate limiting per bot and client IP (`webhook.rate_limit`, default 600/min) through the `telegram-bot-webhook` rate limiter.
- Webhook payload size limit (`webhook.max_payload_size`, default 1024 KB); larger bodies get `413` before parsing.
- Optional webhook IP allowlist (`webhook.allowed_ips` / `TELEGRAM_WEBHOOK_ALLOWED_IPS`, IPs and CIDR ranges).
- Webhook secret rotation: `webhook_previous_secrets` stay accepted, and `telegram-bot:webhook secret` generates a new secret with the rotation steps.
- `token_file` bot option to read the token from a secret file instead of the config cache.
- Encrypted and authenticated conversation payloads (`conversations.encrypt`); tampered payloads are discarded and never unserialized.
- Per chat + user processing lock (`conversations.lock`, `conversations.lock_wait`) so concurrent updates cannot corrupt conversation state.
- Optional storage TTL (`storage.ttl`) and `telegram-bot:storage:flush` for erasure requests.
- Failed updates: kept per bot (`webhook.failed_updates`), the `UpdateFailed` event, and `telegram-bot:failed` to list, retry or flush them. Also recorded for failed `ProcessUpdate` jobs.
- Flood control: `HttpClient` waits Telegram's `retry_after` and retries once on HTTP 429 (`http.retry_429`, `http.max_retry_after`).
- Outgoing rate limiting (`rate_limit.per_second`, default 25): `send*`, `copy*` and `forward*` calls wait for a free slot.
- Dedicated log channel for updates, requests and errors (`logging.*`), metadata only, with `update_id` as correlation id.
- Optional audit trail of outgoing actions (`audit.enabled`, `audit.channel`).
- `telegram-bot:health` checks token, routes, `getMe`, cache, webhook status and risky production settings; exit code 1 on failure.
- `matching.max_parameter_length` to cap `hears()` parameters, and `ParseMode::escape()` for HTML, MarkdownV2 and Markdown.
- Larastan (PHPStan level 5), `composer analyse` and `composer check`, and a static analysis step in the lint workflow.
- Tests for the webhook hardening, flood control, server errors, missing tokens, TTL expiry, locking, logging, typing indicators and multi-bot webhook isolation.

### Changed
- Conversations are encrypted by default. Conversations in progress during the upgrade are dropped once, because they were stored unencrypted. Set `TELEGRAM_ENCRYPT_CONVERSATIONS=false` to keep the old behaviour.
- The webhook route now always carries the `throttle:telegram-bot-webhook` middleware (set `webhook.rate_limit` to `0` to disable the limit).
- Outgoing messages are throttled to 25 per second per bot by default (`TELEGRAM_RATE_LIMIT_PER_SECOND`).
- `typesAndWaits()` uses Laravel's `Sleep`, so it can be faked in tests.
- `MiddlewareStack::filter()` throws an `InvalidArgumentException` for unknown hooks instead of a PHP error.
- `IncomingMessage::images()`, `voice()`, `contact()` etc. filter by attachment class and are typed accordingly.
- README badges: lint (Pint + PHPStan), PHPStan level and downloads.

## 0.1.2 - 2026-11-06

### Added
- GitHub Actions `tests` workflow: Pest on PHP 8.4 and 8.5 with lowest and stable dependencies, plus Windows.
- GitHub Actions `lint` workflow: `composer validate --strict` and Pint.
- Dependabot updates for GitHub Actions.
- CI status badges in the README.

### Changed
- Workflows use `actions/checkout@v7` and `actions/cache@v6`.

## 0.1.1 - 2026-11-06

### Changed
- The test suite is now written in Pest 4 (`composer test` runs `pest`), with additional coverage for parameters, captions, user filters, middleware validation, unhandled exceptions and webhook payload validation.

## 0.1.0 - 2026-11-06

First public release.

### Added
- `hears()` patterns with required/optional parameters, attachment listeners, `on()` update/message events and `fallback()`.
- Command filters (chat type, chats, users), route groups and stop/skip conversation flags.
- Received, Captured, Matching, Heard and Sending middleware.
- Conversations with closures, method names or pattern callbacks, `repeat()` and proactive starts.
- Outgoing messages, questions, inline/reply keyboards and file, location and contact attachments.
- User, chat and bot storage.
- Multiple bots, webhook route with secret verification and optional queueing.
- Artisan commands: `telegram-bot:install`, `telegram-bot:tinker`, `telegram-bot:poll`, `telegram-bot:webhook`, `telegram-bot:commands`, `make:telegram-conversation`.
- `Telegram::fake()` fluent testing API.
