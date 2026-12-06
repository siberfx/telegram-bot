<?php

declare(strict_types=1);

use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Illuminate\Support\Carbon;
use Siberfx\TelegramBot\BotManager;
use Siberfx\TelegramBot\Storage\Storage;

it('keeps storage forever without a ttl', function () {
    $storage = new Storage(new Repository(new ArrayStore), 'key');
    $storage->put('name', 'Selim');

    Carbon::setTestNow(now()->addYears(5));

    expect($storage->get('name'))->toBe('Selim');
})->after(fn () => Carbon::setTestNow());

it('expires storage after its ttl and refreshes it on write', function () {
    $storage = new Storage(new Repository(new ArrayStore), 'key', 60);
    $storage->put('name', 'Selim');

    Carbon::setTestNow(now()->addSeconds(50));
    $storage->increment('visits');

    Carbon::setTestNow(now()->addSeconds(50));
    expect($storage->get('name'))->toBe('Selim');

    Carbon::setTestNow(now()->addSeconds(61));
    expect($storage->all())->toBe([]);
})->after(fn () => Carbon::setTestNow());

it('passes the configured ttl to bot storage', function () {
    config(['telegram-bot.storage.ttl' => 30]);
    app(BotManager::class)->forget();

    $bot = app(BotManager::class)->fake()->bot;
    $bot->userStorage(1)->put('a', 1);

    Carbon::setTestNow(now()->addSeconds(31));

    expect($bot->userStorage(1)->all())->toBe([]);
})->after(fn () => Carbon::setTestNow());

it('flushes storage from the console', function () {
    $bot = app(BotManager::class)->bot();
    $bot->userStorage(7)->put('a', 1);
    $bot->chatStorage(8)->put('b', 2);
    $bot->botStorage()->put('c', 3);

    $this->artisan('telegram-bot:storage:flush', ['--user' => ['7'], '--chat' => ['8'], '--bot-storage' => true])
        ->assertSuccessful();

    expect($bot->userStorage(7)->all())->toBe([])
        ->and($bot->chatStorage(8)->all())->toBe([])
        ->and($bot->botStorage()->all())->toBe([]);
});

it('requires a target to flush', function () {
    $this->artisan('telegram-bot:storage:flush')->assertExitCode(2);
});
