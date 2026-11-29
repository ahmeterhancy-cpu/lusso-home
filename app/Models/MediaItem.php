<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Ortam kütüphanesindeki bir dosya. Dosyanın kendisi `medya` diskinde (public/medya) durur;
 * bu kayıt aramak, seçmek ve kullanıldığı yerleri göstermek içindir.
 */
class MediaItem extends Model
{
    protected $guarded = [];

    protected $casts = ['size' => 'int', 'width' => 'int', 'height' => 'int'];

    public const IMAGE_EXT = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'svg'];

    protected static function booted(): void
    {
        // Kayıt silinince dosya da sunucudan kalkar (panel yalnız kullanılmayanları siler).
        static::deleted(fn (self $m) => Storage::disk('medya')->delete($m->path));
    }

    public function uploader():\Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function url(): ?string
    {
        return media_url($this->path);
    }

    public function isImage(): bool
    {
        return in_array(strtolower(pathinfo($this->path, PATHINFO_EXTENSION)), self::IMAGE_EXT, true);
    }

    public function extension(): string
    {
        return strtoupper(pathinfo($this->path, PATHINFO_EXTENSION));
    }

    public function humanSize(): string
    {
        $b = (int) $this->size;

        return $b >= 1048576 ? number_format($b / 1048576, 1, ',', '.').' MB' : max(1, (int) round($b / 1024)).' KB';
    }

    /** Diskteki bir dosyayı kütüphaneye ekler (varsa dokunmaz). Dosya yoksa null döner. */
    public static function register(?string $path, array $extra = []): ?self
    {
        $path = ltrim((string) $path, '/');
        if ($path === '' || str_starts_with($path, 'http')) {
            return null;
        }
        if ($item = self::where('path', $path)->first()) {
            return $item;
        }
        $disk = Storage::disk('medya');
        if (! $disk->exists($path)) {
            return null;
        }

        return self::create(array_merge(self::describe($path), $extra));
    }

    /** Dosyanın boyut, tür ve (görselse) ölçü bilgisi. */
    public static function describe(string $path): array
    {
        $full = Storage::disk('medya')->path($path);
        $dims = null;
        if (in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif'], true)) {
            $dims = @getimagesize($full) ?: null;
        }

        return [
            'path' => $path,
            'name' => pathinfo($path, PATHINFO_BASENAME),
            'folder' => Str::contains($path, '/') ? Str::before($path, '/') : null,
            'mime' => $dims['mime'] ?? (@mime_content_type($full) ?: null),
            'size' => @filesize($full) ?: null,
            'width' => $dims[0] ?? null,
            'height' => $dims[1] ?? null,
        ];
    }

    /** Dosyanın kullanıldığı yerler: ['Ürün' => [...adlar], ...]. */
    public function usages(): array
    {
        $out = [];
        $products = Product::whereHas('images', fn ($q) => $q->where('path', $this->path))->pluck('name')->all();
        if ($products) {
            $out['Ürün'] = $products;
        }
        foreach (['Kategori' => [Category::class, 'name'], 'Slayt' => [Slide::class, 'title'], 'Blog yazısı' => [Post::class, 'title']] as $label => [$model, $col]) {
            $names = $model::where('image', $this->path)->pluck($col)->map(fn ($n) => $n ?: '(adsız)')->all();
            if ($names) {
                $out[$label] = $names;
            }
        }
        if (DB::table('settings')->where('value', 'like', '%'.addcslashes(str_replace('/', '\\/', $this->path), '%_').'%')
            ->orWhere('value', 'like', '%'.addcslashes($this->path, '%_').'%')->exists()) {
            $out['Site görünümü'] = ['Site ayarlarında kullanılıyor'];
        }

        return $out;
    }

    public function isUsed(): bool
    {
        return $this->usages() !== [];
    }
}
