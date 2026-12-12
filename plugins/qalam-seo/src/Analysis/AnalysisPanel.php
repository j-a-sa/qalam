<?php

namespace QalamSeo\Analysis;

use App\Models\Post;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Components\Attributes\Exposed;
use Livewire\Attributes\Renderless;

/**
 * The editor's live analysis: rendered with the saved state, then the browser calls analyze() a moment
 * after the author stops typing. The call carries the form's unsent changes, and returns only JSON.
 */
class AnalysisPanel extends Component
{
    public const KEYPHRASE = 'qalam_seo_keyphrase';

    protected string $view = 'qalam-seo::analysis-panel';

    public static function make(): static
    {
        $static = app(static::class);
        $static->configure();

        return $static;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->key('qalamSeoAnalysis');
    }

    public function getAnalysis(): array
    {
        return $this->evaluate(fn (Get $get, ?Post $record) => PostAnalysis::run([
            'title' => $get('title'),
            'meta_title' => $get('meta_title'),
            'meta_description' => $get('meta_description'),
            'excerpt' => $get('excerpt'),
            'slug' => $get('slug'),
            'content' => $get('content'),
            'locale' => $get('locale'),
            'keyphrase' => $get(self::KEYPHRASE),
        ], $record?->getKey()));
    }

    #[Exposed]
    #[Renderless]
    public function analyze(): array
    {
        return $this->getAnalysis();
    }
}
