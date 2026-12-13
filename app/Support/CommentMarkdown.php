<?php

namespace App\Support;

use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use League\CommonMark\Extension\ExternalLink\ExternalLinkExtension;

/**
 * Renders a comment body, written in Markdown (as Trello wrote it), to HTML that is safe to print.
 * Raw HTML is escaped, javascript: and similar links are dropped, and every link opens in a new tab.
 * Style the result with the `ui-markdown` class.
 */
class CommentMarkdown
{
    public static function toHtml(?string $body): HtmlString
    {
        $text = trim((string) $body);

        if ($text === '') {
            return new HtmlString('');
        }

        $html = Str::markdown(self::tidy($text), [
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 20,
            'renderer' => ['soft_break' => "<br>\n"],
            'external_link' => [
                'internal_hosts' => [request()->getHost()],
                'open_in_new_window' => true,
                'nofollow' => '',
                'noopener' => 'external',
                'noreferrer' => 'external',
            ],
        ], [new ExternalLinkExtension]);

        // Links into the app (a file streamed from Drive) also open in a new tab, so the board stays where it was.
        return new HtmlString(str_replace('<a href="/', '<a target="_blank" href="/', $html));
    }

    /**
     * Trello's editor often leaves a space before closing bold ("**done **"), which Markdown then prints as asterisks.
     */
    private static function tidy(string $text): string
    {
        return preg_replace('/\*\*([^*\s](?:[^*\n]*?[^*\s])?)[ \t]+\*\*/u', '**$1** ', $text) ?? $text;
    }
}
