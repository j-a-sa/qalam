<?php

declare(strict_types=1);

namespace App\Updater;

use App\Core\Maintenance\MaintenanceMode;
use App\Models\Post;
use App\Themes\ViewData;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Throwable;

/**
 * The check after an update: the home page, a published post, the dashboard sign-in and the API, each
 * requested over HTTP from the site itself. A server error (5xx) is a failure; when the site cannot reach
 * itself at all (some hosts block it), the check is skipped rather than failed.
 */
class SmokeTest
{
    public const TIMEOUT = 20;

    public static function enabled(): bool
    {
        return (bool) config('qalam.updates.health_check', true);
    }

    /** @return array{skipped: bool, failures: list<string>, checked: list<string>} */
    public function run(): array
    {
        if (! self::enabled()) {
            return ['skipped' => true, 'failures' => [], 'checked' => []];
        }

        $token = MaintenanceMode::issueHealthToken();

        try {
            return $this->check($token);
        } finally {
            MaintenanceMode::forgetHealthToken();
        }
    }

    /** @return array{skipped: bool, failures: list<string>, checked: list<string>} */
    private function check(string $token): array
    {
        $failures = [];
        $checked = [];

        foreach ($this->targets() as $name => $url) {
            try {
                $response = Http::timeout(self::TIMEOUT)->connectTimeout(5)->withoutRedirecting()
                    ->withHeaders(['Cache-Control' => 'no-cache', MaintenanceMode::HEALTH_HEADER => $token])
                    ->withUserAgent('Qalam/'.config('qalam.version').' health-check')
                    ->get($url, ['_qh' => Str::random(8)]);
            } catch (ConnectionException) {
                if ($checked === []) {
                    return ['skipped' => true, 'failures' => [], 'checked' => []];
                }

                $failures[] = $name.': no answer';

                continue;
            } catch (Throwable $e) {
                $failures[] = $name.': '.$e->getMessage();

                continue;
            }

            $checked[] = $name;

            if ($response->serverError()) {
                $failures[] = $name.': HTTP '.$response->status();
            }
        }

        return ['skipped' => false, 'failures' => $failures, 'checked' => $checked];
    }

    /** @return array<string, string> */
    public function targets(): array
    {
        $targets = ['home' => url('/')];

        try {
            $post = Post::query()->where('type', Post::TYPE_POST)->published()->latest('published_at')->first();

            if ($post) {
                $targets['post'] = ViewData::postUrl($post);
            }
        } catch (Throwable) {
        }

        if (Route::has('filament.admin.auth.login')) {
            $targets['admin'] = route('filament.admin.auth.login');
        }

        if (Route::has('api.posts.index')) {
            $targets['api'] = route('api.posts.index', ['per_page' => 1]);
        }

        return $targets;
    }
}
