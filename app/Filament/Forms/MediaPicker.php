<?php

namespace App\Filament\Forms;

use Filament\Forms\Components\Field;

/**
 * Ortam kütüphanesinden görsel seçme alanı. Durum: seçilen dosya yollarının listesi
 * (medya diskine göre, ör. ["urunler/vazo.jpg"]). Arama /admin-api/ortam üzerinden yapılır.
 */
class MediaPicker extends Field
{
    protected string $view = 'filament.forms.media-picker';

    protected bool $multiple = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->default([]);
    }

    public function multiple(bool $condition = true): static
    {
        $this->multiple = $condition;

        return $this;
    }

    public function isMultiple(): bool
    {
        return $this->multiple;
    }
}
