{!! __('updates.mail_intro', ['site' => $site, 'version' => $version, 'current' => $current]) !!}

@if ($security)
{!! __($auto ? 'updates.mail_security_auto' : 'updates.mail_security') !!}

@endif
@if ($changelog !== '')
{!! $changelog !!}

@endif
{!! $url !!}

{!! __('updates.mail_footer') !!}
