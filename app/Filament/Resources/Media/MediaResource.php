<?php

declare(strict_types=1);

namespace App\Filament\Resources\Media;

use App\Core\Media\UploadGuard;
use App\Filament\Resources\Concerns\HookedComponents;
use App\Filament\Resources\Media\Pages\CreateMedia;
use App\Filament\Resources\Media\Pages\EditMedia;
use App\Filament\Resources\Media\Pages\ListMedia;
use App\Models\Media;
use App\Plugins\Hooks;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Number;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use UnitEnum;

class MediaResource extends Resource
{
    public const MAX_KB = 20480;

    protected static ?string $model = Media::class;

    protected static ?string $slug = 'media';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-photo';

    protected static ?int $navigationSort = 5;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.content');
    }

    public static function getModelLabel(): string
    {
        return __('content.media.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('content.media.plural');
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $user = auth()->user();

        if ($user && ! $user->can('media.manage')) {
            $query->where('uploaded_by', $user->id);
        }

        return $query;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components(HookedComponents::schema(Hooks::applyTypedFilters('array', 'admin.media.form', [
            FileUpload::make('path')
                ->label(__('content.media.file'))
                ->disk('uploads')
                ->directory(fn () => now()->format('Y/m'))
                ->visibility('public')
                ->acceptedFileTypes(UploadGuard::accepted())
                ->maxSize(self::MAX_KB)
                ->storeFileNamesIn('original_name')
                ->getUploadedFileNameForStorageUsing(fn (TemporaryUploadedFile $file) => self::storedFileName($file))
                ->required()
                ->visibleOn('create')
                ->columnSpanFull(),
            Section::make(__('content.media.details'))
                ->columns(2)
                ->schema([
                    TextInput::make('folder')->label(__('content.media.folder'))->helperText(__('content.media.folder_help'))->maxLength(120)
                        ->datalist(fn () => Media::folders())->dehydrateStateUsing(fn ($state) => Media::folderName($state))->columnSpanFull(),
                    TextInput::make('alt.ar')->label(__('content.media.alt_ar'))->maxLength(255)->extraInputAttributes(['dir' => 'rtl']),
                    TextInput::make('alt.en')->label(__('content.media.alt_en'))->maxLength(255)->extraInputAttributes(['dir' => 'ltr']),
                    TextInput::make('caption.ar')->label(__('content.media.caption_ar'))->maxLength(500)->extraInputAttributes(['dir' => 'rtl']),
                    TextInput::make('caption.en')->label(__('content.media.caption_en'))->maxLength(500)->extraInputAttributes(['dir' => 'ltr']),
                ]),
        ], $schema)));
    }

    public static function storedFileName(TemporaryUploadedFile $file): string
    {
        $default = $file->hashName();
        $extension = pathinfo($default, PATHINFO_EXTENSION);
        $base = pathinfo($default, PATHINFO_FILENAME);
        $name = Hooks::applyTypedFilters('string', 'media.file.name', $base, (string) $file->getClientOriginalName(), $extension);
        $name = mb_substr(trim((string) preg_replace('/[^\p{L}\p{N}_-]+/u', '-', (string) $name), '-'), 0, 150);
        $suffix = $extension !== '' ? '.'.$extension : '';

        if ($name === '' || Storage::disk('uploads')->exists(now()->format('Y/m').'/'.$name.$suffix)) {
            return $base.$suffix;
        }

        return $name.$suffix;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => Hooks::applyTypedFilters(Builder::class, 'admin.media.query', $query))
            ->columns(HookedComponents::columns(Hooks::applyTypedFilters('array', 'admin.media.columns', [
                ImageColumn::make('preview')
                    ->label('')
                    ->state(fn (Media $record) => $record->isImage() ? $record->url('thumbnail') : null)
                    ->square()
                    ->imageHeight(56),
                TextColumn::make('original_name')->label(__('content.media.name'))->searchable()->limit(40),
                TextColumn::make('folder')->label(__('content.media.folder'))->badge()->color('gray')->placeholder('—')->toggleable(),
                TextColumn::make('mime')->label(__('content.media.type'))->badge(),
                TextColumn::make('size')->label(__('content.media.size'))->formatStateUsing(fn ($state) => Number::fileSize((int) $state)),
                TextColumn::make('dimensions')
                    ->label(__('content.media.dimensions'))
                    ->state(fn (Media $record) => $record->width ? $record->width.'×'.$record->height : '—'),
                TextColumn::make('created_at')
                    ->label(__('content.fields.created_at'))
                    ->formatStateUsing(fn ($state) => qalam_admin_date($state))
                    ->sortable(),
            ], $table)))
            ->filters(HookedComponents::filters(Hooks::applyTypedFilters('array', 'admin.media.filters', [
                SelectFilter::make('kind')
                    ->label(__('content.media.type'))
                    ->options(['image' => __('content.media.images'), 'document' => __('content.media.documents')])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        'image' => $query->where('mime', 'like', 'image/%'),
                        'document' => $query->where('mime', 'not like', 'image/%'),
                        default => $query,
                    }),
                SelectFilter::make('folder')
                    ->label(__('content.media.folder'))
                    ->options(fn () => ['__none' => __('content.media.no_folder')] + array_combine(Media::folders(), Media::folders()))
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        null, '' => $query,
                        '__none' => $query->whereNull('folder'),
                        default => $query->where(fn (Builder $q) => $q->where('folder', $data['value'])->orWhere('folder', 'like', addcslashes((string) $data['value'], '%_\\').'/%')),
                    }),
            ], $table)))
            ->toolbarActions(HookedComponents::actions(Hooks::applyTypedFilters('array', 'admin.media.bulk_actions', [
                \Filament\Actions\BulkAction::make('moveToFolder')->label(__('content.media.move_to_folder'))->modalSubmitActionLabel(__('content.media.move_to_folder'))->icon('heroicon-o-folder')
                    ->schema([TextInput::make('folder')->label(__('content.media.folder'))->helperText(__('content.media.folder_empty_help'))->maxLength(120)->datalist(fn () => Media::folders())])
                    ->action(function (\Illuminate\Support\Collection $records, array $data) {
                        Media::query()->whereKey($records->modelKeys())->update(['folder' => Media::folderName($data['folder'] ?? null)]);
                        \Filament\Notifications\Notification::make()->title(__('content.media.moved', ['count' => $records->count()]))->success()->send();
                    })
                    ->deselectRecordsAfterCompletion(),
            ], $table)))
            ->recordActions(HookedComponents::actions(Hooks::applyTypedFilters('array', 'admin.media.actions', [EditAction::make(), DeleteAction::make()], $table)))
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMedia::route('/'),
            'create' => CreateMedia::route('/create'),
            'edit' => EditMedia::route('/{record}/edit'),
        ];
    }
}
