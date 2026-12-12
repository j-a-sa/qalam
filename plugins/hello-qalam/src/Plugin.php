<?php

namespace HelloQalam;

use App\Models\Post;
use App\Plugins\Hooks;
use App\Plugins\Plugin as BasePlugin;
use HelloQalam\Blocks\CalloutBlock;
use HelloQalam\Filament\HelloQalamPage;
use Illuminate\Console\Scheduling\Schedule;

class Plugin extends BasePlugin
{
    public function register(): void
    {
        Hooks::action('post.published', fn (Post $post) => Greeting::query()->create([
            'post_id' => $post->id,
            'title' => $post->title,
        ]));

        Hooks::filter('post.content', function (string $html) {
            $signature = trim((string) $this->setting('signature'));

            return $signature === '' ? $html : $html.'<p class="hello-qalam-signature">'.e($signature).'</p>';
        });

        Hooks::filter('head.tags', fn (string $tags) => $tags.'<meta name="generator" content="Qalam + Hello Qalam">'."\n", 20);

        Hooks::filter('theme.context', function (array $context) {
            $color = (string) $this->setting('banner_color', '#F3A73A');

            return $context + ['hello_qalam' => [
                'greeting' => (string) $this->setting('greeting'),
                'color' => preg_match('/^#[0-9a-fA-F]{3,8}$/', $color) ? $color : '#F3A73A',
            ]];
        });

        Hooks::filter('sitemap.urls', fn (array $urls) => [...$urls, ['loc' => url('/hello-qalam'), 'lastmod' => null]]);
    }

    public function boot(): void
    {
        Hooks::doAction('hello-qalam.ready', $this);
    }

    public function activate(): void
    {
        Greeting::query()->firstOrCreate(['post_id' => null], ['title' => $this->trans('messages.installed')]);
    }

    public function deactivate(): void {}

    public function uninstall(): void {}

    public function schedule(Schedule $schedule): void
    {
        $schedule->call(function () {
            Greeting::query()
                ->where('created_at', '<', now()->subDays((int) $this->setting('keep_days', 30)))
                ->delete();
        })->daily()->name('hello-qalam:prune')->withoutOverlapping();
    }

    public function adminPages(): array
    {
        return [HelloQalamPage::class];
    }

    public function editorBlocks(): array
    {
        return [CalloutBlock::class];
    }

    public function partials(): array
    {
        return [
            'footer' => $this->setting('show_banner', true) ? 'banner.twig' : [],
        ];
    }
}
