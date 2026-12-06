<?php

declare(strict_types=1);

use Illuminate\Log\LogManager;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use Siberfx\TelegramBot\Facades\Telegram;
use Siberfx\TelegramBot\TelegramBot;

function telegramLog(): TestHandler
{
    $handler = new TestHandler;

    config(['logging.channels.telegram-test' => [
        'driver' => 'custom',
        'via' => fn () => new Logger('telegram', [$handler]),
    ]]);

    app(LogManager::class)->forgetChannel('telegram-test');

    return $handler;
}

it('logs nothing without a channel', function () {
    $handler = telegramLog();

    Telegram::fake()->receives('/start')->assertReply('Welcome!');

    expect($handler->getRecords())->toBe([]);
});

it('logs updates and requests to the configured channel without message content', function () {
    $handler = telegramLog();
    config(['telegram-bot.logging.channel' => 'telegram-test']);

    Telegram::fake()->receives('call me Selim')->assertReply('Hello Selim');

    $records = $handler->getRecords();
    expect($records)->toHaveCount(2)
        ->and($records[0]->message)->toBe('Telegram update received')
        ->and($records[0]->context)->toHaveKeys(['bot', 'update_id', 'update_type', 'chat_id', 'user_id'])
        ->and($records[1]->message)->toBe('Telegram request sent')
        ->and($records[1]->context['method'])->toBe('sendMessage')
        ->and($records[1]->context['ok'])->toBeTrue()
        ->and($records[1]->context)->toHaveKey('duration_ms')
        ->and(json_encode(array_map(fn ($r) => $r->context, $records)))->not->toContain('Selim');
});

it('logs failed updates as errors', function () {
    $handler = telegramLog();
    config(['telegram-bot.logging.channel' => 'telegram-test', 'telegram-bot.logging.updates' => false]);

    $tester = Telegram::fake(setup: fn (TelegramBot $bot) => $bot->hears('boom', fn () => throw new RuntimeException('Kaboom')));

    expect(fn () => $tester->receives('boom'))->toThrow(RuntimeException::class);
    expect($handler->hasErrorThatContains('Telegram update failed'))->toBeTrue();
});
