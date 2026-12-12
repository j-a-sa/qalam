<div class="qalam-fields">
    <style>.qalam-fields{margin-block:2rem}.qalam-fields h3{font-size:1.1rem;margin-block:0 .75rem}.qalam-fields dl{display:grid;grid-template-columns:minmax(120px,max-content) 1fr;gap:.5rem 1.25rem;margin:0 0 1.5rem}.qalam-fields dt{font-weight:600;opacity:.75}.qalam-fields dd{margin:0}.qalam-fields img{max-width:240px;height:auto;border-radius:.5rem}.qalam-fields .qf-gallery{display:flex;flex-wrap:wrap;gap:.5rem}.qalam-fields .qf-gallery img{width:120px;height:120px;object-fit:cover}.qalam-fields .qf-row{display:flex;flex-wrap:wrap;gap:.25rem 1rem;padding:.4rem 0;border-bottom:1px solid rgba(0,0,0,.08)}.qalam-fields .qf-row img{max-width:80px}.qalam-fields .qf-swatch{display:inline-block;width:1rem;height:1rem;border-radius:.25rem;vertical-align:middle;margin-inline-end:.4rem;border:1px solid rgba(0,0,0,.15)}.qalam-fields .qf-map iframe{display:block;width:100%;max-width:640px;height:320px;border:0;border-radius:.5rem;margin-block-end:.4rem}</style>
    @foreach ($sections as $section)
        <h3>{{ $section['title'] }}</h3>
        <dl>
            @foreach ($section['rows'] as $row)
                <dt>{{ $row['label'] }}</dt>
                <dd>
                    @switch($row['type'])
                        @case('image')
                            <img src="{{ $row['value']['url'] ?? '' }}" alt="{{ $row['value']['alt'] ?? '' }}" loading="lazy">
                            @break
                        @case('gallery')
                            <span class="qf-gallery">@foreach ((array) $row['value'] as $image)<img src="{{ $image['thumbnail'] ?? $image['url'] ?? '' }}" alt="{{ $image['alt'] ?? '' }}" loading="lazy">@endforeach</span>
                            @break
                        @case('file')
                            <a href="{{ $row['value']['url'] ?? '' }}" download>{{ $row['value']['name'] ?? '' }}</a>
                            @break
                        @case('link')
                            <a href="{{ $row['value']['url'] ?? '' }}" rel="noopener"@if (str_starts_with($row['value']['url'] ?? '', 'http')) target="_blank"@endif>{{ ($row['value']['text'] ?? '') !== '' ? $row['value']['text'] : preg_replace('#^https?://(www\.)?#', '', rtrim($row['value']['url'] ?? '', '/')) }}</a>
                            @break
                        @case('relationship')
                            @foreach (isset($row['value']['url']) ? [$row['value']] : (array) $row['value'] as $linked)<a href="{{ $linked['url'] ?? '' }}">{{ $linked['title'] ?? '' }}</a>@if (! $loop->last)، @endif @endforeach
                            @break
                        @case('repeater')
                        @case('flexible')
                            @foreach ((array) $row['value'] as $item)
                                @php($subs = $row['type'] === 'flexible' ? ($row['layouts'][$item['layout'] ?? ''] ?? []) : $row['subfields'])
                                <div class="qf-row{{ $row['type'] === 'flexible' ? ' qf-layout qf-layout-'.($item['layout'] ?? '') : '' }}">@foreach ($subs as $sub)@php($v = $item[$sub['name']] ?? null)@if ($v !== null && $v !== false && $v !== '')<span><strong>{{ $sub['label'] ?? $sub['name'] }}:</strong> @if (($sub['type'] ?? '') === 'image')<img src="{{ $v['url'] ?? '' }}" alt="{{ $v['alt'] ?? '' }}" loading="lazy">@elseif (($sub['type'] ?? '') === 'link' || ($sub['type'] ?? '') === 'file')<a href="{{ $v['url'] ?? '' }}">{{ ($v['text'] ?? $v['name'] ?? '') ?: ($v['url'] ?? '') }}</a>@elseif (($sub['type'] ?? '') === 'checkbox'){{ __('fields.yes') }}@elseif (($sub['type'] ?? '') === 'select'){{ $item[$sub['name'].'_label'] ?? $v }}@else{{ is_scalar($v) ? $v : '' }}@endif</span>@endif @endforeach</div>
                            @endforeach
                            @break
                        @case('map')
                            <div class="qf-map">@if (($row['value']['label'] ?? '') !== '')<strong>{{ $row['value']['label'] }}</strong>@endif<iframe src="{{ $row['value']['embed_url'] ?? '' }}" title="{{ ($row['value']['label'] ?? '') !== '' ? $row['value']['label'] : __('fields.map') }}" loading="lazy" referrerpolicy="no-referrer"></iframe><a href="{{ $row['value']['url'] ?? '' }}" target="_blank" rel="noopener noreferrer">{{ __('fields.map_larger') }}</a></div>
                            @break
                        @case('richtext')
                            {!! $row['value'] !!}
                            @break
                        @case('time')
                            <span dir="ltr">{{ $row['value'] }}</span>
                            @break
                        @case('url')
                            <a href="{{ $row['value'] }}" rel="noopener" target="_blank" dir="ltr">{{ preg_replace('#^https?://(www\.)?#', '', rtrim($row['value'], '/')) }}</a>
                            @break
                        @case('email')
                            <a href="mailto:{{ $row['value'] }}" dir="ltr">{{ $row['value'] }}</a>
                            @break
                        @case('checkbox')
                            {{ __('fields.yes') }}
                            @break
                        @case('color')
                            <span class="qf-swatch" style="background:{{ preg_match('/^#[0-9a-fA-F]{3,8}$|^rgba?\([\d\s,.%]+\)$/', $row['value']) ? $row['value'] : 'transparent' }}"></span><span dir="ltr">{{ $row['value'] }}</span>
                            @break
                        @case('date')
                            {{ $row['text'] ?? $row['value'] }}
                            @break
                        @case('select')
                            {{ $row['text'] ?? $row['value'] }}
                            @break
                        @case('number')
                            {{ is_numeric($row['value']) ? number_format((float) $row['value'], floor((float) $row['value']) == (float) $row['value'] ? 0 : 2) : $row['value'] }}
                            @break
                        @default
                            {!! nl2br(e($row['value'])) !!}
                    @endswitch
                </dd>
            @endforeach
        </dl>
    @endforeach
</div>
