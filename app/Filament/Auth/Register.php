<?php

declare(strict_types=1);

namespace App\Filament\Auth;

use App\Core\Audit\Audit;
use App\Core\Content\PrivacyPage;
use App\Core\Users\Registration;
use App\Models\User;
use Filament\Auth\Http\Responses\Contracts\RegistrationResponse;
use Filament\Auth\Pages\Register as BaseRegister;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Exposed;
use Filament\Support\Components\Attributes\Unexposed;
use Illuminate\Database\Eloquent\Model;
use SensitiveParameter;

/** The sign-up page: open only while Settings > Sign-up allows it, and never to a role that can run the site. */
class Register extends BaseRegister
{
    #[Unexposed]
    public function mount(): void
    {
        abort_unless(Registration::enabled() && Registration::defaultRole() !== null, 404);

        parent::mount();
    }

    #[Exposed]
    public function register(): ?RegistrationResponse
    {
        abort_unless(Registration::enabled() && Registration::defaultRole() !== null, 404);

        return parent::register();
    }

    #[Unexposed]
    public function form(Schema $schema): Schema
    {
        $privacy = PrivacyPage::url();

        return $schema->components([
            $this->getNameFormComponent(),
            $this->getEmailFormComponent(),
            $this->getPasswordFormComponent(),
            $this->getPasswordConfirmationFormComponent(),
            Html::make(fn () => '<p class="text-sm text-gray-500">'.e(__('settings.privacy.signup_notice')).' <a class="underline" target="_blank" rel="privacy-policy" href="'.e((string) $privacy).'">'.e(__('settings.privacy.link')).'</a></p>')
                ->visible($privacy !== null),
        ]);
    }

    protected function handleRegistration(#[SensitiveParameter] array $data): Model
    {
        $user = new User(array_intersect_key($data, array_flip(['name', 'email', 'password'])));
        $user->locale = app()->getLocale();
        $user->signingUp = true;
        $user->save();
        $user->assignRole((string) Registration::defaultRole());

        Audit::record('auth.signup', $user, ['role' => Registration::defaultRole()], user: $user);

        return $user;
    }
}
