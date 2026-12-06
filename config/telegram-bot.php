<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Default bot
    |--------------------------------------------------------------------------
    |
    | The bot used by the Telegram facade, the telegram() helper and when a
    | bot name is omitted from artisan commands.
    |
    */

    'default' => env('TELEGRAM_BOT', 'main'),

    /*
    |--------------------------------------------------------------------------
    | Bots
    |--------------------------------------------------------------------------
    |
    | Every bot has its own token, routes file, webhook and command list.
    | The webhook for a bot is served at the "webhook.path" below with {bot}
    | replaced by the bot's key (e.g. /telegram/main/webhook).
    |
    */

    'bots' => [

        'main' => [
            'token' => env('TELEGRAM_BOT_TOKEN'),

            // Read the token from a file (Docker/Kubernetes secrets) when "token"
            // is empty, so it never ends up in bootstrap/cache/config.php.
            'token_file' => env('TELEGRAM_BOT_TOKEN_FILE'),

            'username' => env('TELEGRAM_BOT_USERNAME'),

            // File where you register hears(), fallback(), on() ... for this bot.
            'routes' => base_path('routes/telegram.php'),

            // Leave null to use the package route (route('telegram-bot.webhook')).
            'webhook_url' => env('TELEGRAM_WEBHOOK_URL'),

            // Sent to Telegram on setWebhook and verified on every webhook call.
            'webhook_secret' => env('TELEGRAM_WEBHOOK_SECRET'),

            // Still accepted (never sent to Telegram) while rotating the secret.
            // `php artisan telegram-bot:webhook secret` prints the steps.
            'webhook_previous_secrets' => array_filter(explode(',', (string) env('TELEGRAM_WEBHOOK_PREVIOUS_SECRETS', ''))),

            // Empty array = Telegram default (all update types except a few).
            'allowed_updates' => [],

            // Synced with `php artisan telegram-bot:commands`.
            'commands' => [
                'start' => 'Start the bot',
                'help' => 'Show what I can do',
            ],
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Bot API
    |--------------------------------------------------------------------------
    |
    | Point "api_url" to your own Bot API server if you run one.
    |
    */

    'api_url' => env('TELEGRAM_API_URL', 'https://api.telegram.org'),

    'http' => [
        'timeout' => (int) env('TELEGRAM_HTTP_TIMEOUT', 30),
        'retries' => (int) env('TELEGRAM_HTTP_RETRIES', 2),

        // On HTTP 429 (flood control) wait Telegram's "retry_after" and retry
        // once, but only when the wait is at most "max_retry_after" seconds.
        'retry_429' => (bool) env('TELEGRAM_HTTP_RETRY_429', true),
        'max_retry_after' => (int) env('TELEGRAM_HTTP_MAX_RETRY_AFTER', 5),
    ],

    // Default parse mode for outgoing text: "HTML", "MarkdownV2", "Markdown" or null.
    'parse_mode' => env('TELEGRAM_PARSE_MODE'),

    /*
    |--------------------------------------------------------------------------
    | Webhook route
    |--------------------------------------------------------------------------
    */

    'webhook' => [
        'enabled' => true,
        'path' => 'telegram/{bot}/webhook',
        'middleware' => [],

        // Requests per minute per bot + client IP (null or 0 disables the
        // limiter). Telegram delivers from a few IPs, so keep it generous.
        'rate_limit' => env('TELEGRAM_WEBHOOK_RATE_LIMIT', 600),

        // Only accept webhooks from these IPs / CIDR ranges (null = any).
        // Telegram delivers from 149.154.160.0/20 and 91.108.4.0/22. Behind a
        // load balancer, configure trusted proxies so the real IP is seen.
        // Comma separated in the env: TELEGRAM_WEBHOOK_ALLOWED_IPS=149.154.160.0/20,91.108.4.0/22
        'allowed_ips' => env('TELEGRAM_WEBHOOK_ALLOWED_IPS') ? explode(',', (string) env('TELEGRAM_WEBHOOK_ALLOWED_IPS')) : null,

        // Largest accepted webhook body in KB (413 above it, null disables).
        'max_payload_size' => env('TELEGRAM_WEBHOOK_MAX_PAYLOAD', 1024),

        // Report handler exceptions but still answer 200, so Telegram does
        // not retry the same update forever. Failures are still visible:
        // the UpdateFailed event fires and `telegram-bot:failed` lists them.
        'swallow_exceptions' => true,

        // How many failed updates to keep per bot, and for how many seconds
        // (they contain user messages). 0 disables recording.
        'failed_updates' => [
            'keep' => 50,
            'ttl' => 604800,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Queue
    |--------------------------------------------------------------------------
    |
    | When enabled, the webhook answers immediately and the update is handled
    | by a queued job (Siberfx\TelegramBot\Jobs\ProcessUpdate).
    |
    */

    'queue' => [
        'enabled' => (bool) env('TELEGRAM_QUEUE', false),
        'connection' => env('TELEGRAM_QUEUE_CONNECTION'),
        'queue' => env('TELEGRAM_QUEUE_NAME'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Cache (conversations & storage)
    |--------------------------------------------------------------------------
    */

    'cache' => [
        'store' => env('TELEGRAM_CACHE_STORE'),
        'prefix' => 'telegram-bot',
    ],

    'conversations' => [
        // Seconds a conversation waits for an answer.
        'ttl' => 1800,

        // Remove the inline keyboard of a question once a button was pressed.
        'remove_keyboard_on_answer' => true,

        // Encrypt (and MAC) waiting conversations with the app key. Payloads
        // that fail verification are discarded instead of being unserialized,
        // so a poisoned cache cannot inject PHP objects.
        'encrypt' => (bool) env('TELEGRAM_ENCRYPT_CONVERSATIONS', true),

        // Updates of the same chat + user are processed one at a time under
        // a cache lock held for at most "lock" seconds (0 disables). Others
        // wait up to "lock_wait" seconds, then run anyway. Needs a cache
        // store with lock support (redis, database, file, array...).
        'lock' => 10,
        'lock_wait' => 5,
    ],

    'storage' => [
        // Seconds user/chat/bot storage is kept after its last write
        // (null = forever). Keeps abandoned users from piling up in the cache.
        'ttl' => env('TELEGRAM_STORAGE_TTL'),
    ],

    'rate_limit' => [
        // Messages per second this bot sends (send*, copy*, forward*). Above
        // it, requests wait for the next second instead of hitting Telegram's
        // flood control (~30/s). Shared across workers through the cache.
        // null or 0 disables.
        'per_second' => env('TELEGRAM_RATE_LIMIT_PER_SECOND', 25),
    ],

    'matching' => [
        // Maximum length of a hears() parameter such as {name}; longer
        // values do not match (null = no limit). Parameters are raw user
        // text: escape them in replies with ParseMode::Html->escape().
        'max_parameter_length' => env('TELEGRAM_MAX_PARAMETER_LENGTH'),
    ],

    'callbacks' => [
        // Automatically answerCallbackQuery when your handler did not.
        'auto_answer' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Logging
    |--------------------------------------------------------------------------
    |
    | Set a channel from config/logging.php (e.g. a daily "telegram" channel)
    | to log bot traffic separately from the app log. Only metadata is
    | written: ids, methods, durations and status, never message content.
    |
    */

    'logging' => [
        'channel' => env('TELEGRAM_LOG_CHANNEL'),
        'level' => env('TELEGRAM_LOG_LEVEL', 'info'),
        'updates' => true,
        'requests' => true,
        'errors' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Audit trail
    |--------------------------------------------------------------------------
    |
    | One log entry per outgoing request: action, chat, initiating user,
    | update id and outcome, without message content. Point it to an
    | append-only channel and set retention there (e.g. daily, 365 days).
    |
    */

    'audit' => [
        'enabled' => (bool) env('TELEGRAM_AUDIT', false),
        'channel' => env('TELEGRAM_AUDIT_CHANNEL'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Global middleware
    |--------------------------------------------------------------------------
    |
    | Class names implementing any of the Siberfx\TelegramBot\Middleware
    | interfaces (Received, Captured, Matching, Heard, Sending).
    |
    */

    'middleware' => [],

    /*
    |--------------------------------------------------------------------------
    | Tinker
    |--------------------------------------------------------------------------
    |
    | The fake user and chat used by `php artisan telegram-bot:tinker`.
    |
    */

    'tinker' => [
        'user' => [
            'id' => 100000001,
            'first_name' => 'Tinker',
            'last_name' => null,
            'username' => 'tinker',
            'language_code' => 'en',
        ],
        'chat_id' => 100000001,
    ],

];
