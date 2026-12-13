<?php

namespace QalamSecurity\Http;

use Closure;
use Illuminate\Http\Request;
use QalamSecurity\Blocker;
use QalamSecurity\Config;
use QalamSecurity\Firewall;
use QalamSecurity\Traffic;
use Symfony\Component\HttpFoundation\Response;

class Hardening
{
    public function handle(Request $request, Closure $next): Response
    {
        $config = Config::get();

        $ip = (string) $request->ip();
        $rule = $config['firewall'] !== 'off' ? Firewall::check($request) : null;

        if ($rule !== null) {
            Firewall::hit($request, $rule);
        }

        $slug = trim((string) $config['login_slug'], '/');
        $signIn = $slug !== '' && ltrim($request->path(), '/') === $slug;
        $banned = $config['firewall_ban'] && $config['firewall'] === 'block' && ! Firewall::skipped($request) && ! $signIn && Firewall::banned($ip);

        $attack = $rule !== null && $config['firewall'] === 'block';

        if ($banned || $attack || (! $request->is('payments/webhook/*') && Blocker::reason($request, $config) !== null)) {
            Traffic::record('blocked', $request, 403);
            $message = e(__('qalam-security::messages.'.($banned ? 'blocked_banned' : ($attack ? 'blocked_request' : 'blocked_page'))));

            return response('<!DOCTYPE html><meta charset="utf-8"><meta name="robots" content="noindex"><title>403</title><body style="font-family:system-ui;max-width:520px;margin:4rem auto;padding:0 1rem;text-align:center" dir="'.qalam_dir().'"><h1>403</h1><p>'.$message.'</p>', 403, ['Cache-Control' => 'no-store']);
        }

        $response = $next($request);

        if ($config['hide_powered_by']) {
            if (! headers_sent()) {
                header_remove('X-Powered-By');
            }

            $response->headers->remove('X-Powered-By');
        }

        return $response;
    }
}
