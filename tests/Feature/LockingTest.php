<?php

declare(strict_types=1);

use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Illuminate\Support\Facades\Log;
use Siberfx\TelegramBot\Api\FakeClient;
use Siberfx\TelegramBot\BotManager;
use Siberfx\TelegramBot\TelegramBot;
use Siberfx\TelegramBot\Testing\UpdateFactory;

const LOCK_KEY = 'telegram-bot:main:conversation-lock:100000001:100000001';

function lockedBot(Repository $cache): TelegramBot
{
    return app(BotManager::class)->make('main', new FakeClient, $cache)->withoutRoutes();
}

it('processes an update while holding the chat lock and releases it afterwards', function () {
    $cache = new Repository(new ArrayStore);
    $heldDuringHandling = null;

    $bot = lockedBot($cache);
    $bot->hears('hi', function () use ($cache, &$heldDuringHandling) {
        $heldDuringHandling = ! $cache->lock(LOCK_KEY, 1)->get();
    });

    $bot->handle((new UpdateFactory)->text('hi'));

    expect($heldDuringHandling)->toBeTrue()
        ->and($cache->lock(LOCK_KEY, 1)->get())->toBeTrue();
});

it('still processes the update when the lock cannot be acquired', function () {
    Log::spy();
    config(['telegram-bot.conversations.lock_wait' => 0]);

    $cache = new Repository(new ArrayStore);
    $cache->lock(LOCK_KEY, 10)->get();
    $handled = false;

    $bot = lockedBot($cache);
    $bot->hears('hi', function () use (&$handled) {
        $handled = true;
    });

    $bot->handle((new UpdateFactory)->text('hi'));

    expect($handled)->toBeTrue();
    Log::shouldHaveReceived('warning')->withArgs(fn (string $message) => str_contains($message, 'lock timed out'));
});

it('can disable the conversation lock', function () {
    config(['telegram-bot.conversations.lock' => 0]);

    $cache = new Repository(new ArrayStore);
    $heldDuringHandling = null;

    $bot = lockedBot($cache);
    $bot->hears('hi', function () use ($cache, &$heldDuringHandling) {
        $heldDuringHandling = ! $cache->lock(LOCK_KEY, 1)->get();
    });

    $bot->handle((new UpdateFactory)->text('hi'));

    expect($heldDuringHandling)->toBeFalse();
});
