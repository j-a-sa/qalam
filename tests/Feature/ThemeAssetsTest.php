<?php

use App\Core\Settings\Settings;
use App\Themes\ThemeManager;
use Illuminate\Support\Facades\File;

beforeEach(function () {
    $this->themesDir = sys_get_temp_dir().'/qalam-themes-'.uniqid();
    $this->slug = 'asset-test-'.substr(md5(uniqid()), 0, 6);
    File::ensureDirectoryExists($this->themesDir.'/'.$this->slug.'/assets');
    File::put($this->themesDir.'/'.$this->slug.'/theme.json', json_encode(['name' => 'Asset test', 'version' => '1.0.0']));
    File::put($this->themesDir.'/'.$this->slug.'/assets/style.css', 'body{}');
});

afterEach(function () {
    File::deleteDirectory($this->themesDir);
    File::deleteDirectory(public_path('themes/'.$this->slug));
});

/** A theme manager reading themes from $dir whose publishing always fails (public/themes not writable). */
function unwritableThemes(string $dir): ThemeManager
{
    return new class(app(Settings::class), $dir) extends ThemeManager
    {
        public int $publishCalls = 0;

        public function __construct(Settings $settings, private readonly string $dir)
        {
            parent::__construct($settings);
        }

        public function directory(): string
        {
            return $this->dir;
        }

        public function publishAssets(\App\Themes\Theme $theme, bool $clean = false): bool
        {
            $this->publishCalls++;

            return false;
        }
    };
}

it('returns no themes instead of throwing when the themes folder is missing', function () {
    expect(unwritableThemes($this->themesDir.'/missing')->all())->toBe([]);
});

it('does not copy the whole theme again for every asset when public/themes is not writable', function () {
    $themes = unwritableThemes($this->themesDir);
    $theme = $themes->find($this->slug);

    foreach (range(1, 5) as $i) {
        $url = $themes->assetUrl($theme, 'style.css');
    }

    expect($themes->publishCalls)->toBe(1)
        ->and($url)->toContain('themes/'.$this->slug.'/style.css');

    // The next request does not retry right away either.
    $next = unwritableThemes($this->themesDir);
    $next->assetUrl($next->find($this->slug), 'style.css');

    expect($next->publishCalls)->toBe(0);
});

it('publishes stale assets and reports success', function () {
    $themes = new class(app(Settings::class), $this->themesDir) extends ThemeManager
    {
        public function __construct(Settings $settings, private readonly string $dir)
        {
            parent::__construct($settings);
        }

        public function directory(): string
        {
            return $this->dir;
        }
    };

    $themes->assetUrl($themes->find($this->slug), 'style.css');

    expect(File::get(public_path('themes/'.$this->slug.'/style.css')))->toBe('body{}');
});

it('lists public/themes among the folders that must be writable', function () {
    expect(config('qalam.requirements.writable'))->toContain('public/themes');
});
