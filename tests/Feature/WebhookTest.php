<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Siberfx\TelegramBot\Events\UpdateFailed;
use Siberfx\TelegramBot\Facades\Telegram;
use Siberfx\TelegramBot\Jobs\ProcessUpdate;
use Siberfx\TelegramBot\TelegramBot;

it('handles webhook updates with a valid secret', function () {
    $tester = Telegram::fake();

    $this->postJson('/telegram/main/webhook', textUpdate('/start'), webhookHeaders())
        ->assertOk()
        ->assertJson(['ok' => true]);

    $tester->assertSent('sendMessage', fn (array $p) => $p['text'] === 'Welcome!');
});

it('rejects an invalid secret', function () {
    $this->postJson('/telegram/main/webhook', textUpdate('/start'), webhookHeaders('wrong'))->assertForbidden();
});

it('rejects a missing secret header', function () {
    $this->postJson('/telegram/main/webhook', textUpdate('/start'))->assertForbidden();
});

it('accepts any request when no secret is configured', function () {
    Telegram::fake();
    config(['telegram-bot.bots.main.webhook_secret' => null]);

    $this->postJson('/telegram/main/webhook', textUpdate('/start'))->assertOk();
});

it('returns 404 for unknown bots', function () {
    $this->postJson('/telegram/nope/webhook', textUpdate('/start'))->assertNotFound();
});

it('rejects payloads that are not updates', function () {
    $this->postJson('/telegram/main/webhook', ['foo' => 'bar'], webhookHeaders())->assertStatus(400);
});

it('can queue updates', function () {
    Queue::fake();
    config(['telegram-bot.queue.enabled' => true]);

    $this->postJson('/telegram/main/webhook', textUpdate('/start'), webhookHeaders())->assertOk();

    Queue::assertPushed(ProcessUpdate::class, fn (ProcessUpdate $job) => $job->bot === 'main');
});

it('rate limits the webhook per bot and ip', function () {
    Telegram::fake();
    config(['telegram-bot.webhook.rate_limit' => 2]);

    $this->postJson('/telegram/main/webhook', textUpdate('/start'), webhookHeaders())->assertOk();
    $this->postJson('/telegram/main/webhook', textUpdate('/start'), webhookHeaders())->assertOk();
    $this->postJson('/telegram/main/webhook', textUpdate('/start'), webhookHeaders())->assertTooManyRequests();
});

it('can disable the webhook rate limit', function () {
    Telegram::fake();
    config(['telegram-bot.webhook.rate_limit' => 0]);

    foreach (range(1, 5) as $ignored) {
        $this->postJson('/telegram/main/webhook', textUpdate('/start'), webhookHeaders())->assertOk();
    }
});

it('records swallowed exceptions and dispatches UpdateFailed', function () {
    Event::fake([UpdateFailed::class]);
    $tester = Telegram::fake(setup: fn (TelegramBot $bot) => $bot->hears('boom', fn () => throw new RuntimeException('Kaboom')));

    $update = textUpdate('boom');
    $this->postJson('/telegram/main/webhook', $update, webhookHeaders())->assertOk();

    Event::assertDispatched(UpdateFailed::class, fn (UpdateFailed $e) => $e->exception->getMessage() === 'Kaboom');

    $failed = $tester->bot->failedUpdates()->all();
    expect($failed)->toHaveCount(1)
        ->and($failed[0]['update_id'])->toBe($update['update_id'])
        ->and($failed[0]['exception'])->toBe(RuntimeException::class);
});

it('rethrows handler exceptions when not swallowing them', function () {
    config(['telegram-bot.webhook.swallow_exceptions' => false]);
    Telegram::fake(setup: fn (TelegramBot $bot) => $bot->hears('boom', fn () => throw new RuntimeException('Kaboom')));

    $this->withoutExceptionHandling();
    $this->postJson('/telegram/main/webhook', textUpdate('boom'), webhookHeaders());
})->throws(RuntimeException::class, 'Kaboom');

it('lists, retries and flushes failed updates', function () {
    $calls = 0;
    $tester = Telegram::fake(setup: fn (TelegramBot $bot) => $bot->hears('boom', function (TelegramBot $bot) use (&$calls) {
        if (++$calls === 1) {
            throw new RuntimeException('Kaboom');
        }

        $bot->reply('Recovered');
    }));

    $update = textUpdate('boom');
    $this->postJson('/telegram/main/webhook', $update, webhookHeaders())->assertOk();

    $this->artisan('telegram-bot:failed')->expectsOutputToContain('Kaboom')->assertSuccessful();
    $this->artisan('telegram-bot:failed', ['--retry' => $update['update_id']])->assertSuccessful();

    $tester->assertSent('sendMessage', fn (array $p) => $p['text'] === 'Recovered');
    expect($tester->bot->failedUpdates()->all())->toBe([]);

    $tester->bot->failedUpdates()->record($update, new RuntimeException('again'));
    $this->artisan('telegram-bot:failed', ['--flush' => true])->assertSuccessful();
    expect($tester->bot->failedUpdates()->all())->toBe([]);
});

it('rejects payloads larger than the limit', function () {
    config(['telegram-bot.webhook.max_payload_size' => 1]);

    $update = textUpdate(str_repeat('a', 2048));

    $this->postJson('/telegram/main/webhook', $update, webhookHeaders())
        ->assertStatus(413)
        ->assertJson(['ok' => false]);
});

it('rejects malformed json', function () {
    $this->call('POST', '/telegram/main/webhook', server: [
        'HTTP_X-Telegram-Bot-Api-Secret-Token' => 'top-secret',
        'CONTENT_TYPE' => 'application/json',
    ], content: '{"update_id": 1,')->assertStatus(400);
});

it('only accepts webhooks from allowed ips', function () {
    Telegram::fake();
    config(['telegram-bot.webhook.allowed_ips' => ['149.154.160.0/20', '91.108.4.0/22']]);

    $this->withServerVariables(['REMOTE_ADDR' => '149.154.167.99'])
        ->postJson('/telegram/main/webhook', textUpdate('/start'), webhookHeaders())
        ->assertOk();

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])
        ->postJson('/telegram/main/webhook', textUpdate('/start'), webhookHeaders())
        ->assertForbidden();
});

it('accepts previous secrets while rotating', function () {
    Telegram::fake();
    config([
        'telegram-bot.bots.main.webhook_secret' => 'new-secret',
        'telegram-bot.bots.main.webhook_previous_secrets' => ['old-secret'],
    ]);

    $this->postJson('/telegram/main/webhook', textUpdate('/start'), webhookHeaders('new-secret'))->assertOk();
    $this->postJson('/telegram/main/webhook', textUpdate('/start'), webhookHeaders('old-secret'))->assertOk();
    $this->postJson('/telegram/main/webhook', textUpdate('/start'), webhookHeaders('top-secret'))->assertForbidden();
});

it('generates a webhook secret with rotation steps', function () {
    $this->artisan('telegram-bot:webhook', ['action' => 'secret'])
        ->expectsOutputToContain('TELEGRAM_WEBHOOK_PREVIOUS_SECRETS')
        ->assertSuccessful();
});

it('isolates the webhooks of multiple bots', function () {
    config(['telegram-bot.bots.second' => ['token' => '654321:SECOND', 'routes' => null, 'webhook_secret' => 'second-secret']]);

    $main = Telegram::fake('main', fn (TelegramBot $bot) => $bot->hears('hi', fn (TelegramBot $bot) => $bot->reply('from main')));
    $second = Telegram::fake('second', fn (TelegramBot $bot) => $bot->hears('hi', fn (TelegramBot $bot) => $bot->reply('from second')));

    $this->postJson('/telegram/second/webhook', textUpdate('hi'), webhookHeaders('second-secret'))->assertOk();
    $this->postJson('/telegram/second/webhook', textUpdate('hi'), webhookHeaders())->assertForbidden();

    $second->assertSent('sendMessage', fn (array $p) => $p['text'] === 'from second');
    expect($main->client->calls())->toBe([]);
});
