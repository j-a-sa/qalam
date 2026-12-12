<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

trait HasFeatureToggle
{
    abstract public static function featureIsOn(): bool;

    abstract public static function featureSettingsUrl(): ?string;

    public static function featureLabel(): string
    {
        return static::getNavigationLabel();
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::featureIsOn() && parent::shouldRegisterNavigation();
    }
}
