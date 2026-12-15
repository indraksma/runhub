<?php

namespace App\Services;

use DOMDocument;
use DOMXPath;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

class RacePackDescription
{
    private const URL_PATTERN = '~\bhttps?://[^\s<>"\']+~iu';

    private HtmlSanitizer $sanitizer;

    public function __construct()
    {
        $config = (new HtmlSanitizerConfig)
            ->allowLinkSchemes(['https', 'http'])
            ->allowElement('a', ['href'])
            ->dropElement('script')
            ->dropElement('style')
            ->withMaxInputLength(128_000);

        foreach (['div', 'p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'del', 'strike', 'blockquote', 'ul', 'ol', 'li', 'h1', 'h2', 'h3', 'pre', 'code'] as $element) {
            $config = $config->allowElement($element);
        }

        $this->sanitizer = new HtmlSanitizer($config);
    }

    public function sanitize(?string $html): ?string
    {
        $html = $this->sanitizer->sanitize($html ?? '');
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return preg_match('/[^\p{Z}\s]/u', $text) === 1 ? $html : null;
    }

    public function render(?string $description, bool $isHtml = false): string
    {
        $html = $isHtml ? ($this->sanitize($description) ?? '') : nl2br(e($description ?? ''));
        if (! preg_match(self::URL_PATTERN, $html)) {
            return $html;
        }

        $document = new DOMDocument;
        $document->loadHTML('<meta charset="UTF-8"><body>'.$html.'</body>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $body = $document->getElementsByTagName('body')->item(0);
        foreach ((new DOMXPath($document))->query('.//text()[not(ancestor::a)]', $body) as $node) {
            if (! preg_match_all(self::URL_PATTERN, $node->nodeValue, $matches, PREG_OFFSET_CAPTURE)) {
                continue;
            }

            $replacement = $document->createDocumentFragment();
            $offset = 0;
            foreach ($matches[0] as [$match, $position]) {
                $replacement->append($document->createTextNode(substr($node->nodeValue, $offset, $position - $offset)));
                $url = $this->trimUrl($match);
                $anchor = $document->createElement('a');
                $anchor->setAttribute('href', $url);
                $anchor->append($document->createTextNode($url));
                $replacement->append($anchor, $document->createTextNode(substr($match, strlen($url))));
                $offset = $position + strlen($match);
            }
            $replacement->append($document->createTextNode(substr($node->nodeValue, $offset)));
            $node->parentNode->replaceChild($replacement, $node);
        }

        $result = '';
        foreach ($body->childNodes as $child) {
            $result .= $document->saveHTML($child);
        }

        return $result;
    }

    private function trimUrl(string $url): string
    {
        $url = rtrim($url, '.,;:!?');
        foreach ([')' => '(', ']' => '[', '}' => '{'] as $closing => $opening) {
            while (str_ends_with($url, $closing) && substr_count($url, $closing) > substr_count($url, $opening)) {
                $url = rtrim(substr($url, 0, -1), '.,;:!?');
            }
        }

        return $url;
    }
}
