<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Filament\Pages\Dashboard;
use App\Updater\UpdateNotice;
use Illuminate\Http\RedirectResponse;

class UpdateNoticeController
{
    public function dismiss(UpdateNotice $notice): RedirectResponse
    {
        $user = auth()->user();
        abort_unless($user?->can('updates.manage'), 403);

        $notice->dismiss($user);

        $previous = url()->previous();
        $admin = rtrim(Dashboard::getUrl(), '/');

        return redirect()->to($previous === $admin || str_starts_with($previous, $admin.'/') ? $previous : $admin);
    }
}
