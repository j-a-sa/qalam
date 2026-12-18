---
title: "مرجع الخطافات"
description: "كل إجراء وفلتر يطلقه قلم، مع معاملاته ومثال عليه."
lang: ar
dir: rtl
slug: hooks
order: 60
generated: true
---

# مرجع الخطافات

تغيّر الإضافات والقوالب سلوك قلم عبر الخطافات. الإجراء (action) يشغّل شيفرتك في لحظة معينة (نُشرت مقالة). والفلتر (filter) يمرّر قيمة عبر شيفرتك ويستخدم ما تعيده (HTML المقالة). يُولَّد هذا الملف بالأمر php artisan qalam:docs:build، ويعرض الأمر php artisan qalam:hooks:list الخطافات نفسها مع خطافات الإضافات.

```php
use App\Plugins\Hooks;

Hooks::action('post.published', fn ($post) => logger($post->title));
Hooks::filter('post.content', fn (string $html, $post) => $html, priority: 20);
```

تُلتقط أخطاء المستمع وتُسجّل على إضافته. تحتفظ أغلب الفلاتر حينها بقيمتها السابقة، أما الفلاتر الموصوفة بأنها "عند الخطأ" فتستخدم القيمة الآمنة.

## `admin`

### `admin.categories.actions`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $actions`
- المعاملات: `Table $table`

الإجراءات الظاهرة في كل صف من قائمة التصنيفات.

```php
Hooks::filter('admin.categories.actions', function (array $actions, Table $table) {
    return $actions;
});
```

### `admin.categories.bulk_actions`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $actions`
- المعاملات: `Table $table`

الإجراءات الجماعية للصفوف المحددة في قائمة التصنيفات.

```php
Hooks::filter('admin.categories.bulk_actions', function (array $actions, Table $table) {
    return $actions;
});
```

### `admin.categories.columns`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $columns`
- المعاملات: `Table $table`

كل أعمدة الجدول في قائمة التصنيفات بلوحة التحكم.

```php
Hooks::filter('admin.categories.columns', function (array $columns, Table $table) {
    return $columns;
});
```

### `admin.categories.filters`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $filters`
- المعاملات: `Table $table`

فلاتر الجدول في قائمة التصنيفات.

```php
Hooks::filter('admin.categories.filters', function (array $filters, Table $table) {
    return $filters;
});
```

### `admin.categories.form`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $components`
- المعاملات: `Schema $schema`

كل حقول Filament في نموذج التصنيف. أضفها أو احذفها أو أعد ترتيبها.

```php
Hooks::filter('admin.categories.form', function (array $components, Schema $schema) {
    return $components;
});
```

### `admin.categories.header_actions`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $actions`
- المعاملات: `ListRecords $page`

الأزرار أعلى قائمة التصنيفات، مثل زر الإضافة.

```php
Hooks::filter('admin.categories.header_actions', function (array $actions, ListRecords $page) {
    return $actions;
});
```

### `admin.categories.query`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `Builder $query`

الاستعلام الذي تُبنى عليه قائمة التصنيفات. قيّد الصفوف أو رتّبها.

```php
Hooks::filter('admin.categories.query', function (Builder $query) {
    return $query;
});
```

### `admin.dashboard.widgets`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $widgets`

أصناف الودجات المعروضة في الصفحة الرئيسية للوحة التحكم.

```php
Hooks::filter('admin.dashboard.widgets', function (array $widgets) {
    return $widgets;
});
```

### `admin.hubs`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $hubs`

مجموعات صفحات الإدارة (المحاور) في قائمة لوحة التحكم. أضف محورًا أو صفحات إلى محور.

```php
Hooks::filter('admin.hubs', function (array $hubs) {
    return $hubs;
});
```

### `admin.media.actions`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $actions`
- المعاملات: `Table $table`

الإجراءات الظاهرة في كل صف من قائمة مكتبة الوسائط.

```php
Hooks::filter('admin.media.actions', function (array $actions, Table $table) {
    return $actions;
});
```

### `admin.media.bulk_actions`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $actions`
- المعاملات: `Table $table`

الإجراءات الجماعية للصفوف المحددة في قائمة مكتبة الوسائط.

```php
Hooks::filter('admin.media.bulk_actions', function (array $actions, Table $table) {
    return $actions;
});
```

### `admin.media.columns`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $columns`
- المعاملات: `Table $table`

كل أعمدة الجدول في قائمة مكتبة الوسائط بلوحة التحكم.

```php
Hooks::filter('admin.media.columns', function (array $columns, Table $table) {
    return $columns;
});
```

### `admin.media.filters`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $filters`
- المعاملات: `Table $table`

فلاتر الجدول في قائمة مكتبة الوسائط.

```php
Hooks::filter('admin.media.filters', function (array $filters, Table $table) {
    return $filters;
});
```

### `admin.media.form`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $components`
- المعاملات: `Schema $schema`

كل حقول Filament في نموذج الوسائط. أضفها أو احذفها أو أعد ترتيبها.

```php
Hooks::filter('admin.media.form', function (array $components, Schema $schema) {
    return $components;
});
```

### `admin.media.header_actions`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $actions`
- المعاملات: `ListRecords $page`

الأزرار أعلى قائمة مكتبة الوسائط، مثل زر الإضافة.

```php
Hooks::filter('admin.media.header_actions', function (array $actions, ListRecords $page) {
    return $actions;
});
```

### `admin.media.query`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `Builder $query`

الاستعلام الذي تُبنى عليه قائمة مكتبة الوسائط. قيّد الصفوف أو رتّبها.

```php
Hooks::filter('admin.media.query', function (Builder $query) {
    return $query;
});
```

### `admin.menus.actions`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $actions`
- المعاملات: `Table $table`

الإجراءات الظاهرة في كل صف من قائمة القوائم.

```php
Hooks::filter('admin.menus.actions', function (array $actions, Table $table) {
    return $actions;
});
```

### `admin.menus.bulk_actions`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $actions`
- المعاملات: `Table $table`

الإجراءات الجماعية للصفوف المحددة في قائمة القوائم.

```php
Hooks::filter('admin.menus.bulk_actions', function (array $actions, Table $table) {
    return $actions;
});
```

### `admin.menus.columns`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $columns`
- المعاملات: `Table $table`

كل أعمدة الجدول في قائمة القوائم بلوحة التحكم.

```php
Hooks::filter('admin.menus.columns', function (array $columns, Table $table) {
    return $columns;
});
```

### `admin.menus.filters`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $filters`
- المعاملات: `Table $table`

فلاتر الجدول في قائمة القوائم.

```php
Hooks::filter('admin.menus.filters', function (array $filters, Table $table) {
    return $filters;
});
```

### `admin.menus.form`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $components`
- المعاملات: `Schema $schema`

كل حقول Filament في نموذج القائمة. أضفها أو احذفها أو أعد ترتيبها.

```php
Hooks::filter('admin.menus.form', function (array $components, Schema $schema) {
    return $components;
});
```

### `admin.menus.header_actions`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $actions`
- المعاملات: `ListRecords $page`

الأزرار أعلى قائمة القوائم، مثل زر الإضافة.

```php
Hooks::filter('admin.menus.header_actions', function (array $actions, ListRecords $page) {
    return $actions;
});
```

### `admin.menus.query`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `Builder $query`

الاستعلام الذي تُبنى عليه قائمة القوائم. قيّد الصفوف أو رتّبها.

```php
Hooks::filter('admin.menus.query', function (Builder $query) {
    return $query;
});
```

### `admin.mfa_required`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `bool $required`
- المعاملات: `User $user`

أعد true لإلزام هذا المستخدم بإعداد التحقق بخطوتين قبل استخدام لوحة التحكم. عند الخطأ يُلزَم به.

```php
Hooks::filter('admin.mfa_required', function (bool $required, User $user) {
    return $required;
});
```

### `admin.navigation.groups`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $groups`

مجموعات القائمة الجانبية في لوحة التحكم جاهزة للعرض.

```php
Hooks::filter('admin.navigation.groups', function (array $groups) {
    return $groups;
});
```

### `admin.navigation.items`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $items`

كل عناصر القائمة الجانبية في لوحة التحكم قبل تجميعها. أضف عناصر أو أخفها أو عدّلها.

```php
Hooks::filter('admin.navigation.items', function (array $items) {
    return $items;
});
```

### `admin.pages.actions`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $actions`
- المعاملات: `Table $table`

الإجراءات الظاهرة في كل صف من قائمة الصفحات.

```php
Hooks::filter('admin.pages.actions', function (array $actions, Table $table) {
    return $actions;
});
```

### `admin.pages.bulk_actions`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $actions`
- المعاملات: `Table $table`

الإجراءات الجماعية للصفوف المحددة في قائمة الصفحات.

```php
Hooks::filter('admin.pages.bulk_actions', function (array $actions, Table $table) {
    return $actions;
});
```

### `admin.pages.columns`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $columns`
- المعاملات: `Table $table`

كل أعمدة الجدول في قائمة الصفحات بلوحة التحكم.

```php
Hooks::filter('admin.pages.columns', function (array $columns, Table $table) {
    return $columns;
});
```

### `admin.pages.filters`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $filters`
- المعاملات: `Table $table`

فلاتر الجدول في قائمة الصفحات.

```php
Hooks::filter('admin.pages.filters', function (array $filters, Table $table) {
    return $filters;
});
```

### `admin.pages.form`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $components`
- المعاملات: `Schema $schema`

كل حقول Filament في محرر الصفحات. أضفها أو احذفها أو أعد ترتيبها.

```php
Hooks::filter('admin.pages.form', function (array $components, Schema $schema) {
    return $components;
});
```

### `admin.pages.header_actions`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $actions`
- المعاملات: `ListRecords $page`

الأزرار أعلى قائمة الصفحات، مثل زر الإضافة.

```php
Hooks::filter('admin.pages.header_actions', function (array $actions, ListRecords $page) {
    return $actions;
});
```

### `admin.pages.query`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `Builder $query`

الاستعلام الذي تُبنى عليه قائمة الصفحات. قيّد الصفوف أو رتّبها.

```php
Hooks::filter('admin.pages.query', function (Builder $query) {
    return $query;
});
```

### `admin.post_form.main`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $components`
- المعاملات: `string $type`

حقول Filament إضافية أسفل محرر المقالات والصفحات.

```php
Hooks::filter('admin.post_form.main', function (array $components, string $type) {
    return $components;
});
```

### `admin.post_form.side`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $components`
- المعاملات: `string $type`

حقول Filament إضافية في الشريط الجانبي للمحرر.

```php
Hooks::filter('admin.post_form.side', function (array $components, string $type) {
    return $components;
});
```

### `admin.post_table.actions`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $actions`
- المعاملات: `string $type`

إجراءات إضافية لكل صف في قوائم المقالات والصفحات.

```php
Hooks::filter('admin.post_table.actions', function (array $actions, string $type) {
    return $actions;
});
```

### `admin.post_table.columns`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $columns`
- المعاملات: `string $type`

أعمدة إضافية في قوائم المقالات والصفحات.

```php
Hooks::filter('admin.post_table.columns', function (array $columns, string $type) {
    return $columns;
});
```

### `admin.posts.actions`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $actions`
- المعاملات: `Table $table`

الإجراءات الظاهرة في كل صف من قائمة المقالات.

```php
Hooks::filter('admin.posts.actions', function (array $actions, Table $table) {
    return $actions;
});
```

### `admin.posts.bulk_actions`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $actions`
- المعاملات: `Table $table`

الإجراءات الجماعية للصفوف المحددة في قائمة المقالات.

```php
Hooks::filter('admin.posts.bulk_actions', function (array $actions, Table $table) {
    return $actions;
});
```

### `admin.posts.columns`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $columns`
- المعاملات: `Table $table`

كل أعمدة الجدول في قائمة المقالات بلوحة التحكم.

```php
Hooks::filter('admin.posts.columns', function (array $columns, Table $table) {
    return $columns;
});
```

### `admin.posts.filters`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $filters`
- المعاملات: `Table $table`

فلاتر الجدول في قائمة المقالات.

```php
Hooks::filter('admin.posts.filters', function (array $filters, Table $table) {
    return $filters;
});
```

### `admin.posts.form`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $components`
- المعاملات: `Schema $schema`

كل حقول Filament في محرر المقالات. أضفها أو احذفها أو أعد ترتيبها.

```php
Hooks::filter('admin.posts.form', function (array $components, Schema $schema) {
    return $components;
});
```

### `admin.posts.header_actions`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $actions`
- المعاملات: `ListRecords $page`

الأزرار أعلى قائمة المقالات، مثل زر الإضافة.

```php
Hooks::filter('admin.posts.header_actions', function (array $actions, ListRecords $page) {
    return $actions;
});
```

### `admin.posts.query`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `Builder $query`

الاستعلام الذي تُبنى عليه قائمة المقالات. قيّد الصفوف أو رتّبها.

```php
Hooks::filter('admin.posts.query', function (Builder $query) {
    return $query;
});
```

### `admin.roles.actions`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $actions`
- المعاملات: `Table $table`

الإجراءات الظاهرة في كل صف من قائمة الأدوار.

```php
Hooks::filter('admin.roles.actions', function (array $actions, Table $table) {
    return $actions;
});
```

### `admin.roles.bulk_actions`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $actions`
- المعاملات: `Table $table`

الإجراءات الجماعية للصفوف المحددة في قائمة الأدوار.

```php
Hooks::filter('admin.roles.bulk_actions', function (array $actions, Table $table) {
    return $actions;
});
```

### `admin.roles.columns`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $columns`
- المعاملات: `Table $table`

كل أعمدة الجدول في قائمة الأدوار بلوحة التحكم.

```php
Hooks::filter('admin.roles.columns', function (array $columns, Table $table) {
    return $columns;
});
```

### `admin.roles.filters`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $filters`
- المعاملات: `Table $table`

فلاتر الجدول في قائمة الأدوار.

```php
Hooks::filter('admin.roles.filters', function (array $filters, Table $table) {
    return $filters;
});
```

### `admin.roles.form`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $components`
- المعاملات: `Schema $schema`

كل حقول Filament في نموذج الدور. أضفها أو احذفها أو أعد ترتيبها.

```php
Hooks::filter('admin.roles.form', function (array $components, Schema $schema) {
    return $components;
});
```

### `admin.roles.header_actions`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $actions`
- المعاملات: `ListRecords $page`

الأزرار أعلى قائمة الأدوار، مثل زر الإضافة.

```php
Hooks::filter('admin.roles.header_actions', function (array $actions, ListRecords $page) {
    return $actions;
});
```

### `admin.roles.query`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `Builder $query`

الاستعلام الذي تُبنى عليه قائمة الأدوار. قيّد الصفوف أو رتّبها.

```php
Hooks::filter('admin.roles.query', function (Builder $query) {
    return $query;
});
```

### `admin.tags.actions`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $actions`
- المعاملات: `Table $table`

الإجراءات الظاهرة في كل صف من قائمة الوسوم.

```php
Hooks::filter('admin.tags.actions', function (array $actions, Table $table) {
    return $actions;
});
```

### `admin.tags.bulk_actions`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $actions`
- المعاملات: `Table $table`

الإجراءات الجماعية للصفوف المحددة في قائمة الوسوم.

```php
Hooks::filter('admin.tags.bulk_actions', function (array $actions, Table $table) {
    return $actions;
});
```

### `admin.tags.columns`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $columns`
- المعاملات: `Table $table`

كل أعمدة الجدول في قائمة الوسوم بلوحة التحكم.

```php
Hooks::filter('admin.tags.columns', function (array $columns, Table $table) {
    return $columns;
});
```

### `admin.tags.filters`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $filters`
- المعاملات: `Table $table`

فلاتر الجدول في قائمة الوسوم.

```php
Hooks::filter('admin.tags.filters', function (array $filters, Table $table) {
    return $filters;
});
```

### `admin.tags.form`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $components`
- المعاملات: `Schema $schema`

كل حقول Filament في نموذج الوسم. أضفها أو احذفها أو أعد ترتيبها.

```php
Hooks::filter('admin.tags.form', function (array $components, Schema $schema) {
    return $components;
});
```

### `admin.tags.header_actions`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $actions`
- المعاملات: `ListRecords $page`

الأزرار أعلى قائمة الوسوم، مثل زر الإضافة.

```php
Hooks::filter('admin.tags.header_actions', function (array $actions, ListRecords $page) {
    return $actions;
});
```

### `admin.tags.query`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `Builder $query`

الاستعلام الذي تُبنى عليه قائمة الوسوم. قيّد الصفوف أو رتّبها.

```php
Hooks::filter('admin.tags.query', function (Builder $query) {
    return $query;
});
```

### `admin.users.actions`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $actions`
- المعاملات: `Table $table`

الإجراءات الظاهرة في كل صف من قائمة المستخدمين.

```php
Hooks::filter('admin.users.actions', function (array $actions, Table $table) {
    return $actions;
});
```

### `admin.users.bulk_actions`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $actions`
- المعاملات: `Table $table`

الإجراءات الجماعية للصفوف المحددة في قائمة المستخدمين.

```php
Hooks::filter('admin.users.bulk_actions', function (array $actions, Table $table) {
    return $actions;
});
```

### `admin.users.columns`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $columns`
- المعاملات: `Table $table`

كل أعمدة الجدول في قائمة المستخدمين بلوحة التحكم.

```php
Hooks::filter('admin.users.columns', function (array $columns, Table $table) {
    return $columns;
});
```

### `admin.users.filters`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $filters`
- المعاملات: `Table $table`

فلاتر الجدول في قائمة المستخدمين.

```php
Hooks::filter('admin.users.filters', function (array $filters, Table $table) {
    return $filters;
});
```

### `admin.users.form`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $components`
- المعاملات: `Schema $schema`

كل حقول Filament في نموذج المستخدم. أضفها أو احذفها أو أعد ترتيبها.

```php
Hooks::filter('admin.users.form', function (array $components, Schema $schema) {
    return $components;
});
```

### `admin.users.header_actions`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $actions`
- المعاملات: `ListRecords $page`

الأزرار أعلى قائمة المستخدمين، مثل زر الإضافة.

```php
Hooks::filter('admin.users.header_actions', function (array $actions, ListRecords $page) {
    return $actions;
});
```

### `admin.users.query`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `Builder $query`

الاستعلام الذي تُبنى عليه قائمة المستخدمين. قيّد الصفوف أو رتّبها.

```php
Hooks::filter('admin.users.query', function (Builder $query) {
    return $query;
});
```

## `ai`

### `ai.in_use`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `bool $inUse`

أعد true إذا كانت إضافتك تستخدم اتصال الذكاء الاصطناعي في الموقع، لتبقى إعداداته ظاهرة.

```php
Hooks::filter('ai.in_use', function (bool $inUse) {
    return $inUse;
});
```

## `api`

### `api.abilities`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $abilities`

صلاحيات إضافية لمفاتيح الواجهة البرمجية، بالصيغة الاسم => العنوان.

```php
Hooks::filter('api.abilities', function (array $abilities) {
    return $abilities;
});
```

### `api.response.{resource}`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $data`
- المعاملات: `Model $model`, `Request $request`

المصفوفة التي يعيدها مورد واحد في الواجهة البرمجية: مقالة أو صفحة أو تصنيف أو وسم أو وسائط أو مستخدم أو قائمة أو مراجعة.

```php
Hooks::filter('api.response.post', function (array $data, Model $model, Request $request) {
    return $data;
});
```

### `api.webhook_events`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $events`

أحداث Webhook إضافية بالصيغة الحدث => العنوان. أرسلها بـ Webhooks::dispatch().

```php
Hooks::filter('api.webhook_events', function (array $events) {
    return $events;
});
```

## `appearance`

### `appearance.theme.activated`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `Theme $theme`

يعمل بعد أن يصبح القالب هو القالب المفعّل.

```php
Hooks::action('appearance.theme.activated', function (Theme $theme) {
    logger('appearance.theme.activated');
});
```

### `appearance.theme.activating`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `Theme $theme`

يعمل قبل أن يصبح القالب هو القالب المفعّل.

```php
Hooks::action('appearance.theme.activating', function (Theme $theme) {
    logger('appearance.theme.activating');
});
```

### `appearance.theme.deleted`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `string $slug`

يعمل بعد حذف قالب.

```php
Hooks::action('appearance.theme.deleted', function (string $slug) {
    logger('appearance.theme.deleted');
});
```

### `appearance.theme.deleting`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `string $slug`

يعمل قبل حذف قالب.

```php
Hooks::action('appearance.theme.deleting', function (string $slug) {
    logger('appearance.theme.deleting');
});
```

### `appearance.theme.installed`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `string $slug`, `string $version`

يعمل بعد تثبيت قالب جديد.

```php
Hooks::action('appearance.theme.installed', function (string $slug, string $version) {
    logger('appearance.theme.installed');
});
```

### `appearance.theme.installing`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `string $slug`, `string $version`

يعمل قبل تثبيت ملفات قالب جديد.

```php
Hooks::action('appearance.theme.installing', function (string $slug, string $version) {
    logger('appearance.theme.installing');
});
```

### `appearance.theme.rolled_back`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `string $slug`, `string $version`

يعمل بعد إرجاع قالب إلى إصداره السابق.

```php
Hooks::action('appearance.theme.rolled_back', function (string $slug, string $version) {
    logger('appearance.theme.rolled_back');
});
```

### `appearance.theme.rolling_back`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `string $slug`, `string $version`

يعمل قبل إرجاع قالب إلى إصداره السابق.

```php
Hooks::action('appearance.theme.rolling_back', function (string $slug, string $version) {
    logger('appearance.theme.rolling_back');
});
```

### `appearance.theme.updated`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `string $slug`, `string $version`

يعمل بعد تحديث قالب.

```php
Hooks::action('appearance.theme.updated', function (string $slug, string $version) {
    logger('appearance.theme.updated');
});
```

### `appearance.theme.updating`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `string $slug`, `string $version`

يعمل قبل استبدال قالب مثبت بإصدار أحدث.

```php
Hooks::action('appearance.theme.updating', function (string $slug, string $version) {
    logger('appearance.theme.updating');
});
```

## `audit`

### `audit.entry`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $entry`

سجل التدقيق (الإجراء والمستخدم والمصدر والعنصر والخصائص والتغييرات وعنوان IP) قبل حفظه. كلمات المرور والرموز مُخفاة مسبقاً. أعد مصفوفة فارغة لتخطيه.

```php
Hooks::filter('audit.entry', function (array $entry) {
    return $entry;
});
```

### `audit.quiet_models`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $classes`

أصناف النماذج التي لا يُسجَّل إنشاؤها وتعديلها وحذفها في سجل التدقيق، مثل العدادات والتخزين المؤقت.

```php
Hooks::filter('audit.quiet_models', function (array $classes) {
    return $classes;
});
```

## `backups`

### `backups.remotes`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $remotes`

وجهات نسخ احتياطي إضافية: المفتاح => [label وmake (دالة تعيد Remote) وsettings (رابط اختياري)]. لا تحل محل ftp أو sftp أو s3.

```php
Hooks::filter('backups.remotes', function (array $remotes) {
    return $remotes;
});
```

## `business`

### `business.currency`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `string $code`

رمز العملة (ISO) الذي يستخدمه الموقع للأسعار.

```php
Hooks::filter('business.currency', function (string $code) {
    return $code;
});
```

### `business.vat`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $vat`

إعدادات ضريبة القيمة المضافة: التسجيل والنسبة وهل الأسعار شاملة.

```php
Hooks::filter('business.vat', function (array $vat) {
    return $vat;
});
```

## `cache`

### `cache.objects.flushed`

- النوع: إجراء
- منذ: 1.0.0

يعمل بعد إبطال كل مجموعات كاش الكائنات (الإعدادات والقوائم والتصنيفات والأجزاء والمستندات).

```php
Hooks::action('cache.objects.flushed', function () {
    logger('cache.objects.flushed');
});
```

### `cache.objects.forgotten`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `string $group`

يعمل بعد إبطال مجموعة واحدة من كاش الكائنات.

```php
Hooks::action('cache.objects.forgotten', function (string $group) {
    logger('cache.objects.forgotten');
});
```

### `cache.page.forgotten`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `string $uri`

يعمل بعد حذف النسخ المخزنة لعنوان واحد.

```php
Hooks::action('cache.page.forgotten', function (string $uri) {
    logger('cache.page.forgotten');
});
```

### `cache.site.flushed`

- النوع: إجراء
- منذ: 1.0.0

يعمل بعد تفريغ كاش الصفحات بالكامل. امسح كاش إضافتك هنا.

```php
Hooks::action('cache.site.flushed', function () {
    logger('cache.site.flushed');
});
```

### `cache.site.flushing`

- النوع: إجراء
- منذ: 1.0.0

يعمل قبل تفريغ كاش الصفحات بالكامل.

```php
Hooks::action('cache.site.flushing', function () {
    logger('cache.site.flushing');
});
```

### `cache.store.cleared`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `string $target`, `array $cleared`

يعمل بعد انتهاء أداة مسح الكاش، مع أنواع الكاش التي مسحتها.

```php
Hooks::action('cache.store.cleared', function (string $target, array $cleared) {
    logger('cache.store.cleared');
});
```

### `cache.store.clearing`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `string $target`

يعمل قبل أن تمسح أداة مسح الكاش نوعًا منه (التطبيق أو العروض أو المسارات أو الإعدادات أو الكل).

```php
Hooks::action('cache.store.clearing', function (string $target) {
    logger('cache.store.clearing');
});
```

## `content`

### `content.blocks`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `string $html`

يحوّل عناصر الكتل (النماذج والمعارض ونماذج الاشتراك وما شابهها) إلى HTML. لا يرتبط بمقالة: يعمل داخل post.content بالأولوية 15 وعلى رأس الموقع وتذييله المبنيين من الأقسام. ضع ما يعتمد على مقالة، كالإعلانات وفحص الوصول، على post.content بدلاً منه.

```php
Hooks::filter('content.blocks', function (string $html) {
    return $html;
});
```

### `content.category.created`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `Category $category`

يعمل بعد إنشاء تصنيف.

```php
Hooks::action('content.category.created', function (Category $category) {
    logger('content.category.created');
});
```

### `content.category.creating`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `Category $category`

يعمل قبل إنشاء تصنيف.

```php
Hooks::action('content.category.creating', function (Category $category) {
    logger('content.category.creating');
});
```

### `content.category.deleted`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `Category $category`

يعمل بعد حذف تصنيف.

```php
Hooks::action('content.category.deleted', function (Category $category) {
    logger('content.category.deleted');
});
```

### `content.category.deleting`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `Category $category`

يعمل قبل حذف تصنيف.

```php
Hooks::action('content.category.deleting', function (Category $category) {
    logger('content.category.deleting');
});
```

### `content.category.updated`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `Category $category`

يعمل بعد حفظ تغييرات تصنيف.

```php
Hooks::action('content.category.updated', function (Category $category) {
    logger('content.category.updated');
});
```

### `content.category.updating`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `Category $category`

يعمل قبل حفظ تغييرات تصنيف.

```php
Hooks::action('content.category.updating', function (Category $category) {
    logger('content.category.updating');
});
```

### `content.field_group.deleted`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `FieldGroup $group`

يعمل بعد حذف مجموعة حقول.

```php
Hooks::action('content.field_group.deleted', function (FieldGroup $group) {
    logger('content.field_group.deleted');
});
```

### `content.field_group.saved`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `FieldGroup $group`

يعمل بعد حفظ مجموعة حقول، عند الإنشاء أو التعديل.

```php
Hooks::action('content.field_group.saved', function (FieldGroup $group) {
    logger('content.field_group.saved');
});
```

### `content.fields.saved`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `Post $post`, `array $values`

يعمل بعد حفظ قيم الحقول المخصصة لمقالة.

```php
Hooks::action('content.fields.saved', function (Post $post, array $values) {
    logger('content.fields.saved');
});
```

### `content.fields.saving`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $values`
- المعاملات: `Post $post`

قيم الحقول المخصصة قبل حفظها لمقالة. تُفحص القيم مرة أخرى بعد الفلتر.

```php
Hooks::filter('content.fields.saving', function (array $values, Post $post) {
    return $values;
});
```

### `content.menu.deleted`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `Menu $menu`

يعمل بعد حذف قائمة تنقل.

```php
Hooks::action('content.menu.deleted', function (Menu $menu) {
    logger('content.menu.deleted');
});
```

### `content.menu.saved`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `Menu $menu`

يعمل بعد حفظ قائمة تنقل، عند الإنشاء أو التعديل.

```php
Hooks::action('content.menu.saved', function (Menu $menu) {
    logger('content.menu.saved');
});
```

### `content.menu_item.deleted`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `MenuItem $item`

يعمل بعد حذف عنصر في قائمة تنقل.

```php
Hooks::action('content.menu_item.deleted', function (MenuItem $item) {
    logger('content.menu_item.deleted');
});
```

### `content.menu_item.saved`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `MenuItem $item`

يعمل بعد حفظ عنصر في قائمة تنقل، عند الإنشاء أو التعديل.

```php
Hooks::action('content.menu_item.saved', function (MenuItem $item) {
    logger('content.menu_item.saved');
});
```

### `content.post.created`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `Post $post`, `string $type`

يعمل بعد أول حفظ لمقالة أو صفحة أو عنصر.

```php
Hooks::action('content.post.created', function (Post $post, string $type) {
    logger('content.post.created');
});
```

### `content.post.creating`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `Post $post`, `string $type`

يعمل قبل أول حفظ لمقالة أو صفحة أو عنصر. غيّر الخصائص هنا.

```php
Hooks::action('content.post.creating', function (Post $post, string $type) {
    logger('content.post.creating');
});
```

### `content.post.deleting`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `Post $post`, `string $type`

يعمل قبل نقل مقالة أو صفحة أو عنصر إلى المهملات أو حذفه.

```php
Hooks::action('content.post.deleting', function (Post $post, string $type) {
    logger('content.post.deleting');
});
```

### `content.post.duplicating`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `Post $post`

يعمل قبل تكرار مقالة أو صفحة.

```php
Hooks::action('content.post.duplicating', function (Post $post) {
    logger('content.post.duplicating');
});
```

### `content.post.force_deleted`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `Post $post`, `string $type`

يعمل بعد حذف مقالة أو صفحة أو عنصر نهائيًا.

```php
Hooks::action('content.post.force_deleted', function (Post $post, string $type) {
    logger('content.post.force_deleted');
});
```

### `content.post.publishing`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `Post $post`, `string $type`

يعمل أثناء حفظ مقالة أو صفحة أو عنصر منشورًا، قبل الحفظ.

```php
Hooks::action('content.post.publishing', function (Post $post, string $type) {
    logger('content.post.publishing');
});
```

### `content.post.restored`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `Post $post`, `string $type`

يعمل بعد استعادة مقالة أو صفحة أو عنصر من المهملات.

```php
Hooks::action('content.post.restored', function (Post $post, string $type) {
    logger('content.post.restored');
});
```

### `content.post.restoring`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `Post $post`, `string $type`

يعمل قبل استعادة مقالة أو صفحة أو عنصر من المهملات.

```php
Hooks::action('content.post.restoring', function (Post $post, string $type) {
    logger('content.post.restoring');
});
```

### `content.post.scheduled`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `Post $post`, `string $type`

يعمل أثناء حفظ مقالة أو صفحة أو عنصر مجدولًا للنشر لاحقًا.

```php
Hooks::action('content.post.scheduled', function (Post $post, string $type) {
    logger('content.post.scheduled');
});
```

### `content.post.translated`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `Post $translation`, `Post $source`, `string $locale`

يعمل بعد إنشاء نسخة مترجمة من مقالة.

```php
Hooks::action('content.post.translated', function (Post $translation, Post $source, string $locale) {
    logger('content.post.translated');
});
```

### `content.post.translating`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `Post $post`, `string $locale`

يعمل قبل إنشاء نسخة مترجمة من مقالة.

```php
Hooks::action('content.post.translating', function (Post $post, string $locale) {
    logger('content.post.translating');
});
```

### `content.post.translation_linked`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `Post $post`, `Post $translation`

يعمل بعد ربط مقالتين بوصفهما ترجمتين لبعضهما.

```php
Hooks::action('content.post.translation_linked', function (Post $post, Post $translation) {
    logger('content.post.translation_linked');
});
```

### `content.post.translation_unlinked`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `Post $post`

يعمل بعد فصل مقالة عن مجموعة ترجماتها.

```php
Hooks::action('content.post.translation_unlinked', function (Post $post) {
    logger('content.post.translation_unlinked');
});
```

### `content.post.trashed`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `Post $post`, `string $type`

يعمل بعد نقل مقالة أو صفحة أو عنصر إلى المهملات.

```php
Hooks::action('content.post.trashed', function (Post $post, string $type) {
    logger('content.post.trashed');
});
```

### `content.post.unpublished`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `Post $post`, `string $type`

يعمل أثناء حفظ مقالة أو صفحة أو عنصر منشور بحالة غير منشورة.

```php
Hooks::action('content.post.unpublished', function (Post $post, string $type) {
    logger('content.post.unpublished');
});
```

### `content.post.updating`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `Post $post`, `string $type`

يعمل قبل حفظ تغييرات مقالة أو صفحة أو عنصر.

```php
Hooks::action('content.post.updating', function (Post $post, string $type) {
    logger('content.post.updating');
});
```

### `content.revision.restored`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `Post $post`, `PostRevision $revision`

يعمل بعد استعادة مقالة من مراجعة.

```php
Hooks::action('content.revision.restored', function (Post $post, PostRevision $revision) {
    logger('content.revision.restored');
});
```

### `content.revision.restoring`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `Post $post`, `PostRevision $revision`

يعمل قبل استعادة مقالة من مراجعة.

```php
Hooks::action('content.revision.restoring', function (Post $post, PostRevision $revision) {
    logger('content.revision.restoring');
});
```

### `content.tag.created`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `Tag $tag`

يعمل بعد إنشاء وسم.

```php
Hooks::action('content.tag.created', function (Tag $tag) {
    logger('content.tag.created');
});
```

### `content.tag.creating`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `Tag $tag`

يعمل قبل إنشاء وسم.

```php
Hooks::action('content.tag.creating', function (Tag $tag) {
    logger('content.tag.creating');
});
```

### `content.tag.deleted`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `Tag $tag`

يعمل بعد حذف وسم.

```php
Hooks::action('content.tag.deleted', function (Tag $tag) {
    logger('content.tag.deleted');
});
```

### `content.tag.deleting`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `Tag $tag`

يعمل قبل حذف وسم.

```php
Hooks::action('content.tag.deleting', function (Tag $tag) {
    logger('content.tag.deleting');
});
```

### `content.tag.updated`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `Tag $tag`

يعمل بعد حفظ تغييرات وسم.

```php
Hooks::action('content.tag.updated', function (Tag $tag) {
    logger('content.tag.updated');
});
```

### `content.tag.updating`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `Tag $tag`

يعمل قبل حفظ تغييرات وسم.

```php
Hooks::action('content.tag.updating', function (Tag $tag) {
    logger('content.tag.updating');
});
```

### `content.taxonomy.deleted`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `Taxonomy $taxonomy`

يعمل بعد حذف تصنيف مخصص.

```php
Hooks::action('content.taxonomy.deleted', function (Taxonomy $taxonomy) {
    logger('content.taxonomy.deleted');
});
```

### `content.taxonomy.saved`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `Taxonomy $taxonomy`

يعمل بعد حفظ تصنيف مخصص، عند الإنشاء أو التعديل.

```php
Hooks::action('content.taxonomy.saved', function (Taxonomy $taxonomy) {
    logger('content.taxonomy.saved');
});
```

### `content.term.created`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `Term $term`

يعمل بعد إنشاء عنصر في تصنيف مخصص.

```php
Hooks::action('content.term.created', function (Term $term) {
    logger('content.term.created');
});
```

### `content.term.deleted`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `Term $term`

يعمل بعد حذف عنصر في تصنيف مخصص.

```php
Hooks::action('content.term.deleted', function (Term $term) {
    logger('content.term.deleted');
});
```

### `content.term.updated`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `Term $term`

يعمل بعد تعديل عنصر في تصنيف مخصص.

```php
Hooks::action('content.term.updated', function (Term $term) {
    logger('content.term.updated');
});
```

### `content.type.deleted`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `ContentType $type`

يعمل بعد حذف نوع محتوى.

```php
Hooks::action('content.type.deleted', function (ContentType $type) {
    logger('content.type.deleted');
});
```

### `content.type.saved`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `ContentType $type`

يعمل بعد حفظ نوع محتوى، عند الإنشاء أو التعديل.

```php
Hooks::action('content.type.saved', function (ContentType $type) {
    logger('content.type.saved');
});
```

## `customers`

### `customers.records`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $records`

سجلات العملاء التي جمعتها إضافتك (الاسم والبريد والجوال والوقت)، وتُدمج في صفحة العملاء.

```php
Hooks::filter('customers.records', function (array $records) {
    return $records;
});
```

### `customers.sources`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $sources`

أسماء مصادر العملاء. تظهر صفحة العملاء فقط عند وجود مصدر.

```php
Hooks::filter('customers.sources', function (array $sources) {
    return $sources;
});
```

## `dashboard`

### `dashboard.actions`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $actions`

أزرار الإجراءات السريعة في بطاقة الترحيب: العنوان والرابط والأيقونة والترتيب.

```php
Hooks::filter('dashboard.actions', function (array $actions) {
    return $actions;
});
```

### `dashboard.metrics`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $metrics`

أرقام إضافية في لوحة التحكم.

```php
Hooks::filter('dashboard.metrics', function (array $metrics) {
    return $metrics;
});
```

## `display`

### `display.404.context`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $context`
- المعاملات: `Request $request`

كل متغيرات القالب في صفحة الخطأ 404. أضف مفاتيحك.

```php
Hooks::filter('display.404.context', function (array $context, Request $request) {
    return $context;
});
```

### `display.author.context`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $context`
- المعاملات: `User $author`

كل متغيرات القالب في أرشيف الكاتب. أضف مفاتيحك.

```php
Hooks::filter('display.author.context', function (array $context, User $author) {
    return $context;
});
```

### `display.category.context`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $context`
- المعاملات: `Category $category`

كل متغيرات القالب في أرشيف التصنيف. أضف مفاتيحك.

```php
Hooks::filter('display.category.context', function (array $context, Category $category) {
    return $context;
});
```

### `display.home.context`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $context`
- المعاملات: `?Post $postsPage`

كل متغيرات القالب في الصفحة الرئيسية أو صفحة المقالات. أضف مفاتيحك.

```php
Hooks::filter('display.home.context', function (array $context, ?Post $postsPage) {
    return $context;
});
```

### `display.image.data`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $image`
- المعاملات: `Media $media`

الصورة كما تصل إلى القالب (الرابط وsrcset والنص البديل والأبعاد).

```php
Hooks::filter('display.image.data', function (array $image, Media $media) {
    return $image;
});
```

### `display.page.context`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $context`
- المعاملات: `Post $page`

كل متغيرات القالب في الصفحة. أضف مفاتيحك.

```php
Hooks::filter('display.page.context', function (array $context, Post $page) {
    return $context;
});
```

### `display.pagination.data`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $pagination`
- المعاملات: `LengthAwarePaginator $paginator`

بيانات ترقيم الصفحات في صفحة القوائم.

```php
Hooks::filter('display.pagination.data', function (array $pagination, LengthAwarePaginator $paginator) {
    return $pagination;
});
```

### `display.post.author`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `?array $author`
- المعاملات: `Post $post`

اسم الكاتب ورابطه في القالب، أو null.

```php
Hooks::filter('display.post.author', function (?array $author, Post $post) {
    return $author;
});
```

### `display.post.excerpt`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `string $excerpt`
- المعاملات: `Post $post`

المقتطف الذي يعرضه القالب، مكتوبًا أو مأخوذًا من المحتوى.

```php
Hooks::filter('display.post.excerpt', function (string $excerpt, Post $post) {
    return $excerpt;
});
```

### `display.post.title`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `string $title`
- المعاملات: `Post $post`

عنوان المقالة الذي يعرضه القالب.

```php
Hooks::filter('display.post.title', function (string $title, Post $post) {
    return $title;
});
```

### `display.search.context`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $context`
- المعاملات: `string $query`

كل متغيرات القالب في نتائج البحث. أضف مفاتيحك.

```php
Hooks::filter('display.search.context', function (array $context, string $query) {
    return $context;
});
```

### `display.search.filters`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $filters`
- المعاملات: `array $selected`

فلاتر البحث المعروضة للقالب: الأنواع والتصنيفات والتواريخ.

```php
Hooks::filter('display.search.filters', function (array $filters, array $selected) {
    return $filters;
});
```

### `display.seo.data`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $seo`
- المعاملات: `Post $post`

كل بيانات تحسين محركات البحث لمقالة أو صفحة: العنوان والوصف والرابط الأساسي والصورة.

```php
Hooks::filter('display.seo.data', function (array $seo, Post $post) {
    return $seo;
});
```

### `display.seo.description`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `string $description`
- المعاملات: `Post $post`

الوصف التعريفي لمقالة أو صفحة.

```php
Hooks::filter('display.seo.description', function (string $description, Post $post) {
    return $description;
});
```

### `display.seo.title`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `string $title`
- المعاملات: `Post $post`

عنوان تحسين محركات البحث لمقالة أو صفحة.

```php
Hooks::filter('display.seo.title', function (string $title, Post $post) {
    return $title;
});
```

### `display.single.context`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $context`
- المعاملات: `Post $post`

كل متغيرات القالب في المقالة المفردة. أضف مفاتيحك.

```php
Hooks::filter('display.single.context', function (array $context, Post $post) {
    return $context;
});
```

### `display.tag.context`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $context`
- المعاملات: `Tag $tag`

كل متغيرات القالب في أرشيف الوسم. أضف مفاتيحك.

```php
Hooks::filter('display.tag.context', function (array $context, Tag $tag) {
    return $context;
});
```

### `display.term.data`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $term`
- المعاملات: `Category|Tag $term`, `string $type`

التصنيف أو الوسم كما يصل إلى القالب (الاسم والمعرّف والرابط...).

```php
Hooks::filter('display.term.data', function (array $term, Category|Tag $term, string $type) {
    return $term;
});
```

### `display.type.data`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $type`
- المعاملات: `ContentType $type`

نوع المحتوى كما يصل إلى القالب في post_type.

```php
Hooks::filter('display.type.data', function (array $type, ContentType $type) {
    return $type;
});
```

## `editor`

### `editor.blocks`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $blocks`

أصناف البلوكات المخصصة المتاحة في محرر المحتوى.

```php
Hooks::filter('editor.blocks', function (array $blocks) {
    return $blocks;
});
```

## `frontend`

### `frontend.404`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `Request $request`

يعمل عندما يرد الموقع العام بـ "غير موجود".

```php
Hooks::action('frontend.404', function (Request $request) {
    logger('frontend.404');
});
```

### `frontend.intercept`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `?Response $response`
- المعاملات: `Request $request`

أعد Response للرد على طلب عام بنفسك (صيانة، تحويلات، قواعد جغرافية).

```php
Hooks::filter('frontend.intercept', function (?Response $response, Request $request) {
    return $response;
});
```

### `frontend.locale`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `string $locale`
- المعاملات: `Request $request`

اللغة المستخدمة لهذا الطلب العام.

```php
Hooks::filter('frontend.locale', function (string $locale, Request $request) {
    return $locale;
});
```

### `frontend.not_found`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `?Response $response`
- المعاملات: `Request $request`

أعد Response لاستخدامه بدل صفحة 404.

```php
Hooks::filter('frontend.not_found', function (?Response $response, Request $request) {
    return $response;
});
```

### `frontend.query`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `Builder $query`
- المعاملات: `string $locale`

الاستعلام الذي تُبنى عليه الرئيسية والأرشيف والبحث والقراءة العامة في الواجهة البرمجية.

```php
Hooks::filter('frontend.query', function (Builder $query, string $locale) {
    return $query;
});
```

### `frontend.response`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `Response $response`
- المعاملات: `Request $request`

الاستجابة العامة الخارجة: أضف ترويسات أو ملفات تعريف.

```php
Hooks::filter('frontend.response', function (Response $response, Request $request) {
    return $response;
});
```

### `frontend.search_query`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `Builder $query`
- المعاملات: `array $terms`

استعلام البحث في الموقع. عند الخطأ لا يُعاد أي نتيجة.

```php
Hooks::filter('frontend.search_query', function (Builder $query, array $terms) {
    return $query;
});
```

### `frontend.url`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `string $url`
- المعاملات: `string $path`, `string $locale`

رابط عام كامل.

```php
Hooks::filter('frontend.url', function (string $url, string $path, string $locale) {
    return $url;
});
```

## `head`

### `head.tags`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `string $tags`
- المعاملات: `array $seo`

شيفرة HTML المطبوعة في رأس الصفحة.

```php
Hooks::filter('head.tags', function (string $tags, array $seo) {
    return $tags;
});
```

## `locales`

### `locales.servable`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `bool $servable`
- المعاملات: `string $path`

أعد true إذا كانت إضافتك تخدم هذا المسار أيضًا تحت /{locale}، لتحتفظ الروابط ببادئة اللغة.

```php
Hooks::filter('locales.servable', function (bool $servable, string $path) {
    return $servable;
});
```

## `mail`

### `mail.message.allowed`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `bool $send`
- المعاملات: `Email $message`, `array $data`

أعد false لمنع إرسال هذه الرسالة.

```php
Hooks::filter('mail.message.allowed', function (bool $send, Email $message, array $data) {
    return $send;
});
```

### `mail.message.body`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `string $html`
- المعاملات: `Email $message`

محتوى HTML لكل رسالة بريد صادرة.

```php
Hooks::filter('mail.message.body', function (string $html, Email $message) {
    return $html;
});
```

### `mail.message.from`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $addresses`
- المعاملات: `Email $message`

عناوين المرسل (كائنات Symfony Address) لكل رسالة بريد صادرة.

```php
Hooks::filter('mail.message.from', function (array $addresses, Email $message) {
    return $addresses;
});
```

### `mail.message.recipients`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $recipients`
- المعاملات: `Email $message`

عناوين المستلمين والنسخ والنسخ المخفية لكل رسالة صادرة. يجب أن يبقى عنوان واحد على الأقل.

```php
Hooks::filter('mail.message.recipients', function (array $recipients, Email $message) {
    return $recipients;
});
```

### `mail.message.sending`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `Email $message`, `array $data`

يعمل قبل تسليم الرسالة إلى خادم البريد مباشرة.

```php
Hooks::action('mail.message.sending', function (Email $message, array $data) {
    logger('mail.message.sending');
});
```

### `mail.message.sent`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `Email $message`, `SentMessage $sent`

يعمل بعد إرسال رسالة بريد.

```php
Hooks::action('mail.message.sent', function (Email $message, SentMessage $sent) {
    logger('mail.message.sent');
});
```

### `mail.message.subject`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `string $subject`
- المعاملات: `Email $message`

عنوان كل رسالة بريد صادرة.

```php
Hooks::filter('mail.message.subject', function (string $subject, Email $message) {
    return $subject;
});
```

### `mail.message.text`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `string $text`
- المعاملات: `Email $message`

النص الخام لكل رسالة بريد صادرة تحتوي عليه.

```php
Hooks::filter('mail.message.text', function (string $text, Email $message) {
    return $text;
});
```

## `maintenance`

### `maintenance.mode.disabled`

- النوع: إجراء
- منذ: 1.0.0

يعمل بعد أن يوقف قلم وضع الصيانة التلقائي.

```php
Hooks::action('maintenance.mode.disabled', function () {
    logger('maintenance.mode.disabled');
});
```

### `maintenance.mode.enabled`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `string $reason`

يعمل بعد أن يفعّل قلم وضع الصيانة تلقائيًا (تحديث أو تثبيت إضافة أو ترحيلات).

```php
Hooks::action('maintenance.mode.enabled', function (string $reason) {
    logger('maintenance.mode.enabled');
});
```

### `maintenance.tool.completed`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `ToolRun $run`, `Tool $tool`

يعمل بعد انتهاء تشغيل أداة صيانة.

```php
Hooks::action('maintenance.tool.completed', function (ToolRun $run, Tool $tool) {
    logger('maintenance.tool.completed');
});
```

### `maintenance.tool.failed`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `ToolRun $run`, `Throwable $error`

يعمل بعد فشل تشغيل أداة صيانة.

```php
Hooks::action('maintenance.tool.failed', function (ToolRun $run, Throwable $error) {
    logger('maintenance.tool.failed');
});
```

### `maintenance.tool.started`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `ToolRun $run`, `Tool $tool`

يعمل بعد بدء تشغيل أداة صيانة.

```php
Hooks::action('maintenance.tool.started', function (ToolRun $run, Tool $tool) {
    logger('maintenance.tool.started');
});
```

### `maintenance.tools`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $tools`

أدوات الصيانة بالصيغة المفتاح => الصنف.

```php
Hooks::filter('maintenance.tools', function (array $tools) {
    return $tools;
});
```

## `media`

### `media.file.deleted`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `Media $media`

يعمل بعد حذف ملف وسائط ونسخه المصغرة.

```php
Hooks::action('media.file.deleted', function (Media $media) {
    logger('media.file.deleted');
});
```

### `media.file.deleting`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `Media $media`

يعمل قبل حذف ملف وسائط.

```php
Hooks::action('media.file.deleting', function (Media $media) {
    logger('media.file.deleting');
});
```

### `media.file.name`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `string $name`
- المعاملات: `string $originalName`, `string $extension`

اسم الملف المحفوظ عند الرفع من لوحة التحكم، بلا امتداد. حروف وأرقام و- و_ فقط.

```php
Hooks::filter('media.file.name', function (string $name, string $originalName, string $extension) {
    return $name;
});
```

### `media.file.updated`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `Media $media`

يعمل بعد تعديل بيانات ملف وسائط.

```php
Hooks::action('media.file.updated', function (Media $media) {
    logger('media.file.updated');
});
```

### `media.file.uploading`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $data`
- المعاملات: `Media $media`

اسم الملف ومجلده ونصه البديل ووصفه قبل إضافته إلى مكتبة الوسائط.

```php
Hooks::filter('media.file.uploading', function (array $data, Media $media) {
    return $data;
});
```

### `media.image.modern_format`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `?string $type`

الصيغة الحديثة التي تُنشأ لكل صورة: image/avif أو image/webp أو null لعدم إنشائها.

```php
Hooks::filter('media.image.modern_format', function (?string $type) {
    return $type;
});
```

### `media.image.processed`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `Media $media`, `array $variants`

يعمل بعد حفظ النسخ المصغرة لصورة.

```php
Hooks::action('media.image.processed', function (Media $media, array $variants) {
    logger('media.image.processed');
});
```

### `media.image.processing`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `Media $media`

يعمل قبل إنشاء النسخ المصغرة لصورة مرفوعة.

```php
Hooks::action('media.image.processing', function (Media $media) {
    logger('media.image.processing');
});
```

### `media.image.quality`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `int $quality`
- المعاملات: `string $mime`, `string $size`

جودة ضغط النسخة المصغرة: من 0 إلى 100 لـ JPEG وWebP، ومن 0 إلى 9 لـ PNG.

```php
Hooks::filter('media.image.quality', function (int $quality, string $mime, string $size) {
    return $quality;
});
```

### `media.image.sizes`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $sizes`
- المعاملات: `?Media $media`

النسخ المصغرة التي تُنشأ لكل صورة، بالصيغة الاسم => [العرض، الارتفاع، القص].

```php
Hooks::filter('media.image.sizes', function (array $sizes, ?Media $media) {
    return $sizes;
});
```

### `media.upload.types`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $mimes`

أنواع الملفات التي تقبلها مكتبة الوسائط، وتُفحص من محتوى الملف. يمكنه تضييق قائمة قلم فقط.

```php
Hooks::filter('media.upload.types', function (array $mimes) {
    return $mimes;
});
```

### `media.uploaded`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `Media $media`

يعمل عند إضافة ملف إلى مكتبة الوسائط.

```php
Hooks::action('media.uploaded', function (Media $media) {
    logger('media.uploaded');
});
```

## `notification`

### `notification.channel.allowed`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `bool $send`
- المعاملات: `string $channel`, `Notification $notification`, `mixed $notifiable`

أعد false لإيقاف إشعار على قناة واحدة (البريد أو قاعدة البيانات...).

```php
Hooks::filter('notification.channel.allowed', function (bool $send, string $channel, Notification $notification, mixed $notifiable) {
    return $send;
});
```

### `notification.message.failed`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `mixed $notifiable`, `Notification $notification`, `string $channel`, `array $data`

يعمل بعد تعذّر إرسال إشعار عبر قناة.

```php
Hooks::action('notification.message.failed', function (mixed $notifiable, Notification $notification, string $channel, array $data) {
    logger('notification.message.failed');
});
```

### `notification.message.sending`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `mixed $notifiable`, `Notification $notification`, `string $channel`

يعمل قبل إرسال إشعار عبر قناة.

```php
Hooks::action('notification.message.sending', function (mixed $notifiable, Notification $notification, string $channel) {
    logger('notification.message.sending');
});
```

### `notification.message.sent`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `mixed $notifiable`, `Notification $notification`, `string $channel`, `mixed $response`

يعمل بعد إرسال إشعار عبر قناة.

```php
Hooks::action('notification.message.sent', function (mixed $notifiable, Notification $notification, string $channel, mixed $response) {
    logger('notification.message.sent');
});
```

## `page_cache`

### `page_cache.hosts`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $hosts`

أسماء النطاقات التي يخدمها كاش الصفحات.

```php
Hooks::filter('page_cache.hosts', function (array $hosts) {
    return $hosts;
});
```

### `page_cache.store`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `bool $store`
- المعاملات: `Request $request`, `Response $response`

أعد false لمنع حفظ هذه الصفحة في الكاش. عند الخطأ لا يُحفظ شيء.

```php
Hooks::filter('page_cache.store', function (bool $store, Request $request, Response $response) {
    return $store;
});
```

### `page_cache.warm_urls`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $urls`
- المعاملات: `Post $post`

العناوين التي تُخزَّن من جديد بعد تغيّر مقالة (المقالة والرئيسية وأرشيفاتها).

```php
Hooks::filter('page_cache.warm_urls', function (array $urls, Post $post) {
    return $urls;
});
```

## `permission`

### `permission.role.created`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `Role $role`

يعمل بعد إنشاء دور.

```php
Hooks::action('permission.role.created', function (Role $role) {
    logger('permission.role.created');
});
```

### `permission.role.deleted`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `Role $role`

يعمل بعد حذف دور.

```php
Hooks::action('permission.role.deleted', function (Role $role) {
    logger('permission.role.deleted');
});
```

### `permission.role.synced`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `Role $role`, `array $permissions`

يعمل بعد حفظ صلاحيات دور من لوحة التحكم.

```php
Hooks::action('permission.role.synced', function (Role $role, array $permissions) {
    logger('permission.role.synced');
});
```

### `permission.role.updated`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `Role $role`

يعمل بعد إعادة تسمية دور أو تعديله.

```php
Hooks::action('permission.role.updated', function (Role $role) {
    logger('permission.role.updated');
});
```

## `plugin`

### `plugin.activated`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `string $slug`

يعمل بعد تفعيل إضافة.

```php
Hooks::action('plugin.activated', function (string $slug) {
    logger('plugin.activated');
});
```

### `plugin.activating`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `string $slug`

يعمل قبل تفعيل إضافة، بعد التحقق من متطلباتها.

```php
Hooks::action('plugin.activating', function (string $slug) {
    logger('plugin.activating');
});
```

### `plugin.deactivated`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `string $slug`

يعمل بعد تعطيل إضافة.

```php
Hooks::action('plugin.deactivated', function (string $slug) {
    logger('plugin.deactivated');
});
```

### `plugin.deactivating`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `string $slug`

يعمل قبل تعطيل إضافة.

```php
Hooks::action('plugin.deactivating', function (string $slug) {
    logger('plugin.deactivating');
});
```

### `plugin.package.installed`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `string $slug`, `string $version`

يعمل بعد تثبيت إضافة جديدة.

```php
Hooks::action('plugin.package.installed', function (string $slug, string $version) {
    logger('plugin.package.installed');
});
```

### `plugin.package.installing`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `string $slug`, `string $version`

يعمل قبل تثبيت ملفات إضافة جديدة.

```php
Hooks::action('plugin.package.installing', function (string $slug, string $version) {
    logger('plugin.package.installing');
});
```

### `plugin.package.rolled_back`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `string $slug`, `string $version`

يعمل بعد إرجاع إضافة إلى إصدارها السابق.

```php
Hooks::action('plugin.package.rolled_back', function (string $slug, string $version) {
    logger('plugin.package.rolled_back');
});
```

### `plugin.package.rolling_back`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `string $slug`, `string $version`

يعمل قبل إرجاع إضافة إلى إصدارها السابق.

```php
Hooks::action('plugin.package.rolling_back', function (string $slug, string $version) {
    logger('plugin.package.rolling_back');
});
```

### `plugin.package.uninstalled`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `string $slug`

يعمل بعد حذف إضافة.

```php
Hooks::action('plugin.package.uninstalled', function (string $slug) {
    logger('plugin.package.uninstalled');
});
```

### `plugin.package.uninstalling`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `string $slug`

يعمل قبل حذف إضافة مع بياناتها.

```php
Hooks::action('plugin.package.uninstalling', function (string $slug) {
    logger('plugin.package.uninstalling');
});
```

### `plugin.package.updated`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `string $slug`, `string $version`

يعمل بعد تحديث إضافة.

```php
Hooks::action('plugin.package.updated', function (string $slug, string $version) {
    logger('plugin.package.updated');
});
```

### `plugin.package.updating`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `string $slug`, `string $version`

يعمل قبل استبدال إضافة مثبتة بإصدار أحدث.

```php
Hooks::action('plugin.package.updating', function (string $slug, string $version) {
    logger('plugin.package.updating');
});
```

### `plugin.permission_exceeded`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `string $slug`, `string $permission`, `string $detail`

يعمل عندما تستخدم إضافة شيئاً لم تعلنه في permissions ضمن ملف تعريفها (مرة يومياً على الأكثر لكل إضافة وصلاحية).

```php
Hooks::action('plugin.permission_exceeded', function (string $slug, string $permission, string $detail) {
    logger('plugin.permission_exceeded');
});
```

## `post`

### `post.content`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `string $html`
- المعاملات: `Post $post`

HTML المقالة أو الصفحة بعد العرض، في الموقع وفي ردود الواجهة البرمجية العامة.

```php
Hooks::filter('post.content', function (string $html, Post $post) {
    return $html;
});
```

### `post.deleted`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `Post $post`

يعمل بعد حذف مقالة أو صفحة.

```php
Hooks::action('post.deleted', function (Post $post) {
    logger('post.deleted');
});
```

### `post.duplicated`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `Post $copy`, `Post $original`

يعمل بعد نسخ مقالة.

```php
Hooks::action('post.duplicated', function (Post $copy, Post $original) {
    logger('post.duplicated');
});
```

### `post.published`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `Post $post`

يعمل مرة واحدة عندما تُنشر المقالة.

```php
Hooks::action('post.published', function (Post $post) {
    logger('post.published');
});
```

### `post.saved`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `Post $post`

يعمل بعد كل حفظ لمقالة أو صفحة.

```php
Hooks::action('post.saved', function (Post $post) {
    logger('post.saved');
});
```

### `post.summary_text`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `string $text`
- المعاملات: `Post $post`

النص الخام المستخدم للمقتطفات. عند الخطأ يُخفى.

```php
Hooks::filter('post.summary_text', function (string $text, Post $post) {
    return $text;
});
```

### `post.updated`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `Post $post`

يعمل عند تعديل مقالة، لا عند نشرها أول مرة.

```php
Hooks::action('post.updated', function (Post $post) {
    logger('post.updated');
});
```

### `post.url`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `string $url`
- المعاملات: `Post $post`

الرابط العام للمقالة. أنواع المحتوى المخصصة تحدد روابطها.

```php
Hooks::filter('post.url', function (string $url, Post $post) {
    return $url;
});
```

## `privacy`

### `privacy.personal_data`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $sources`

السجلات التي تحفظ بيانات شخصية لأداة «البيانات الشخصية»: المفتاح => [الاسم، النموذج، عمود البريد أو الاستعلام، أعمدة التصدير، المسح (حذف أو إبقاء أو العمود => القيمة)، السبب].

```php
Hooks::filter('privacy.personal_data', function (array $sources) {
    return $sources;
});
```

## `qalam`

### `qalam.booted`

- النوع: إجراء
- منذ: 1.0.0

يعمل مرة في كل طلب بعد تشغيل كل الإضافات المفعّلة.

```php
Hooks::action('qalam.booted', function () {
    logger('qalam.booted');
});
```

## `query`

### `query.archive.posts`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `Builder $query`
- المعاملات: `ContentType $type`

الاستعلام الذي يُبنى عليه أرشيف نوع المحتوى. قيّده أو رتّبه.

```php
Hooks::filter('query.archive.posts', function (Builder $query, ContentType $type) {
    return $query;
});
```

### `query.author.posts`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `Builder $query`
- المعاملات: `User $author`

الاستعلام الذي يُبنى عليه أرشيف الكاتب. قيّده أو رتّبه.

```php
Hooks::filter('query.author.posts', function (Builder $query, User $author) {
    return $query;
});
```

### `query.category.posts`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `Builder $query`
- المعاملات: `Category $category`

الاستعلام الذي يُبنى عليه أرشيف التصنيف. قيّده أو رتّبه.

```php
Hooks::filter('query.category.posts', function (Builder $query, Category $category) {
    return $query;
});
```

### `query.feed.posts`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `Builder $query`

الاستعلام الذي تُبنى عليه خلاصة RSS. قيّده أو رتّبه.

```php
Hooks::filter('query.feed.posts', function (Builder $query) {
    return $query;
});
```

### `query.home.posts`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `Builder $query`
- المعاملات: `?Post $postsPage`

الاستعلام الذي يُبنى عليه قائمة الصفحة الرئيسية أو صفحة المقالات. قيّده أو رتّبه.

```php
Hooks::filter('query.home.posts', function (Builder $query, ?Post $postsPage) {
    return $query;
});
```

### `query.related.posts`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `Builder $query`
- المعاملات: `Post $post`

الاستعلام الذي يُبنى عليه المقالات ذات الصلة أسفل المقالة. قيّده أو رتّبه.

```php
Hooks::filter('query.related.posts', function (Builder $query, Post $post) {
    return $query;
});
```

### `query.sitemap.posts`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `Builder $query`

استعلام المقالات والصفحات في خريطة الموقع.

```php
Hooks::filter('query.sitemap.posts', function (Builder $query) {
    return $query;
});
```

### `query.tag.posts`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `Builder $query`
- المعاملات: `Tag $tag`

الاستعلام الذي يُبنى عليه أرشيف الوسم. قيّده أو رتّبه.

```php
Hooks::filter('query.tag.posts', function (Builder $query, Tag $tag) {
    return $query;
});
```

### `query.taxonomy.posts`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `Builder $query`
- المعاملات: `Taxonomy $taxonomy`, `Term $term`

الاستعلام الذي يُبنى عليه أرشيف تصنيف مخصص.

```php
Hooks::filter('query.taxonomy.posts', function (Builder $query, Taxonomy $taxonomy, Term $term) {
    return $query;
});
```

## `robots`

### `robots.lines`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $lines`
- المعاملات: `bool $indexingAllowed`

أسطر ملف robots.txt.

```php
Hooks::filter('robots.lines', function (array $lines, bool $indexingAllowed) {
    return $lines;
});
```

## `schedule`

### `schedule.task.failed`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `string $task`, `Throwable $error`, `Event $event`

يعمل بعد فشل مهمة مجدولة.

```php
Hooks::action('schedule.task.failed', function (string $task, Throwable $error, Event $event) {
    logger('schedule.task.failed');
});
```

### `schedule.task.finished`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `string $task`, `float $runtime`, `Event $event`

يعمل بعد انتهاء مهمة مجدولة، مع مدة تشغيلها بالثواني.

```php
Hooks::action('schedule.task.finished', function (string $task, float $runtime, Event $event) {
    logger('schedule.task.finished');
});
```

### `schedule.task.skipped`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `string $task`, `Event $event`

يعمل عند تخطي مهمة مجدولة لعدم تحقق شرطها.

```php
Hooks::action('schedule.task.skipped', function (string $task, Event $event) {
    logger('schedule.task.skipped');
});
```

### `schedule.task.starting`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `string $task`, `Event $event`

يعمل قبل تشغيل مهمة مجدولة، مع اسمها (مثل qalam:publish-scheduled).

```php
Hooks::action('schedule.task.starting', function (string $task, Event $event) {
    logger('schedule.task.starting');
});
```

## `search`

### `search.document`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $document`
- المعاملات: `Post $post`

حقول المقالة المرسلة إلى فهرس البحث. أضف نصًا ليصبح قابلًا للبحث.

```php
Hooks::filter('search.document', function (array $document, Post $post) {
    return $document;
});
```

### `search.engine`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `string $engine`

محرك البحث المستخدم: tntsearch أو meilisearch أو database.

```php
Hooks::filter('search.engine', function (string $engine) {
    return $engine;
});
```

### `search.post.indexable`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `bool $indexable`
- المعاملات: `Post $post`

أعد false لإبقاء مقالة خارج فهرس البحث.

```php
Hooks::filter('search.post.indexable', function (bool $indexable, Post $post) {
    return $indexable;
});
```

### `search.post_types`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $types`

أنواع المحتوى التي تُفهرس ويُبحث فيها.

```php
Hooks::filter('search.post_types', function (array $types) {
    return $types;
});
```

### `search.ranking.weights`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $weights`

أوزان الترتيب: التغطية والعنوان والمقتطف والوسوم والمحتوى والحداثة.

```php
Hooks::filter('search.ranking.weights', function (array $weights) {
    return $weights;
});
```

### `search.reindex.finished`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `array $engines`, `int $posts`

يعمل عند اكتمال إعادة بناء فهرس البحث.

```php
Hooks::action('search.reindex.finished', function (array $engines, int $posts) {
    logger('search.reindex.finished');
});
```

### `search.reindex.started`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `array $engines`

يعمل عند بدء إعادة بناء فهرس البحث.

```php
Hooks::action('search.reindex.started', function (array $engines) {
    logger('search.reindex.started');
});
```

## `site`

### `site.identity`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $identity`
- المعاملات: `string $locale`

اسم الموقع وشعاره النصي ووصفه ونص تذييله للغة معينة.

```php
Hooks::filter('site.identity', function (array $identity, string $locale) {
    return $identity;
});
```

## `sitemap`

### `sitemap.rebuild`

- النوع: إجراء
- منذ: 1.0.0

يعمل عندما يعيد المدير بناء خريطة الموقع من أدوات الصيانة.

```php
Hooks::action('sitemap.rebuild', function () {
    logger('sitemap.rebuild');
});
```

### `sitemap.urls`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $urls`

عناصر خريطة الموقع (loc وlastmod، وalternates: رمز اللغة => العنوان). أضف الصفحات التي تخدمها إضافتك.

```php
Hooks::filter('sitemap.urls', function (array $urls) {
    return $urls;
});
```

## `system`

### `system.database.backed_up`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `string $file`, `string $driver`

يعمل بعد أن يأخذ قلم نسخة احتياطية من قاعدة البيانات (قبل التحديثات وللعرض التجريبي).

```php
Hooks::action('system.database.backed_up', function (string $file, string $driver) {
    logger('system.database.backed_up');
});
```

### `system.database.restored`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `string $file`

يعمل بعد استعادة نسخة احتياطية من قاعدة البيانات.

```php
Hooks::action('system.database.restored', function (string $file) {
    logger('system.database.restored');
});
```

### `system.optimize.steps`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $steps`

الذاكرات المؤقتة التي تُبنى بعد التحديثات وتغيير الإضافات، بالصيغة الاسم => [أمر البناء، أمر المسح].

```php
Hooks::filter('system.optimize.steps', function (array $steps) {
    return $steps;
});
```

### `system.optimized`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `array $result`

يعمل بعد التحسين التلقائي، مع الذاكرات المؤقتة التي بُنيت وأي خطوة فشلت.

```php
Hooks::action('system.optimized', function (array $result) {
    logger('system.optimized');
});
```

### `system.update.checked`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `array $result`

يعمل بعد أن يسأل قلم خادم التحديثات عن إصدار جديد، مع رده.

```php
Hooks::action('system.update.checked', function (array $result) {
    logger('system.update.checked');
});
```

### `system.update.failed`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `UpdateHistory $history`

يعمل بعد فشل تحديث النواة أو التراجع عنه.

```php
Hooks::action('system.update.failed', function (UpdateHistory $history) {
    logger('system.update.failed');
});
```

### `system.update.finished`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `UpdateHistory $history`

يعمل بعد اكتمال تحديث النواة بنجاح.

```php
Hooks::action('system.update.finished', function (UpdateHistory $history) {
    logger('system.update.finished');
});
```

### `system.update.staged`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `UpdateHistory $history`

يعمل بعد استبدال ملفات تحديث النواة، وقبل تشغيل ترحيلاته.

```php
Hooks::action('system.update.staged', function (UpdateHistory $history) {
    logger('system.update.staged');
});
```

### `system.update.starting`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `string $from`, `string $to`

يعمل قبل تنزيل تحديث النواة وتطبيقه.

```php
Hooks::action('system.update.starting', function (string $from, string $to) {
    logger('system.update.starting');
});
```

## `theme`

### `theme.{hook}`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `string $html`
- المعاملات: `array $context`

الـ HTML الذي يطبعه القالب بـ {{ hook("name") }}، بعد أجزاء الإضافات.

```php
Hooks::filter('theme.footer', function (string $html, array $context) {
    return $html;
});
```

### `theme.context`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $context`
- المعاملات: `string $template`

المتغيرات التي يستقبلها كل قالب.

```php
Hooks::filter('theme.context', function (array $context, string $template) {
    return $context;
});
```

### `theme.html`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `string $html`

HTML الكامل لصفحة القالب بعد عرضها.

```php
Hooks::filter('theme.html', function (string $html) {
    return $html;
});
```

### `theme.partial.{name}`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `string $html`
- المعاملات: `string $name`, `array $context`

الـ HTML لجزء القالب الذي يُطبع بـ {{ partial("name") }}. يكون فارغاً إن لم يحمل القالب هذا الجزء، لتستطيع إضافة أن توفّره.

```php
Hooks::filter('theme.partial.header', function (string $html, string $name, array $context) {
    return $html;
});
```

### `theme.post`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $post`
- المعاملات: `Post $post`, `bool $withContent`

المصفوفة التي يستقبلها القالب باسم post. أضف مفاتيحك.

```php
Hooks::filter('theme.post', function (array $post, Post $post, bool $withContent) {
    return $post;
});
```

### `theme.preloads`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `array $preloads`

الملفات المحمّلة مسبقًا للصفحة (العنوان والنوع والسمات)، وتُرسل في الرأس وترويسة Link.

```php
Hooks::filter('theme.preloads', function (array $preloads) {
    return $preloads;
});
```

### `theme.region.{name}`

- النوع: فلتر
- منذ: 1.0.0
- القيمة: `string $html`
- المعاملات: `array $context`

منطقة مسمّاة في الصفحة يحددها القالب بفلتر region.

```php
Hooks::filter('theme.region.header', function (string $html, array $context) {
    return $html;
});
```

## `url`

### `url.arrived`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `string $url`

يعمل عند ظهور عنوان عام جديد.

```php
Hooks::action('url.arrived', function (string $url) {
    logger('url.arrived');
});
```

### `url.gone`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `string $url`

يعمل عند اختفاء عنوان عام.

```php
Hooks::action('url.gone', function (string $url) {
    logger('url.gone');
});
```

### `url.moved`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `string $from`, `string $to`

يعمل عند تغيّر عنوان عام، لتتبعه التحويلات.

```php
Hooks::action('url.moved', function (string $from, string $to) {
    logger('url.moved');
});
```

## `user`

### `user.account.created`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `User $user`

يعمل بعد إنشاء حساب مستخدم (لوحة التحكم أو الواجهة البرمجية أو المثبّت أو سطر الأوامر).

```php
Hooks::action('user.account.created', function (User $user) {
    logger('user.account.created');
});
```

### `user.account.creating`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `User $user`

يعمل قبل إنشاء حساب مستخدم.

```php
Hooks::action('user.account.creating', function (User $user) {
    logger('user.account.creating');
});
```

### `user.account.deleted`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `User $user`

يعمل بعد حذف حساب مستخدم.

```php
Hooks::action('user.account.deleted', function (User $user) {
    logger('user.account.deleted');
});
```

### `user.account.deleting`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `User $user`

يعمل قبل حذف حساب مستخدم.

```php
Hooks::action('user.account.deleting', function (User $user) {
    logger('user.account.deleting');
});
```

### `user.account.updated`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `User $user`, `array $changed`

يعمل بعد تعديل حساب مستخدم، مع أسماء الحقول المعدّلة.

```php
Hooks::action('user.account.updated', function (User $user, array $changed) {
    logger('user.account.updated');
});
```

### `user.account.updating`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `User $user`, `array $changed`

يعمل قبل حفظ تعديلات حساب مستخدم، مع أسماء الحقول المعدّلة.

```php
Hooks::action('user.account.updating', function (User $user, array $changed) {
    logger('user.account.updating');
});
```

### `user.email.changed`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `User $user`, `string $previousEmail`

يعمل بعد تغيّر البريد الإلكتروني للمستخدم.

```php
Hooks::action('user.email.changed', function (User $user, string $previousEmail) {
    logger('user.email.changed');
});
```

### `user.password.changed`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `User $user`

يعمل بعد تغيّر كلمة مرور المستخدم.

```php
Hooks::action('user.password.changed', function (User $user) {
    logger('user.password.changed');
});
```

### `user.password.reset`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `User $user`

يعمل بعد أن يعيد المستخدم تعيين كلمة مرور منسية.

```php
Hooks::action('user.password.reset', function (User $user) {
    logger('user.password.reset');
});
```

### `user.password.reset_requested`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `User $user`

يعمل بعد إرسال رابط إعادة تعيين كلمة المرور إلى المستخدم.

```php
Hooks::action('user.password.reset_requested', function (User $user) {
    logger('user.password.reset_requested');
});
```

### `user.role.attached`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `User $user`, `array $roles`

يعمل بعد منح أدوار لمستخدم، مع أسماء الأدوار.

```php
Hooks::action('user.role.attached', function (User $user, array $roles) {
    logger('user.role.attached');
});
```

### `user.role.detached`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `User $user`, `array $roles`

يعمل بعد سحب أدوار من مستخدم، مع أسماء الأدوار.

```php
Hooks::action('user.role.detached', function (User $user, array $roles) {
    logger('user.role.detached');
});
```

### `user.session.attempting`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `?string $email`, `string $guard`

يعمل عند محاولة تسجيل الدخول، قبل التحقق من كلمة المرور.

```php
Hooks::action('user.session.attempting', function (?string $email, string $guard) {
    logger('user.session.attempting');
});
```

### `user.session.login`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `User $user`, `string $guard`, `bool $remember`

يعمل بعد تسجيل دخول المستخدم.

```php
Hooks::action('user.session.login', function (User $user, string $guard, bool $remember) {
    logger('user.session.login');
});
```

### `user.session.login_failed`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `?User $user`, `?string $email`, `string $guard`

يعمل بعد فشل تسجيل الدخول. لا تُمرَّر كلمة المرور أبدًا.

```php
Hooks::action('user.session.login_failed', function (?User $user, ?string $email, string $guard) {
    logger('user.session.login_failed');
});
```

### `user.session.logout`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `?User $user`, `string $guard`

يعمل بعد تسجيل خروج المستخدم.

```php
Hooks::action('user.session.logout', function (?User $user, string $guard) {
    logger('user.session.logout');
});
```

### `user.two_factor.disabled`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `User $user`

يعمل بعد إيقاف التحقق بخطوتين لمستخدم.

```php
Hooks::action('user.two_factor.disabled', function (User $user) {
    logger('user.two_factor.disabled');
});
```

### `user.two_factor.enabled`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `User $user`

يعمل بعد أن يفعّل المستخدم التحقق بخطوتين.

```php
Hooks::action('user.two_factor.enabled', function (User $user) {
    logger('user.two_factor.enabled');
});
```

### `user.two_factor.reset`

- النوع: إجراء
- منذ: 1.0.0
- المعاملات: `User $user`

يعمل بعد أن يعيد المدير ضبط التحقق بخطوتين لمستخدم من سطر الأوامر.

```php
Hooks::action('user.two_factor.reset', function (User $user) {
    logger('user.two_factor.reset');
});
```
