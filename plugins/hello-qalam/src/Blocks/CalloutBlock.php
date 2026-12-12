<?php

namespace HelloQalam\Blocks;

use App\Core\Content\BlockCategory;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\RichEditor\RichContentCustomBlock;

class CalloutBlock extends RichContentCustomBlock
{
    public static function getId(): string
    {
        return 'hello-qalam-callout';
    }

    public static function category(): string
    {
        return BlockCategory::MARKETING;
    }

    public static function getLabel(): string
    {
        return __('hello-qalam::messages.callout');
    }

    public static function configureEditorAction(Action $action): Action
    {
        return $action
            ->modalHeading(__('hello-qalam::messages.callout'))
            ->schema([
                Select::make('tone')
                    ->label(__('hello-qalam::messages.tone'))
                    ->options([
                        'info' => __('hello-qalam::messages.tones.info'),
                        'success' => __('hello-qalam::messages.tones.success'),
                        'warning' => __('hello-qalam::messages.tones.warning'),
                    ])
                    ->default('info')
                    ->required(),
                Textarea::make('text')
                    ->label(__('hello-qalam::messages.text'))
                    ->required()
                    ->maxLength(1000),
            ]);
    }

    public static function toPreviewHtml(array $config): string
    {
        return static::toHtml($config, []);
    }

    public static function toHtml(array $config, array $data): string
    {
        $colors = ['info' => '#0f3d3e', 'success' => '#15803d', 'warning' => '#b45309'];
        $color = $colors[$config['tone'] ?? 'info'] ?? $colors['info'];

        return '<div class="hello-qalam-callout" style="border-inline-start:4px solid '.$color.';padding:12px 16px;border-radius:8px;background:rgba(0,0,0,.03)">'
            .nl2br(e((string) ($config['text'] ?? '')))
            .'</div>';
    }
}
