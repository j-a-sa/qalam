<?php

declare(strict_types=1);

namespace App\Filament\Auth;

use Filament\Auth\Pages\EditProfile as BaseEditProfile;
use Filament\Forms\Components\Select;
use Filament\Schemas\Schema;

class EditProfile extends BaseEditProfile
{
    public static function canAccess(): bool
    {
        return ! (auth()->user()?->isDemoAccount() ?? false) && parent::canAccess();
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            $this->getNameFormComponent(),
            $this->getEmailFormComponent(),
            Select::make('locale')
                ->label(__('admin.profile.locale'))
                ->options(collect(config('qalam.locales'))->map(fn (array $locale) => $locale['name'])->all())
                ->required()
                ->native(false),
            $this->getPasswordFormComponent(),
            $this->getPasswordConfirmationFormComponent(),
            $this->getCurrentPasswordFormComponent(),
        ]);
    }

    protected function afterSave(): void
    {
        $this->redirect(static::getUrl(), navigate: false);
    }
}
