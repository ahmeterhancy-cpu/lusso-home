<?php

namespace App\Filament\Resources\MediaItems;

use App\Models\MediaItem;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use UnitEnum;

/** WordPress "Ortam" benzeri: yüklenen tüm görsel ve dosyalar tek yerde. */
class MediaItemResource extends Resource
{
    protected static ?string $model = MediaItem::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-photo';

    protected static string|UnitEnum|null $navigationGroup = 'İçerik';

    protected static ?int $navigationSort = -10;

    protected static ?string $navigationLabel = 'Ortam';

    protected static ?string $modelLabel = 'Dosya';

    protected static ?string $pluralModelLabel = 'Ortam';

    protected static ?string $slug = 'ortam';

    /** Ürün editörü de içerik editörü de kullanır. */
    public static function canAccess(): bool
    {
        $u = auth()->user();

        return (bool) ($u?->canArea('catalog') || $u?->canArea('content'));
    }

    public const FOLDERS = [
        'urunler' => 'Ürün görselleri', 'ortam' => 'Ortam\'a yüklenenler', 'kategoriler' => 'Kategoriler',
        'slider' => 'Slider', 'blog' => 'Blog', 'site' => 'Site görünümü',
    ];

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Html::make(fn (?MediaItem $record) => $record ? self::preview($record) : null)->columnSpanFull(),
            TextInput::make('name')->label('Ad')->maxLength(250),
            TextInput::make('alt')->label('Alternatif metin')->maxLength(250)
                ->helperText('Görme engelliler ve arama motorları için kısa açıklama.'),
        ]);
    }

    private static function preview(MediaItem $m): HtmlString
    {
        $url = e($m->url());
        $img = $m->isImage()
            ? "<img src=\"$url\" alt=\"\" style=\"max-height:320px;max-width:100%;margin:0 auto;display:block;object-fit:contain;background:#f4f4f5;border-radius:8px\">"
            : '<div style="padding:40px;text-align:center;background:#f4f4f5;border-radius:8px;font-weight:600">'.e($m->extension()).' dosyası</div>';
        $info = [
            'Adres' => "<input readonly value=\"$url\" onclick=\"this.select()\" style=\"width:100%;font-size:12px;padding:4px 6px;border:1px solid #d4d4d8;border-radius:6px\">",
            'Dosya' => e($m->path),
            'Boyut' => e($m->humanSize()).($m->width ? ' · '.$m->width.'×'.$m->height.' px' : ''),
            'Yüklenme' => e($m->created_at?->timezone('Asia/Famagusta')->format('d.m.Y H:i') ?? '—').($m->uploader ? ' · '.e($m->uploader->name) : ''),
        ];
        $usages = $m->usages();
        $info['Kullanıldığı yer'] = $usages
            ? collect($usages)->map(fn ($names, $label) => '<b>'.e($label).':</b> '.e(implode(', ', array_slice($names, 0, 5))).(count($names) > 5 ? ' +'.(count($names) - 5) : ''))->implode('<br>')
            : '<span style="color:#71717a">Hiçbir yerde kullanılmıyor</span>';
        $rows = collect($info)->map(fn ($v, $k) => "<tr><td style=\"padding:4px 12px 4px 0;color:#71717a;white-space:nowrap;vertical-align:top\">$k</td><td style=\"padding:4px 0\">$v</td></tr>")->implode('');

        return new HtmlString($img.'<table style="width:100%;margin-top:12px;font-size:13px">'.$rows.'</table>');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->contentGrid(['default' => 2, 'sm' => 3, 'md' => 4, 'xl' => 6])
            ->paginated([24, 48, 96])
            ->defaultPaginationPageOption(48)
            ->columns([
                Stack::make([
                    ImageColumn::make('path')->label('')->disk('medya')
                        ->getStateUsing(fn (MediaItem $record) => $record->isImage() ? $record->path : null)
                        ->defaultImageUrl(fn (MediaItem $record) => self::fileIcon($record))
                        ->width('100%')->height(150)
                        ->extraImgAttributes(['style' => 'object-fit:contain;background:#f4f4f5;border-radius:8px;width:100%;height:150px', 'loading' => 'lazy']),
                    TextColumn::make('name')->label('Ad')->searchable(['name', 'path', 'alt'])->size('xs')->lineClamp(1)
                        ->extraAttributes(['style' => 'margin-top:6px;word-break:break-all']),
                    TextColumn::make('size')->size('xs')->color('gray')
                        ->formatStateUsing(fn (MediaItem $record) => $record->extension().' · '.$record->humanSize().($record->width ? ' · '.$record->width.'×'.$record->height : '')),
                ]),
            ])
            ->filters([
                SelectFilter::make('folder')->label('Klasör')->options(self::FOLDERS),
                SelectFilter::make('type')->label('Tür')->options(['image' => 'Görseller', 'file' => 'Diğer dosyalar'])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        'image' => $query->where('mime', 'like', 'image/%'),
                        'file' => $query->where(fn ($q) => $q->whereNull('mime')->orWhere('mime', 'not like', 'image/%')),
                        default => $query,
                    }),
            ])
            ->recordActions([
                EditAction::make()->label('Ayrıntı')->icon('heroicon-o-pencil-square')->modalHeading(fn (MediaItem $record) => $record->name)->modalWidth('2xl'),
                Action::make('open')->label('Aç')->icon('heroicon-o-arrow-top-right-on-square')->color('gray')
                    ->url(fn (MediaItem $record) => $record->url(), true),
                DeleteAction::make()->label('Sil')
                    ->modalDescription('Dosya sunucudan kalıcı olarak silinir.')
                    ->before(function (MediaItem $record, DeleteAction $action) {
                        if ($u = $record->usages()) {
                            Notification::make()->danger()->title('Bu dosya kullanılıyor, silinmedi')
                                ->body(collect($u)->map(fn ($n, $l) => $l.': '.implode(', ', array_slice($n, 0, 3)))->implode(' · '))->send();
                            $action->cancel();
                        }
                    }),
            ])
            ->toolbarActions([
                BulkAction::make('delete')->label('Seçilenleri sil')->icon('heroicon-o-trash')->color('danger')
                    ->requiresConfirmation()->modalDescription('Kullanılmayan dosyalar sunucudan kalıcı olarak silinir; bir yerde kullanılanlar atlanır.')
                    ->action(function (Collection $records) {
                        $deleted = 0;
                        $skipped = 0;
                        foreach ($records as $m) {
                            if ($m->isUsed()) {
                                $skipped++;
                            } else {
                                $m->delete();
                                $deleted++;
                            }
                        }
                        Notification::make()->success()->title("$deleted dosya silindi".($skipped ? ", $skipped kullanımda olduğu için atlandı" : ''))->send();
                    })->deselectRecordsAfterCompletion(),
            ]);
    }

    private static function fileIcon(MediaItem $m): string
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="160" height="150"><rect width="160" height="150" fill="#f4f4f5"/>'
            .'<text x="80" y="82" font-family="sans-serif" font-size="22" font-weight="700" fill="#71717a" text-anchor="middle">'.e($m->extension()).'</text></svg>';

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageMediaItems::route('/')];
    }
}
