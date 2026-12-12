<?php

use App\Core\Content\BlockCategory;
use App\Filament\Resources\Pages\Pages\CreatePage;
use App\Filament\Resources\Pages\Pages\EditPage;
use App\Filament\Resources\Posts\BlockPicker;
use App\Models\Post;
use App\Models\User;
use App\Plugins\PluginManager;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = User::factory()->role('admin')->create();
});

function editorBlockFiles(): array
{
    $files = [];

    foreach (File::directories(base_path('plugins')) as $plugin) {
        if (! is_dir($plugin.'/src')) {
            continue;
        }

        foreach (File::allFiles($plugin.'/src') as $file) {
            $source = $file->getContents();

            if (str_ends_with($file->getFilename(), 'Block.php') && ! preg_match('/^\s*abstract\s+class\s/m', $source) && preg_match('/extends\s+(RichContentCustomBlock|SectionBlock)\b/', $source)) {
                $files[basename($plugin).'/'.$file->getRelativePathname()] = $source;
            }
        }
    }

    return $files;
}

it('makes every editor block of every plugin name a known picker group', function () {
    $known = array_diff(BlockCategory::ORDER, [BlockCategory::OTHER]);
    $files = editorBlockFiles();

    expect(count($files))->toBeGreaterThan(40);

    foreach ($files as $name => $source) {
        expect(preg_match('/public static function category\(\): string\s*\{\s*return BlockCategory::([A-Z_]+);\s*\}/', $source, $found))->toBe(1, $name.' has no category()');
        expect(defined(BlockCategory::class.'::'.$found[1]))->toBeTrue($name.' names an unknown group')
            ->and(constant(BlockCategory::class.'::'.$found[1]))->toBeIn($known, $name.' is filed under Other');
    }
});

it('has an Arabic and an English name for every group and falls back to Other', function () {
    foreach (['ar', 'en'] as $locale) {
        app()->setLocale($locale);

        $labels = array_map(fn (string $key) => BlockCategory::label($key), BlockCategory::ORDER);

        expect($labels)->each->not->toStartWith('blocks.')
            ->and(count(array_unique($labels)))->toBe(count(BlockCategory::ORDER));

        foreach (BlockPicker::TOOLS as $tool) {
            expect(__('blocks.tools.'.str($tool)->replace('Block', '')->snake()))->not->toStartWith('blocks.');
        }
    }

    expect(BlockCategory::of(stdClass::class))->toBe(BlockCategory::OTHER)
        ->and(BlockCategory::of(null))->toBe(BlockCategory::OTHER);
});

it('groups the active blocks in the fixed order and keeps the flat list unchanged', function () {
    $manager = app(PluginManager::class);
    $grouped = $manager->groupedEditorBlocks();
    $order = array_map(fn (string $key) => BlockCategory::label($key), BlockCategory::ORDER);

    expect(array_keys($grouped))->toBe(array_values(array_intersect($order, array_keys($grouped))))
        ->and(array_merge(...array_values($grouped ?: [[]])))->toEqualCanonicalizing($manager->editorBlocks());

    foreach ($grouped as $blocks) {
        expect($blocks)->not->toBeEmpty();
    }
});

it('shows the renamed, searchable picker and the move and duplicate tools in the page editor', function () {
    $page = Post::factory()->create(['type' => Post::TYPE_PAGE]);

    foreach ([[EditPage::class, ['record' => $page->getKey()]], [CreatePage::class, []]] as [$class, $parameters]) {
        Livewire::actingAs($this->admin)->test($class, $parameters)
            ->assertSeeHtml('customBlocks')
            ->assertSee(__('filament-forms::components.rich_editor.tools.custom_blocks'))
            ->assertSeeHtml('moveBlockUp')
            ->assertSeeHtml('moveBlockDown')
            ->assertSeeHtml('duplicateBlock')
            ->assertSee(__('blocks.tools.move_up'))
            ->assertSee(__('blocks.tools.duplicate'));
    }

    expect(__('filament-forms::components.rich_editor.tools.custom_blocks', locale: 'ar'))->toBe('أقسام الصفحة')
        ->and(__('filament-forms::components.rich_editor.tools.custom_blocks', locale: 'en'))->toBe('Page sections');
});
