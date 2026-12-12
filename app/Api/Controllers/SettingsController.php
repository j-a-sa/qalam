<?php

declare(strict_types=1);

namespace App\Api\Controllers;

use App\Api\ApiException;
use App\Core\Settings\Settings;
use App\Core\Settings\SiteIdentity;
use App\Models\Post;
use App\Support\Locales;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

final class SettingsController extends ApiController
{
    public const PUBLIC = [
        'general.site_title', 'general.tagline', 'general.default_locale', 'datetime.timezone',
        'reading.front_page', 'reading.front_page_id', 'reading.posts_page_id', 'reading.posts_per_page', 'seo.meta_description',
    ];

    public function show(): JsonResponse
    {
        return $this->response();
    }

    public function update(Request $request, Settings $settings): JsonResponse
    {
        if (! $request->user()->can('settings.manage')) {
            throw ApiException::forbidden();
        }

        $page = Rule::exists('posts', 'id')->where('type', Post::TYPE_PAGE)->whereNull('deleted_at');
        $data = $request->validate([
            'general' => ['sometimes', 'array:site_title,tagline'],
            'general.site_title' => ['sometimes', 'string', 'max:120'],
            'general.tagline' => ['sometimes', 'nullable', 'string', 'max:255'],
            'seo' => ['sometimes', 'array:meta_description'],
            'seo.meta_description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'reading' => ['sometimes', 'array:front_page,front_page_id,posts_page_id,posts_per_page'],
            'reading.front_page' => ['sometimes', Rule::in(['posts', 'page'])],
            'reading.front_page_id' => ['sometimes', 'nullable', 'integer', $page],
            'reading.posts_page_id' => ['sometimes', 'nullable', 'integer', $page],
            'reading.posts_per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'datetime' => ['sometimes', 'array:timezone'],
            'datetime.timezone' => ['sometimes', 'timezone:all'],
        ]);

        $values = array_filter(Arr::dot($data), fn ($value, string $key) => in_array($key, self::PUBLIC, true), ARRAY_FILTER_USE_BOTH);

        if ($values !== []) {
            $settings->setMany($values);
        }

        return $this->response();
    }

    private function response(): JsonResponse
    {
        $settings = [];

        foreach (self::PUBLIC as $key) {
            Arr::set($settings, $key, qalam_setting($key));
        }

        return response()->json(['data' => [
            'name' => SiteIdentity::title(),
            'tagline' => SiteIdentity::tagline(),
            'url' => url('/'),
            'default_locale' => Locales::default(),
            'locales' => collect(Locales::enabled())->map(fn (string $code) => ['code' => $code, 'name' => Locales::name($code), 'dir' => Locales::dir($code)])->values()->all(),
            'settings' => $settings,
        ]], options: JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
