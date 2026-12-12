<aside class="q-related" aria-labelledby="q-related-title">
    <style>.q-related{margin-block:2.5rem 1rem;padding-top:1.5rem;border-top:1px solid rgba(0,0,0,.08)}
.q-related h2{font-size:1.2rem;margin:0 0 1rem}
.q-related__grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:1rem}
.q-related__card{display:flex;flex-direction:column;gap:.5rem;color:inherit;text-decoration:none}
.q-related__card img{width:100%;aspect-ratio:16/10;object-fit:cover;border-radius:.6rem;display:block}
.q-related__card strong{line-height:1.4}
.q-related__card span{font-size:.9rem;opacity:.75}</style>
    <h2 id="q-related-title">{{ __('content.related.title') }}</h2>
    <div class="q-related__grid">
        @foreach ($posts as $item)
            <a class="q-related__card" href="{{ $item['url'] }}">
                @if (! empty($item['featured_image']['url'])){!! \App\Core\Media\ResponsiveImages::tag($item['featured_image'], ['size' => 'medium', 'sizes' => '(max-width: 640px) 100vw, 300px']) !!}@endif
                <strong>{{ $item['title'] }}</strong>
                @if (! empty($item['excerpt']))<span>{{ \Illuminate\Support\Str::limit(strip_tags((string) $item['excerpt']), 110) }}</span>@endif
            </a>
        @endforeach
    </div>
</aside>
