<?php

declare(strict_types=1);

namespace Siberfx\TelegramBot\Enums;

enum ParseMode: string
{
    case Html = 'HTML';
    case MarkdownV2 = 'MarkdownV2';
    case Markdown = 'Markdown';

    /**
     * Escape user-provided text so it is shown literally in this parse mode:
     *
     *     $bot->reply('<b>Hello</b> '.ParseMode::Html->escape($name));
     */
    public function escape(string $text): string
    {
        return match ($this) {
            self::Html => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8'),
            self::MarkdownV2 => (string) preg_replace('/([_*\[\]()~`>#+\-=|{}.!\\\\])/u', '\\\\$1', $text),
            self::Markdown => (string) preg_replace('/([_*`\[])/u', '\\\\$1', $text),
        };
    }
}
