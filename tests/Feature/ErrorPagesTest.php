<?php

use App\Models\User;

it('shows a styled, translated not-found page with a way back to the dashboard inside the admin', function () {
    $response = $this->actingAs(User::factory()->role('admin')->create())->get('/admin/posts/999999/edit')->assertNotFound();

    expect($response->getContent())
        ->toContain(e(__('errors.titles.404')))
        ->toContain(e(__('errors.dashboard')))
        ->toContain('href="'.url('admin').'"')
        ->toContain('--accent:#0a8a9c')
        ->not->toContain('Not Found');
});

it('renders the error pages in Arabic, right to left, with a link home outside the admin', function () {
    app()->setLocale('ar');
    (new Illuminate\Foundation\Exceptions\RegisterErrorViewPaths)();

    $html = view('errors::404')->render();
    $forbidden = view('errors::403', ['exception' => new Symfony\Component\HttpKernel\Exception\HttpException(403)])->render();
    $reason = view('errors::403', ['exception' => new Symfony\Component\HttpKernel\Exception\HttpException(403, 'سبب محدد')])->render();

    expect($html)->toContain('dir="rtl"')
        ->toContain('الصفحة غير موجودة')
        ->toContain('href="'.url('/').'"')
        ->toContain('العودة إلى الصفحة الرئيسية')
        ->and($forbidden)->toContain('لا تملك صلاحية الوصول')->toContain('لا تملك صلاحية عرض هذه الصفحة.')
        ->and($reason)->toContain('سبب محدد');
});

it('has Arabic for the required mark and empty tables, and names hidden fields in the reader\'s language', function () {
    app()->setLocale('ar');

    expect(__('filament::components/required-mark.label'))->toBe('(مطلوب)')
        ->and(__('filament-tables::table.empty.heading', ['model' => 'المقالات']))->toBe('لا توجد عناصر بعد')
        ->and(__('filament-tables::table.empty.description', ['model' => 'المقالات']))->not->toBe('table.empty.description');

    $this->actingAs(User::factory()->role('admin')->create())
        ->get('/admin/posts/create')->assertOk()->assertDontSee('Featured media');
});
