@php($seo = $getRecord()->qalamSeo)
@php($colors = ['good' => '#16a34a', 'ok' => '#f59e0b', 'bad' => '#dc2626', 'none' => '#9ca3af'])
<div class="fi-ta-text" style="display:flex;gap:.375rem;align-items:center">
    @foreach (['seo' => $seo?->seo_score, 'readability' => $seo?->readability_score] as $group => $score)
        @php($rating = \QalamSeo\Analysis\Analyzer::rating($score))
        @php($label = $score === null ? __('qalam-seo::analysis.'.$group).': '.__('qalam-seo::analysis.not_analysed') : __('qalam-seo::analysis.score', ['label' => __('qalam-seo::analysis.'.$group), 'score' => $score]))
        <span role="img" data-rating="{{ $rating }}" title="{{ $label }}" aria-label="{{ $label }}" style="display:inline-block;width:.625rem;height:.625rem;border-radius:9999px;background:{{ $colors[$rating] }}"></span>
    @endforeach
</div>
