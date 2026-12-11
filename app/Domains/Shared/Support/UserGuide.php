<?php

namespace App\Domains\Shared\Support;

use Illuminate\Support\Str;
use League\CommonMark\Extension\Table\TableExtension;

/**
 * The in-app user guide, written in Markdown in resources/docs/user-guide.md (Indonesian content for end users).
 * Headings get stable ids for the table of contents, tables get a scroll wrapper for small screens, and the
 * [[alur-dokumen]] marker is replaced by the document flow diagram.
 */
class UserGuide
{
    public const string SOURCE_PATH = 'resources/docs/user-guide.md';

    private const string FLOW_MARKER = '<p>[[alur-dokumen]]</p>';

    /**
     * @return array{html: string, sections: list<array{id: string, title: string}>}
     */
    public function render(): array
    {
        return $this->renderMarkdown((string) file_get_contents(base_path(self::SOURCE_PATH)));
    }

    /**
     * Raw HTML in the Markdown is stripped and javascript:/data: links lose their target, so the result is safe
     * to print unescaped.
     *
     * @return array{html: string, sections: list<array{id: string, title: string}>}
     */
    public function renderMarkdown(string $markdown): array
    {
        $html = Str::markdown($markdown, ['html_input' => 'strip', 'allow_unsafe_links' => false], [new TableExtension]);

        $sections = [];
        $usedIds = [];

        $html = (string) preg_replace_callback('#<h([23])>(.*?)</h\1>#s', function (array $match) use (&$sections, &$usedIds): string {
            $id = $this->uniqueId(Str::slug(html_entity_decode(strip_tags($match[2]))), $usedIds);

            if ($match[1] === '2') {
                $sections[] = ['id' => $id, 'title' => html_entity_decode(strip_tags($match[2]))];
            }

            return "<h{$match[1]} id=\"{$id}\">{$match[2]}</h{$match[1]}>";
        }, $html);

        $html = str_replace(['<table>', '</table>'], ['<div class="overflow-x-auto"><table class="table table-sm">', '</table></div>'], $html);
        $html = str_replace(self::FLOW_MARKER, view('shared.user-guide._flow')->render(), $html);

        return ['html' => $html, 'sections' => $sections];
    }

    /**
     * @param  array<string, true>  $usedIds
     */
    private function uniqueId(string $slug, array &$usedIds): string
    {
        $id = $slug === '' ? 'bagian' : $slug;

        for ($suffix = 2; isset($usedIds[$id]); $suffix++) {
            $id = "{$slug}-{$suffix}";
        }

        $usedIds[$id] = true;

        return $id;
    }
}
