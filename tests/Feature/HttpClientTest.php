<?php

declare(strict_types=1);

use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Siberfx\TelegramBot\Api\HttpClient;
use Siberfx\TelegramBot\Exceptions\TelegramApiException;
use Siberfx\TelegramBot\Exceptions\TelegramException;

function httpClient(string $token = '123:TOKEN', bool $retry429 = true, int $maxRetryAfter = 5): HttpClient
{
    return new HttpClient(app(HttpFactory::class), $token, retries: 0, retryOnFloodControl: $retry429, maxRetryAfter: $maxRetryAfter);
}

function floodControl(int $retryAfter): array
{
    return ['ok' => false, 'error_code' => 429, 'description' => "Too Many Requests: retry after {$retryAfter}", 'parameters' => ['retry_after' => $retryAfter]];
}

beforeEach(fn () => Sleep::fake());

it('returns the unwrapped result', function () {
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['id' => 1]])]);

    expect(httpClient()->call('getMe'))->toBe(['id' => 1]);

    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/bot123:TOKEN/getMe'));
});

it('retries once after retry_after on flood control', function () {
    Http::fake(['api.telegram.org/*' => Http::sequence()
        ->push(floodControl(3), 429)
        ->push(['ok' => true, 'result' => true])]);

    expect(httpClient()->call('sendMessage', ['chat_id' => 1, 'text' => 'hi']))->toBeTrue();

    Sleep::assertSleptTimes(1);
    Sleep::assertSequence([Sleep::for(3)->seconds()]);
    Http::assertSentCount(2);
});

it('does not wait when retry_after is too long', function () {
    Http::fake(['api.telegram.org/*' => Http::response(floodControl(60), 429)]);

    try {
        httpClient()->call('sendMessage', ['chat_id' => 1, 'text' => 'hi']);
        $this->fail('Expected a TelegramApiException.');
    } catch (TelegramApiException $e) {
        expect($e->errorCode)->toBe(429)->and($e->retryAfter())->toBe(60);
    }

    Sleep::assertNeverSlept();
    Http::assertSentCount(1);
});

it('can disable flood control retries', function () {
    Http::fake(['api.telegram.org/*' => Http::response(floodControl(1), 429)]);

    expect(fn () => httpClient(retry429: false)->call('sendMessage'))->toThrow(TelegramApiException::class);

    Sleep::assertNeverSlept();
});

it('throws on server errors', function () {
    Http::fake(['api.telegram.org/*' => Http::response('<html>Bad Gateway</html>', 502)]);

    try {
        httpClient()->call('getMe');
        $this->fail('Expected a TelegramApiException.');
    } catch (TelegramApiException $e) {
        expect($e->errorCode)->toBe(502);
    }
});

it('requires a token', function () {
    httpClient(token: '')->call('getMe');
})->throws(TelegramException::class, 'token is not configured');
