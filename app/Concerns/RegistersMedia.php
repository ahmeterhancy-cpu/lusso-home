<?php

namespace App\Concerns;

use App\Models\MediaItem;

/**
 * Kaydedilen modeldeki görsel yollarını Ortam kütüphanesine ekler; böylece ürün,
 * kategori veya slayt formundan yüklenen her dosya Ortam'da da görünür.
 * Kullanan model `protected array $mediaAttributes = ['image'];` tanımlar.
 */
trait RegistersMedia
{
    public static function bootRegistersMedia(): void
    {
        static::saved(function ($model) {
            foreach ($model->mediaAttributes ?? ['image'] as $attr) {
                if ($model->wasChanged($attr) || $model->wasRecentlyCreated) {
                    MediaItem::register($model->getAttribute($attr), ['uploaded_by' => auth()->id()]);
                }
            }
        });
    }
}
