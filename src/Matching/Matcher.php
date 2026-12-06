<?php

declare(strict_types=1);

namespace Siberfx\TelegramBot\Matching;

use Siberfx\TelegramBot\Incoming\IncomingMessage;
use Siberfx\TelegramBot\Middleware\Matching;
use Siberfx\TelegramBot\Middleware\MiddlewareStack;

final readonly class Matcher
{
    /**
     * @param  int|null  $maxParameterLength  Longer pattern parameters do not match
     */
    public function __construct(
        private MiddlewareStack $middleware,
        private ?int $maxParameterLength = null,
    ) {}

    /**
     * @param  list<Command>  $commands
     * @return list<MatchedCommand>
     */
    public function match(IncomingMessage $message, array $commands): array
    {
        $global = $this->middleware->get('matching');
        $matched = [];

        foreach ($commands as $command) {
            if (! $command->accepts($message)) {
                continue;
            }

            if ($command->isAttachmentListener()) {
                $matched[] = new MatchedCommand($command, []);

                continue;
            }

            /** @var list<Matching> $middleware */
            $middleware = [...$global, ...$this->middleware->filter($command->getMiddleware(), 'matching')];

            foreach ($command->patterns as $pattern) {
                $params = $this->withinLimit($command->matchPattern($pattern, $message->text));
                $regexMatched = $params !== null;

                $isMatch = $middleware === []
                    ? $regexMatched
                    : array_all($middleware, static fn (Matching $m): bool => $m->matching($message, $pattern, $regexMatched));

                if ($isMatch) {
                    $matched[] = new MatchedCommand($command, $params ?? [], $pattern);

                    break;
                }
            }
        }

        return $matched;
    }

    /**
     * @param  array<string, string|null>|null  $params
     * @return array<string, string|null>|null
     */
    private function withinLimit(?array $params): ?array
    {
        if ($params === null || $this->maxParameterLength === null) {
            return $params;
        }

        foreach ($params as $value) {
            if ($value !== null && mb_strlen($value) > $this->maxParameterLength) {
                return null;
            }
        }

        return $params;
    }
}
