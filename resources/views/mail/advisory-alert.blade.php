{!! __('market.advisory_mail_intro', ['site' => $site]) !!}

@foreach ($items as $item)
- {!! $item['name'] !!} ({!! __('market.severity.'.$item['severity']) !!}): {!! $item['title'] !!}
  {!! $item['fixed_in'] ? __('market.advisory_fixed_in', ['version' => $item['fixed_in']]) : __('market.advisory_no_fix') !!}
@if ($item['details'] !== '')
  {!! $item['details'] !!}
@endif
  {!! $item['admin'] !!}
@if ($item['url'] !== '')
  {!! $item['url'] !!}
@endif

@endforeach
{!! __('market.advisory_mail_footer') !!}
