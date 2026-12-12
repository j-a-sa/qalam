<?php

namespace QalamSocialShare;

use App\Models\Post;
use App\Plugins\Hooks;
use App\Plugins\Plugin as BasePlugin;
use App\Plugins\PluginManager;
use Illuminate\Console\Scheduling\Schedule;
use QalamSocialShare\Auto\Outbox;
use QalamSocialShare\Auto\Reshare;
use QalamSocialShare\Auto\Sender;
use QalamSocialShare\Filament\AutoPostPage;
use QalamSocialShare\Filament\PostPanel;
use Throwable;

class Plugin extends BasePlugin
{
    public function register(): void
    {
        Hooks::filter('theme.before_content', fn (string $html, array $context = []) => in_array($this->position(), ['before', 'both'], true) ? $html.$this->buttons($context['post'] ?? null, 'inline') : $html, 30);
        Hooks::filter('theme.after_content', fn (string $html, array $context = []) => in_array($this->position(), ['after', 'both'], true) ? $this->buttons($context['post'] ?? null, 'inline').$html : $html, 5);
        Hooks::filter('theme.body_end', fn (string $html, array $context = []) => $this->position() === 'floating' ? $html.$this->buttons($context['post'] ?? null, 'floating') : $html, 60);
    }

    public function boot(): void
    {
        Hooks::action('post.published', function (Post $post) {
            try {
                Outbox::published($post, $this);
            } catch (Throwable $e) {
                report($e);
            }
        }, 50);
        Hooks::action('post.saved', function (Post $post) {
            try {
                Outbox::bulkSaved($post);
            } catch (Throwable $e) {
                report($e);
            }
        });
        Hooks::filter('admin.post_form.side', fn (array $components, string $type = Post::TYPE_POST) => [...$components, PostPanel::section($type)]);
    }

    public static function current(): ?self
    {
        $plugin = app(PluginManager::class)->instance('qalam-social-share');

        return $plugin instanceof self ? $plugin : null;
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->call(fn () => (new Sender($this))->run())->everyMinute()->name('qalam-social-share:send')->withoutOverlapping(10);
        $schedule->call(fn () => Reshare::run($this))->everyFifteenMinutes()->name('qalam-social-share:reshare')->withoutOverlapping(10);
        $schedule->call(fn () => (new Sender($this))->prune())->daily()->name('qalam-social-share:prune');
    }

    public function adminPages(): array
    {
        return [AutoPostPage::class];
    }

    private function position(): string
    {
        return in_array($this->setting('position', 'after'), ['after', 'before', 'both', 'floating'], true) ? $this->setting('position', 'after') : 'after';
    }

    public function buttons(mixed $post, string $variant): string
    {
        if (! is_array($post) || empty($post['url'])) {
            return '';
        }

        if (($post['type'] ?? Post::TYPE_POST) === Post::TYPE_PAGE && ! $this->setting('on_pages', false)) {
            return '';
        }

        $via = ltrim(trim((string) $this->setting('x_via', '')), '@');
        $buttons = [];

        foreach (Networks::selected((string) $this->setting('networks', '')) as $key) {
            $buttons[] = Networks::ALL[$key] + ['key' => $key, 'href' => Networks::url($key, $post['url'], (string) $post['title'], preg_match('/^\w{1,15}$/', $via) ? $via : '')];
        }

        return view('qalam-social-share::buttons', [
            'buttons' => $buttons,
            'variant' => $variant,
            'style' => in_array($this->setting('style', 'brand'), ['brand', 'theme', 'outline'], true) ? $this->setting('style', 'brand') : 'brand',
            'labels' => (bool) $this->setting('labels', false),
            'url' => $post['url'],
            'title' => (string) $post['title'],
        ])->render();
    }
}
