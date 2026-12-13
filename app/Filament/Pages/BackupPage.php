<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Core\Backup\BackupConfig;
use App\Core\Backup\Backups;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Number;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;
use UnitEnum;

class BackupPage extends Page
{
    protected static ?string $slug = 'backups';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-archive-box';

    protected static ?int $navigationSort = 32;

    protected string $view = 'admin.backups';

    public ?array $data = [];

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.site');
    }

    public static function getNavigationLabel(): string
    {
        return __('backups.title');
    }

    public function getTitle(): string
    {
        return __('backups.title');
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user !== null && $user->hasRole('admin') && ! $user->isDemoAdmin();
    }

    /** Re-checks access inside every Livewire action call, not only when the page opens. */
    protected static function guard(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    public function mount(): void
    {
        static::guard();
        $this->form->fill(array_merge(Arr::except(BackupConfig::get(), ['last_run', 'last_status', 'last_message']), ['password' => '']));
    }

    public function backups(): array
    {
        return array_map(fn ($b) => $b + ['human_size' => Number::fileSize($b['size'], 1), 'date' => qalam_admin_date(date(DATE_ATOM, $b['time']))], Backups::all());
    }

    public function status(): array
    {
        $c = BackupConfig::get();

        return ['last_run' => $c['last_run'] ? qalam_admin_date($c['last_run']) : null, 'status' => $c['last_status'], 'message' => $c['last_message']];
    }

    /** @return array<string, string> remote key => label, built-in first, then those added by plugins */
    public static function remoteOptions(): array
    {
        $options = ['none' => __('backups.remote_none'), 'ftp' => 'FTP / FTPS', 'sftp' => 'SFTP', 's3' => __('backups.remote_s3')];

        foreach (Backups::remotes() as $key => $remote) {
            $options[$key] = $remote['label'];
        }

        return $options;
    }

    protected function getHeaderActions(): array
    {
        $t = fn (string $key, array $r = []) => __('backups.'.$key, $r);

        return [
            Action::make('backupNow')->label($t('backup_now'))->icon('heroicon-o-play')->color('primary')
                ->action(function () use ($t) {
                    static::guard();

                    try {
                        $name = Backups::create();
                        Notification::make()->title($t('created'))->body($name)->success()->send();
                    } catch (Throwable $e) {
                        Notification::make()->title($t('failed'))->body($e->getMessage())->danger()->persistent()->send();
                    }
                }),
            Action::make('migrationPackage')->label($t('migration_package'))->icon('heroicon-o-truck')->color('gray')
                ->requiresConfirmation()
                ->modalHeading($t('migration_heading'))
                ->modalDescription($t('migration_help'))
                ->modalSubmitActionLabel($t('migration_create'))
                ->action(function () use ($t) {
                    static::guard();

                    try {
                        $name = Backups::create('migration', migration: true);
                        Notification::make()->title($t('migration_created'))->body($t('migration_created_detail', ['name' => $name]))->success()->persistent()->send();
                    } catch (Throwable $e) {
                        Notification::make()->title($t('failed'))->body($e->getMessage())->danger()->persistent()->send();
                    }
                }),
            Action::make('upload')->label($t('upload'))->icon('heroicon-o-arrow-up-tray')->color('gray')
                ->modalDescription($t('upload_help'))
                ->schema([FileUpload::make('file')->label($t('file'))->disk('local')->directory('qalam-backups-upload')->acceptedFileTypes(['application/zip', 'application/x-zip-compressed'])->maxSize(512000)->required()])
                ->action(function (array $data) use ($t) {
                    static::guard();
                    $source = Storage::disk('local')->path($data['file']);
                    $name = 'qalam-backup-'.now()->format('Ymd-His').'-uploaded-'.strtolower(\Illuminate\Support\Str::random(6)).'.zip';
                    $target = Backups::directory().'/'.$name;

                    if (! @rename($source, $target) && ! (@copy($source, $target) && @unlink($source))) {
                        Notification::make()->title($t('upload_failed'))->danger()->send();

                        return;
                    }

                    Notification::make()->title($t('uploaded'))->body($name)->success()->send();
                }),
            Action::make('fetchRemote')->label($t('fetch_remote'))->icon('heroicon-o-cloud-arrow-down')->color('gray')
                ->visible(fn () => BackupConfig::get()['remote'] !== 'none')
                ->schema([Select::make('name')->label($t('remote_file'))->required()->native(false)->options(function () {
                    if (! static::canAccess()) {
                        return [];
                    }

                    try {
                        $remote = Backups::remote();
                        $files = $remote ? array_reverse($remote->list()) : [];
                        $remote?->close();

                        return array_combine($files, $files) ?: [];
                    } catch (Throwable) {
                        return [];
                    }
                })])
                ->action(function (array $data) use ($t) {
                    static::guard();

                    $name = basename((string) ($data['name'] ?? ''));

                    // Only real backup archive names, so a crafted value cannot overwrite other files
                    // (such as the folder's deny rules) in the backup directory.
                    if (! Backups::validName($name)) {
                        Notification::make()->title($t('failed'))->danger()->send();

                        return;
                    }

                    try {
                        $remote = Backups::remote();
                        $remote->get($data['name'], Backups::directory().'/'.$name);
                        $remote->close();
                        Notification::make()->title($t('fetched'))->success()->send();
                    } catch (Throwable $e) {
                        Notification::make()->title($t('failed'))->body($e->getMessage())->danger()->send();
                    }
                }),
        ];
    }

    public function downloadAction(): Action
    {
        return Action::make('download')->label(__('backups.download'))->icon('heroicon-o-arrow-down-tray')->color('gray')->size('sm')
            ->action(function (array $arguments): BinaryFileResponse {
                static::guard();

                return response()->download(Backups::path((string) $arguments['name']));
            });
    }

    public function restoreAction(): Action
    {
        $t = fn (string $key, array $r = []) => __('backups.'.$key, $r);

        return Action::make('restore')->label($t('restore'))->icon('heroicon-o-arrow-uturn-left')->color('warning')->size('sm')
            ->requiresConfirmation()
            ->modalHeading($t('restore_heading'))
            ->modalDescription($t('restore_warning').' '.$t('restore_migration_note'))
            ->schema([
                TextInput::make('confirm')->label($t('restore_type'))->required()->in(['RESTORE'])->extraInputAttributes(['dir' => 'ltr']),
                // Only needed for archives this site did not sign (another site, an older version, or
                // a changed APP_KEY). A tampered archive could otherwise plant plugin code.
                Toggle::make('trusted')->label($t('trust_backup'))->helperText($t('trust_backup_help'))->default(false),
            ])
            ->action(function (array $arguments, array $data) use ($t) {
                static::guard();

                try {
                    $file = Backups::path((string) $arguments['name']);
                    Backups::create('prerestore', $file);
                    $result = Backups::restore($file, (bool) ($data['trusted'] ?? false));
                    $body = $t('restored_detail', $result);

                    if ($result['moved']) {
                        $body .= ' '.$t('migrated_detail', $result);
                    }

                    if ($result['preserved']) {
                        $body .= ' '.$t('identity_kept');
                    }

                    Notification::make()->title($t('restored'))->body($body)->success()->persistent()->send();
                    $this->redirect(static::getUrl());
                } catch (Throwable $e) {
                    Notification::make()->title($t('restore_failed'))->body($e->getMessage())->danger()->persistent()->send();
                }
            });
    }

    public function deleteAction(): Action
    {
        return Action::make('delete')->label(__('backups.delete'))->icon('heroicon-o-trash')->color('danger')->size('sm')->iconButton()
            ->requiresConfirmation()
            ->action(function (array $arguments) {
                static::guard();
                Backups::delete((string) $arguments['name']);
            });
    }

    public function form(Schema $schema): Schema
    {
        $t = fn (string $key) => __('backups.'.$key);
        $remote = fn (Get $get) => $get('remote') !== 'none';
        $server = fn (Get $get) => in_array($get('remote'), Backups::BUILT_IN, true);
        $extension = fn (Get $get) => isset(Backups::remotes()[(string) $get('remote')]);
        $username = fn (Get $get) => $get('remote') === 's3' ? $t('access_key') : $t('username');
        $password = fn (Get $get) => $get('remote') === 's3' ? $t('secret_key') : $t('password');

        return $schema
            ->statePath('data')
            ->components([
                Section::make($t('schedule'))->columns(3)->schema([
                    Select::make('frequency')->label($t('frequency'))->options(['off' => $t('off'), 'daily' => $t('daily'), 'weekly' => $t('weekly'), 'monthly' => $t('monthly')])->required()->native(false),
                    TimePicker::make('time')->label($t('time'))->seconds(false)->format('H:i')->required(),
                    TextInput::make('keep_local')->label($t('keep_local'))->numeric()->minValue(1)->maxValue(100)->required(),
                    Toggle::make('include_uploads')->label($t('include_uploads')),
                    Toggle::make('include_extensions')->label($t('include_extensions')),
                    Toggle::make('notify_failure')->label($t('notify_failure')),
                ]),
                Section::make($t('remote'))->description($t('remote_help'))->columns(3)->schema([
                    Radio::make('remote')->label($t('remote'))->hiddenLabel()->options(fn () => self::remoteOptions())->in(fn () => array_keys(self::remoteOptions()))->inline()->live()->columnSpanFull()
                        ->helperText(function (Get $get) use ($extension) {
                            $settings = $extension($get) ? Backups::remotes()[(string) $get('remote')]['settings'] : null;

                            return $settings ? new \Illuminate\Support\HtmlString(e(__('backups.remote_extension_help', ['page' => '']))
                                .' <a href="'.e($settings).'" style="text-decoration:underline">'.e(__('backups.remote_extension_page')).'</a>') : null;
                        }),
                    TextInput::make('host')->label(fn (Get $get) => $get('remote') === 's3' ? $t('endpoint') : $t('host'))->helperText(fn (Get $get) => $get('remote') === 's3' ? $t('endpoint_help') : null)->required($server)->visible($server)->maxLength(190)->extraInputAttributes(['dir' => 'ltr']),
                    TextInput::make('port')->label($t('port'))->numeric()->visible(fn (Get $get) => in_array($get('remote'), ['ftp', 'sftp'], true))->placeholder(fn (Get $get) => $get('remote') === 'sftp' ? '22' : '21'),
                    TextInput::make('bucket')->label($t('bucket'))->required(fn (Get $get) => $get('remote') === 's3')->visible(fn (Get $get) => $get('remote') === 's3')->maxLength(63)->extraInputAttributes(['dir' => 'ltr']),
                    TextInput::make('region')->label($t('region'))->helperText($t('region_help'))->visible(fn (Get $get) => $get('remote') === 's3')->maxLength(40)->placeholder('us-east-1')->extraInputAttributes(['dir' => 'ltr']),
                    TextInput::make('path')->label(fn (Get $get) => $get('remote') === 's3' ? $t('prefix') : $t('path'))->visible($server)->maxLength(190)->extraInputAttributes(['dir' => 'ltr']),
                    TextInput::make('username')->label($username)->required($server)->visible($server)->maxLength(190)->extraInputAttributes(['dir' => 'ltr', 'autocomplete' => 'off']),
                    TextInput::make('password')->label($password)->password()->revealable()->visible($server)->maxLength(190)
                        ->helperText(fn () => BackupConfig::hasPassword() ? $t('password_saved') : null)
                        ->required(fn (Get $get) => $server($get) && ! BackupConfig::hasPassword())
                        ->extraInputAttributes(['dir' => 'ltr', 'autocomplete' => 'new-password']),
                    TextInput::make('keep_remote')->label($t('keep_remote'))->numeric()->minValue(1)->maxValue(365)->visible($remote),
                    Toggle::make('passive')->label($t('passive'))->visible(fn (Get $get) => $get('remote') === 'ftp'),
                    Toggle::make('ftps')->label($t('ftps'))->helperText($t('ftps_help'))->visible(fn (Get $get) => $get('remote') === 'ftp'),
                    TextInput::make('host_key')->label($t('host_key'))->helperText($t('host_key_help'))->visible(fn (Get $get) => $get('remote') === 'sftp')->maxLength(80)->extraInputAttributes(['dir' => 'ltr']),
                ]),
            ]);
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);

        $state = Arr::except($this->form->getState(), ['last_run', 'last_status', 'last_message']);

        if (trim((string) ($state['password'] ?? '')) === '') {
            unset($state['password']);
        }

        BackupConfig::save($state);
        $this->data['password'] = '';
        Notification::make()->title(__('backups.saved'))->success()->send();
    }

    public function testRemote(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->save();

        try {
            $remote = Backups::remote();

            if (! $remote) {
                return;
            }

            $count = count($remote->list());
            $remote->close();
            Notification::make()->title(__('backups.remote_ok', ['count' => $count]))->success()->send();
        } catch (Throwable $e) {
            Notification::make()->title(__('backups.remote_failed'))->body($e->getMessage())->danger()->send();
        }
    }
}
