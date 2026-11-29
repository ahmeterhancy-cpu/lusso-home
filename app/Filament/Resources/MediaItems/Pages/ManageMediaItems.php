<?php

namespace App\Filament\Resources\MediaItems\Pages;

use App\Console\Commands\ScanMedia;
use App\Filament\Resources\MediaItems\MediaItemResource;
use App\Models\MediaItem;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class ManageMediaItems extends ManageRecords
{
    protected static string $resource = MediaItemResource::class;

    protected function getHeaderActions(): array
    {
        return [
            self::uploadAction(),
            Action::make('scan')->label('Klasörü tara')->icon('heroicon-o-arrow-path')->color('gray')
                ->tooltip('Sunucudaki medya klasöründe olup listede görünmeyen dosyaları ekler')
                ->action(function () {
                    @set_time_limit(300);
                    [$added, $removed] = ScanMedia::sync();
                    Notification::make()->success()->title("Tarandı: $added yeni dosya eklendi".($removed ? ", $removed eksik kayıt kaldırıldı" : ''))->send();
                }),
        ];
    }

    public static function uploadAction(): Action
    {
        return Action::make('upload')->label('Yeni dosya yükle')->icon('heroicon-o-arrow-up-tray')
            ->modalHeading('Ortam\'a dosya yükle')->modalSubmitActionLabel('Yükle')
            ->schema([
                FileUpload::make('files')->label('Dosyalar')->multiple()->disk('medya')
                    ->directory(fn () => 'ortam/'.now()->format('Y/m'))
                    ->maxSize(20480)->maxFiles(50)->panelLayout('grid')
                    ->acceptedFileTypes(['image/*', 'application/pdf', 'video/mp4', 'application/zip',
                        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/vnd.ms-excel', 'text/csv',
                        'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'])
                    ->storeFileNamesIn('names')
                    ->getUploadedFileNameForStorageUsing(fn (TemporaryUploadedFile $file) => (Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)) ?: 'dosya')
                        .'-'.Str::lower(Str::random(5)).'.'.strtolower($file->getClientOriginalExtension()))
                    ->required()
                    ->helperText('Görsel, PDF, Excel, Word veya video; dosya başına en fazla 20 MB, tek seferde 50 dosya.'),
            ])
            ->action(function (array $data) {
                $names = $data['names'] ?? [];
                $n = 0;
                foreach ((array) $data['files'] as $path) {
                    $original = $names[$path] ?? null;
                    MediaItem::register($path, ['uploaded_by' => auth()->id()])
                        ?->update(['name' => $original ?: basename($path)]);
                    $n++;
                }
                Notification::make()->success()->title("$n dosya Ortam'a yüklendi")->send();
            });
    }
}
