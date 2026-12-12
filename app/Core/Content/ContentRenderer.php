<?php

declare(strict_types=1);

namespace App\Core\Content;

use App\Core\Arabic\ArabicText;
use App\Plugins\PluginManager;
use Filament\Forms\Components\RichEditor\RichContentRenderer;
use Throwable;

class ContentRenderer
{
    public function render(array|string|null $content): string
    {
        return $this->tryRender($content) ?? '';
    }

    /**
     * Like render(), but null when the content is not empty and every attempt to render it failed
     * (e.g. a block whose plugin is temporarily broken). Callers storing the HTML keep null, so it
     * is rendered again later instead of an empty page being saved for good.
     */
    public function tryRender(array|string|null $content): ?string
    {
        if ($content === null || $content === [] || $content === '') {
            return '';
        }

        try {
            return $this->html($content);
        } catch (Throwable $e) {
            if (! is_array($content)) {
                report($e);

                return e($content);
            }
        }

        foreach ([fn (array $node) => $this->normalizeMarks($node), fn (array $node) => $this->dropMarks($node)] as $repair) {
            try {
                return $this->html($repair($content));
            } catch (Throwable $e) {
            }
        }

        report($e);

        return null;
    }

    private function html(array|string $content): string
    {
        $html = RichContentRenderer::make($content)
            ->fileAttachmentsDisk('uploads')
            ->customBlocks(app(PluginManager::class)->editorBlocks())
            ->toHtml();

        if ($html === '' && (is_string($content) ? trim($content) !== '' : ! empty($content['content']))) {
            throw new \RuntimeException('The editor content could not be rendered.');
        }

        return $html;
    }

    private function normalizeMarks(array $node): array
    {
        if (isset($node['marks']) && is_array($node['marks'])) {
            $order = ['link', 'bold', 'italic', 'underline', 'strike', 'subscript', 'superscript', 'highlight', 'textColor', 'code'];
            $marks = array_values(collect($node['marks'])->filter(fn ($mark) => is_array($mark))->unique(fn (array $mark) => $mark['type'] ?? '')->all());
            usort($marks, function ($a, $b) use ($order) {
                $x = array_search($a['type'] ?? '', $order, true);
                $y = array_search($b['type'] ?? '', $order, true);

                return [$x === false ? 99 : $x, $a['type'] ?? ''] <=> [$y === false ? 99 : $y, $b['type'] ?? ''];
            });
            $node['marks'] = $marks;
        }

        if (isset($node['content']) && is_array($node['content'])) {
            $node['content'] = array_map(fn ($child) => is_array($child) ? $this->normalizeMarks($child) : $child, $node['content']);
        }

        return $node;
    }

    private function dropMarks(array $node): array
    {
        unset($node['marks']);

        if (isset($node['content']) && is_array($node['content'])) {
            $node['content'] = array_map(fn ($child) => is_array($child) ? $this->dropMarks($child) : $child, $node['content']);
        }

        return $node;
    }

    public function searchText(?string $title, ?string $excerpt, ?string $html): string
    {
        $text = implode(' ', array_filter([
            $title,
            $excerpt,
            qalam_plain_text($html),
        ]));

        return ArabicText::normalize($text);
    }
}
