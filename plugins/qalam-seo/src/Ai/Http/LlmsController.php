<?php

namespace QalamSeo\Ai\Http;

use App\Http\Controllers\FrontendController;
use App\Plugins\PluginManager;
use QalamSeo\Ai\Documents;
use Symfony\Component\HttpFoundation\Response;

class LlmsController
{
    public function index(): Response
    {
        FrontendController::bootLocale();

        return response(Documents::cached('index', fn () => Documents::index()), 200, ['Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'public, max-age=3600']);
    }

    public function full(): Response
    {
        abort_unless(app(PluginManager::class)->instance('qalam-seo')->setting('ai_full_text', true), 404);
        FrontendController::bootLocale();

        return response(Documents::cached('full', fn () => Documents::full()), 200, ['Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'public, max-age=3600']);
    }
}
