<?php

declare(strict_types=1);

namespace App\Filament\Pages\MaintenanceTools;

use App\Core\Privacy\PersonalData as Records;
use App\Filament\Clusters\MaintenanceTools;
use App\Models\ActivityLog;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * System → Maintenance & Tools → Personal data: answers a person's request to see or erase what the
 * site stores about their email address, across core and every active plugin.
 */
class PersonalData extends Page
{
    protected static ?string $cluster = MaintenanceTools::class;

    protected static ?string $slug = 'personal-data';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-finger-print';

    protected static ?int $navigationSort = 25;

    protected string $view = 'admin.maintenance-tools.personal-data';

    public string $email = '';

    /** @var array<string, array{label: string, count: int}>|null */
    public ?array $found = null;

    /** @var array<string, array{label: string, erased: int, kept: int, reason: ?string}>|null */
    public ?array $erased = null;

    public static function canAccess(): bool
    {
        return MaintenanceTools::isSuperAdmin();
    }

    public static function getNavigationLabel(): string
    {
        return __('privacy.title');
    }

    public function getTitle(): string
    {
        return __('privacy.title');
    }

    public function updatedEmail(): void
    {
        $this->found = null;
        $this->erased = null;
    }

    public function search(): void
    {
        $email = $this->valid();

        if ($email === null) {
            return;
        }

        $this->erased = null;
        $this->found = collect(Records::export($email)['groups'])->map(fn (array $group) => ['label' => $group['label'], 'count' => count($group['items'])])->all();
    }

    public function download(): ?StreamedResponse
    {
        abort_unless(static::canAccess(), 403);
        $email = $this->valid();

        if ($email === null) {
            return null;
        }

        $data = Records::export($email);
        ActivityLog::record('privacy.export', null, ['records' => array_sum(array_map(fn (array $g) => count($g['items']), $data['groups']))]);

        return response()->streamDownload(
            fn () => print (json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)),
            'personal-data-'.now()->format('Y-m-d-His').'.json',
            ['Content-Type' => 'application/json; charset=UTF-8', 'Cache-Control' => 'private, no-store'],
        );
    }

    public function erase(): void
    {
        abort_unless(static::canAccess(), 403);
        $email = $this->valid();

        if ($email === null) {
            return;
        }

        $this->erased = Records::erase($email);
        $this->found = null;
        $erased = array_sum(array_column($this->erased, 'erased'));
        $kept = array_sum(array_column($this->erased, 'kept'));

        ActivityLog::record('privacy.erase', null, ['erased' => $erased, 'kept' => $kept]);
        Notification::make()->title(__('privacy.erased', ['erased' => $erased, 'kept' => $kept]))->success()->send();
    }

    private function valid(): ?string
    {
        $email = Records::normalize($this->email);

        if ($email === null) {
            $this->addError('email', __('privacy.invalid_email'));

            return null;
        }

        $this->resetErrorBag('email');

        return $email;
    }
}
