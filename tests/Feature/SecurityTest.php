<?php

declare(strict_types=1);

use Siberfx\TelegramBot\BotManager;
use Siberfx\TelegramBot\Exceptions\TelegramException;

it('reads the token from a token file when no token is set', function () {
    $file = tempnam(sys_get_temp_dir(), 'tg');
    file_put_contents($file, "  654321:FROM-FILE\n");

    $manager = app(BotManager::class);

    expect($manager->token(['token' => null, 'token_file' => $file]))->toBe('654321:FROM-FILE')
        ->and($manager->token(['token' => 'inline', 'token_file' => $file]))->toBe('inline');

    unlink($file);
});

it('fails loudly when the token file is missing', function () {
    app(BotManager::class)->token(['token' => '', 'token_file' => '/does/not/exist']);
})->throws(TelegramException::class, 'is not readable');
