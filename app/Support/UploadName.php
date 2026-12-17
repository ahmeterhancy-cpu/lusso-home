<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * Yüklenen dosyanın özgün adını korur ("Salon Vazosu.jpg" → "Salon Vazosu.jpg").
 * Yalnız adreste sorun çıkaran işaretler ayıklanır; aynı adda dosya varsa
 * WordPress gibi sonuna -1, -2 … eklenir, böylece eski dosyanın üstüne yazılmaz.
 */
class UploadName
{
    public static function keep(TemporaryUploadedFile $file, string $directory, string $disk = 'medya'): string
    {
        $ext = strtolower($file->getClientOriginalExtension() ?: $file->guessExtension() ?: 'bin');
        $base = self::clean(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME));

        return self::unique($base, $ext, $directory, $disk);
    }

    /** Ad gövdesini temizler: yol ve adres için tehlikeli işaretler, denetim karakterleri, fazla boşluk. */
    public static function clean(string $name): string
    {
        $name = preg_replace('/[\x00-\x1F\x7F\/\\\\?%*:|"<>#&+]+/u', ' ', $name) ?? '';
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '', " .-_");

        return mb_substr($name, 0, 120) ?: 'dosya';
    }

    public static function unique(string $base, string $ext, string $directory, string $disk = 'medya'): string
    {
        $dir = trim($directory, '/');
        $storage = Storage::disk($disk);
        $name = "$base.$ext";
        for ($i = 1; $storage->exists(($dir !== '' ? "$dir/" : '').$name); $i++) {
            $name = "$base-$i.$ext";
        }

        return $name;
    }
}
