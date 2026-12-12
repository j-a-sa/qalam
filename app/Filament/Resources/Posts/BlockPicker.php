<?php

declare(strict_types=1);

namespace App\Filament\Resources\Posts;

use App\Plugins\PluginManager;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\RichEditor\RichEditorTool;
use Filament\Support\Icons\Heroicon;

/**
 * Page sections in a content editor: the picker sorted into searchable groups, and move up, move down
 * and duplicate for the selected section in a small toolbar beside it (Alt+F10 moves focus there).
 */
final class BlockPicker
{
    public const TOOLS = ['moveBlockUp', 'moveBlockDown', 'duplicateBlock'];

    private const SELECTED = '(() => { const e = $getEditor(); const s = e?.state.selection; if (! s?.node || s.node.type.name !== \'customBlock\') return; const $p = s.$from; const i = $p.index(); const parent = $p.parent; const size = s.node.nodeSize; let tr = e.state.tr; let at = s.from; %s e.view.dispatch(tr.setSelection(s.constructor.create(tr.doc, at)).scrollIntoView()); e.view.focus(); })()';

    private const MOVE_UP = 'if (i === 0) return; at = s.from - parent.child(i - 1).nodeSize; tr = tr.delete(s.from, s.from + size).insert(at, s.node);';

    private const MOVE_DOWN = 'if (i >= parent.childCount - 1) return; at = s.from + parent.child(i + 1).nodeSize; tr = tr.delete(s.from, s.from + size).insert(at, s.node);';

    private const DUPLICATE = 'at = s.from + size; tr = tr.insert(at, s.node.type.create({ ...s.node.attrs }));';

    public static function apply(RichEditor $editor): RichEditor
    {
        return $editor
            ->customBlocks(fn () => app(PluginManager::class)->groupedEditorBlocks())
            ->searchableCustomBlocks()
            ->customBlocksGrid()
            ->tools(self::tools())
            ->floatingToolbars(fn (RichEditor $component) => [...$component->getDefaultFloatingToolbars(), 'customBlock' => self::TOOLS]);
    }

    /** @return array<RichEditorTool> */
    public static function tools(): array
    {
        $tool = fn (string $name, string $label, Heroicon $icon, string $step) => RichEditorTool::make($name)
            ->label(__('blocks.tools.'.$label))
            ->icon($icon)
            ->activeKey('customBlock')
            ->activeStyling(false)
            ->jsHandler(sprintf(self::SELECTED, $step));

        return [
            $tool('moveBlockUp', 'move_up', Heroicon::ArrowUp, self::MOVE_UP),
            $tool('moveBlockDown', 'move_down', Heroicon::ArrowDown, self::MOVE_DOWN),
            $tool('duplicateBlock', 'duplicate', Heroicon::DocumentDuplicate, self::DUPLICATE),
        ];
    }
}
