<?php

use App\Models\User;

it('shows one Content model item in the menu, with types, taxonomies and fields as its tabs', function () {
    $this->actingAs(User::factory()->role('admin')->create());

    expect($this->adminNavLabels())->toContain(__('fields.hub'))
        ->not->toContain(__('fields.types'))
        ->not->toContain(__('fields.taxonomies'))
        ->not->toContain(__('fields.groups'));

    foreach (['content-types', 'taxonomies', 'field-groups'] as $page) {
        $this->get('/admin/'.$page)->assertOk()
            ->assertSee('qa-hub-tabs')
            ->assertSee('/admin/content-types')
            ->assertSee('/admin/taxonomies')
            ->assertSee('/admin/field-groups');
    }
});
