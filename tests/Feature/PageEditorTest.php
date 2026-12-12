<?php

use App\Filament\Resources\Pages\Pages\EditPage;
use App\Filament\Resources\Posts\RevisionsRelationManager;
use App\Models\Post;
use App\Models\User;
use App\Themes\ThemeManager;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = User::factory()->role('admin')->create();
});

it('lists the page templates of the default theme with translated labels', function () {
    $templates = app(ThemeManager::class)->find('qalam-default')->pageTemplates('ar');

    expect($templates)->toBe(['full' => 'عرض كامل', 'landing' => 'صفحة هبوط'])
        ->and(app(ThemeManager::class)->find('qalam-default')->pageTemplates('en'))->toBe(['full' => 'Full width', 'landing' => 'Landing page']);
});

it('offers the active theme page templates in the page editor and keeps an older value', function () {
    $page = Post::factory()->create(['type' => Post::TYPE_PAGE, 'template' => 'old-layout']);

    $this->actingAs($this->admin)->get('/admin/pages/'.$page->id.'/edit')
        ->assertOk()
        ->assertSee('عرض كامل')
        ->assertSee('صفحة هبوط')
        ->assertSee('old-layout')
        ->assertSee(__('content.page_templates.default'));
});

it('renders a page with the chosen template', function () {
    $page = Post::factory()->published()->create(['type' => Post::TYPE_PAGE, 'template' => 'full', 'slug' => 'wide-page', 'title' => 'صفحة عريضة']);

    $this->get('/wide-page')->assertOk()->assertSee('q-page--full', false)->assertSee('صفحة عريضة');
});

it('shows the custom blocks button in the editor toolbar', function () {
    $page = Post::factory()->create(['type' => Post::TYPE_PAGE]);

    Livewire::actingAs($this->admin)->test(EditPage::class, ['record' => $page->getKey()])
        ->assertSeeHtml('customBlocks');
});

it('explains an empty revision list in Arabic', function () {
    $post = Post::factory()->create();

    Livewire::actingAs($this->admin)->test(RevisionsRelationManager::class, ['ownerRecord' => $post, 'pageClass' => \App\Filament\Resources\Posts\Pages\EditPost::class])
        ->assertSee('لا توجد نسخ سابقة بعد')
        ->assertDontSee('post revisions');
});
