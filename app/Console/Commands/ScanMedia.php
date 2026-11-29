<?php

namespace App\Console\Commands;

use App\Models\MediaItem;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * public/medya klasörünü tarar: Ortam kütüphanesinde olmayan dosyaları ekler,
 * diskten silinmiş dosyaların kayıtlarını kaldırır. Tekrar çalıştırılabilir.
 */
class ScanMedia extends Command
{
    protected $signature = 'lusso:ortam-tara';

    protected $description = 'Ortam kütüphanesini medya klasörüyle eşitler';

    public function handle(): int
    {
        [$added, $removed] = self::sync();
        $this->info("Eklenen: $added, kaldırılan: $removed, toplam: ".MediaItem::count());

        return self::SUCCESS;
    }

    /** @return array{0:int,1:int} [eklenen, kaldırılan] */
    public static function sync(): array
    {
        $files = collect(Storage::disk('medya')->allFiles())
            ->reject(fn ($p) => str_starts_with(basename($p), '.'))
            ->values();
        $known = MediaItem::pluck('path')->flip();

        $added = 0;
        $rows = [];
        $now = now();
        foreach ($files as $path) {
            if (isset($known[$path])) {
                continue;
            }
            // Tarih: dosyanın diskteki tarihi (Ortam'da "en yeni" sıralaması anlamlı olsun).
            $mtime = @filemtime(Storage::disk('medya')->path($path));
            $at = $mtime ? \Illuminate\Support\Carbon::createFromTimestamp($mtime) : $now;
            $rows[] = MediaItem::describe($path) + ['created_at' => $at, 'updated_at' => $now];
            if (count($rows) === 500) {
                MediaItem::insert($rows);
                $added += 500;
                $rows = [];
            }
        }
        if ($rows) {
            MediaItem::insert($rows);
            $added += count($rows);
        }

        $onDisk = $files->flip();
        $gone = MediaItem::pluck('path')->reject(fn ($p) => isset($onDisk[$p]))->values();
        $gone->chunk(500)->each(fn ($c) => MediaItem::whereIn('path', $c->all())->delete());

        return [$added, $gone->count()];
    }
}
