<?php

declare(strict_types=1);

use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Illuminate\Support\Carbon;
use Siberfx\TelegramBot\Conversations\ConversationStore;
use Siberfx\TelegramBot\Facades\Telegram;
use Siberfx\TelegramBot\Tests\Fixtures\OnboardingConversation;

it('runs a conversation with closures, methods and buttons', function () {
    Telegram::fake()
        ->receives('onboard')
        ->assertReply('What is your name?')
        ->assertConversationActive()
        ->receives('Selim')
        ->assertQuestion('Hi Selim, pick a color', ['Red', 'Blue'])
        ->clicks('Red')
        ->assertReply('Selim likes Red (red)')
        ->assertSent('editMessageReplyMarkup')
        ->assertNoConversation();
});

it('runs pattern closures and repeats unknown answers', function () {
    Telegram::fake()
        ->receives('onboard')->assertReply('What is your name?')
        ->receives('Ada')->assertQuestion()
        ->receives('green')->assertQuestion('Hi Ada, pick a color')
        ->clicks('Blue')->assertReply('Ada likes Blue');
});

it('lets stopping and skipping commands interact with conversations', function () {
    Telegram::fake()
        ->receives('onboard')->assertReply('What is your name?')
        ->receives('/ping')->assertReply('pong')
        ->assertConversationActive()
        ->receives('stop')->assertReply('Stopped.')
        ->assertNoConversation()
        ->receives('Selim')->assertReply('Fallback');
});

it('scopes conversations per user', function () {
    $tester = Telegram::fake();

    $tester->receives('onboard')->assertReply('What is your name?');

    $tester->setUser(['id' => 555, 'first_name' => 'Other'])
        ->receives('Selim')
        ->assertReply('Fallback');
});

it('can stop a conversation manually', function () {
    $tester = Telegram::fake()->receives('onboard')->assertConversationActive();

    $tester->bot->stopConversation($tester->updates->chat()['id'], $tester->updates->user()['id']);

    $tester->assertNoConversation();
});

it('encrypts waiting conversations and discards tampered payloads', function () {
    $cache = new Repository(new ArrayStore);
    $store = new ConversationStore($cache, 'tg:main', 60, app('encrypter'));

    $store->put(1, 2, new OnboardingConversation, 'Name?', 'askColor');

    $raw = $cache->get('tg:main:conversation:1:2');

    expect($raw)->not->toContain('OnboardingConversation')
        ->and($store->get(1, 2)?->question)->toBe('Name?');

    $cache->put('tg:main:conversation:1:2', serialize(['conversation' => 'evil']), 60);

    expect($store->get(1, 2))->toBeNull()
        ->and($store->has(1, 2))->toBeFalse();
});

it('forgets conversations after their ttl', function () {
    $tester = Telegram::fake()->receives('onboard')->assertConversationActive();

    Carbon::setTestNow(now()->addSeconds((int) config('telegram-bot.conversations.ttl') + 1));

    $tester->assertNoConversation()
        ->receives('Selim')
        ->assertReply('Fallback');
})->after(fn () => Carbon::setTestNow());

it('only needs an app key once a conversation is stored', function () {
    config(['app.key' => null]);
    app()->forgetInstance('encrypter');

    Telegram::fake()->receives('/start')->assertReply('Welcome!');
});
