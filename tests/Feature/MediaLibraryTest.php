<?php

namespace Tests\Feature;

use App\Console\Commands\ScanMedia;
use App\Models\Category;
use App\Models\MediaItem;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Ortam kütüphanesi: otomatik kayıt, klasör tarama, arama uç noktası, kullanım denetimi. */
class MediaLibraryTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('medya');
        $this->admin = User::factory()->create(['is_admin' => true, 'role' => 'admin']);
    }

    private function image(string $path): void
    {
        Storage::disk('medya')->put($path, UploadedFile::fake()->image('x.jpg', 40, 30)->getContent());
    }

    public function test_product_image_is_registered_in_library(): void
    {
        $this->image('urunler/vazo.jpg');
        $p = Product::create(['name' => 'Vazo', 'slug' => 'vazo', 'price' => 10, 'is_active' => true]);
        $p->images()->create(['path' => 'urunler/vazo.jpg', 'sort' => 0]);

        $m = MediaItem::where('path', 'urunler/vazo.jpg')->first();
        $this->assertNotNull($m);
        $this->assertSame('urunler', $m->folder);
        $this->assertSame(40, $m->width);
        $this->assertSame(['Ürün' => ['Vazo']], $m->usages());
    }

    public function test_scan_adds_missing_files_and_removes_stale_records(): void
    {
        $this->image('urunler/a.jpg');
        $this->image('slider/b.png');
        MediaItem::create(['path' => 'urunler/silinmis.jpg', 'name' => 'silinmis.jpg']);

        [$added, $removed] = ScanMedia::sync();

        $this->assertSame([2, 1], [$added, $removed]);
        $this->assertEqualsCanonicalizing(['urunler/a.jpg', 'slider/b.png'], MediaItem::pluck('path')->all());
        $this->assertSame([0, 0], ScanMedia::sync()); // tekrar çalıştırılabilir
    }

    public function test_search_endpoint_requires_panel_user_and_filters_images(): void
    {
        $this->image('urunler/kirmizi-vazo.jpg');
        $this->image('urunler/mavi-tabak.jpg');
        Storage::disk('medya')->put('ortam/katalog.pdf', '%PDF-1.4');
        ScanMedia::sync();

        $this->getJson('/admin-api/ortam')->assertForbidden();
        $this->actingAs(User::factory()->create())->getJson('/admin-api/ortam')->assertForbidden();

        $res = $this->actingAs($this->admin)->getJson('/admin-api/ortam?q=vazo')->assertOk();
        $this->assertSame(['urunler/kirmizi-vazo.jpg'], array_column($res->json('items'), 'path'));
        $all = $this->getJson('/admin-api/ortam')->assertOk()->json('items');
        $this->assertCount(2, $all); // PDF görsel değil, seçicide çıkmaz
    }

    public function test_usage_detection_and_file_removed_on_delete(): void
    {
        $this->image('kategoriler/k.jpg');
        $this->image('ortam/bos.jpg');
        Category::create(['name' => 'Vazolar', 'slug' => 'vazolar', 'image' => 'kategoriler/k.jpg']);
        ScanMedia::sync();

        $this->assertTrue(MediaItem::where('path', 'kategoriler/k.jpg')->first()->isUsed());
        $free = MediaItem::where('path', 'ortam/bos.jpg')->first();
        $this->assertFalse($free->isUsed());

        $free->delete();
        Storage::disk('medya')->assertMissing('ortam/bos.jpg');
    }

    public function test_pick_from_library_adds_images_to_product(): void
    {
        $this->image('urunler/eski.jpg');
        $this->image('ortam/yeni-1.jpg');
        $this->image('ortam/yeni-2.jpg');
        ScanMedia::sync();
        $p = Product::create(['name' => 'Vazo', 'slug' => 'vazo', 'price' => 10, 'is_active' => true]);
        $p->images()->create(['path' => 'urunler/eski.jpg', 'sort' => 0]);

        $this->actingAs($this->admin)->get('/admin/products/'.$p->id.'/edit')->assertOk()->assertSee('Ortamdan seç');

        \Livewire\Livewire::actingAs($this->admin)
            ->test(\App\Filament\Resources\Products\Pages\EditProduct::class, ['record' => $p->getRouteKey()])
            ->callAction(\Filament\Actions\Testing\TestAction::make('pickFromLibrary')->schemaComponent('gorseller'),
                data: ['paths' => ['ortam/yeni-2.jpg', 'urunler/eski.jpg', 'ortam/yeni-1.jpg']])
            ->assertHasNoActionErrors()
            ->call('save')
            ->assertHasNoFormErrors();

        \Livewire\Livewire::actingAs($this->admin)
            ->test(\App\Filament\Resources\Products\Pages\EditProduct::class, ['record' => $p->getRouteKey()])
            ->mountAction(\Filament\Actions\Testing\TestAction::make('pickFromLibrary')->schemaComponent('gorseller'))
            ->assertMountedActionModalSeeHtml('lusso-mp')->assertMountedActionModalSeeHtml('admin-api');

        // Sıra korunur, zaten ekli olan tekrar eklenmez.
        $this->assertSame(['urunler/eski.jpg', 'ortam/yeni-2.jpg', 'ortam/yeni-1.jpg'], $p->images()->pluck('path')->all());
    }

    public function test_bulk_upload_adds_many_photos_with_original_names(): void
    {
        $this->image('urunler/Kırmızı Vazo.jpg'); // aynı adda dosya zaten var → üstüne yazılmaz
        $p = Product::create(['name' => 'Vazo', 'slug' => 'vazo', 'price' => 10, 'is_active' => true]);

        \Livewire\Livewire::actingAs($this->admin)
            ->test(\App\Filament\Resources\Products\Pages\EditProduct::class, ['record' => $p->getRouteKey()])
            ->callAction(\Filament\Actions\Testing\TestAction::make('uploadMany')->schemaComponent('gorseller'), data: ['files' => [
                UploadedFile::fake()->image('Kırmızı Vazo.jpg', 40, 40),
                UploadedFile::fake()->image('IMG_2041.JPG', 40, 40),
                UploadedFile::fake()->image('yan#görünüş?.png', 40, 40),
            ]])
            ->assertHasNoActionErrors()
            ->call('save')
            ->assertHasNoFormErrors();

        $paths = $p->images()->pluck('path')->all();
        $this->assertSame(['urunler/Kırmızı Vazo-1.jpg', 'urunler/IMG_2041.jpg', 'urunler/yan görünüş.png'], $paths);
        foreach ($paths as $path) {
            Storage::disk('medya')->assertExists($path);
            $this->assertNotNull(MediaItem::where('path', $path)->first(), "Ortam'da yok: $path");
        }
        // Adres boşluk ve Türkçe harfleri kodlar.
        $this->assertStringEndsWith('/medya/urunler/K%C4%B1rm%C4%B1z%C4%B1%20Vazo-1.jpg', media_url($paths[0]));
    }

    public function test_library_page_loads_for_catalog_editor_not_for_order_staff(): void
    {
        $this->image('urunler/a.jpg');
        ScanMedia::sync();

        $this->actingAs($this->admin)->get('/admin/ortam')->assertOk()->assertSee('Ortam')->assertSee('a.jpg')->assertSee('Yeni dosya yükle');

        // Ortam'a yükleme: dosya ortam/YYYY/MM altına gider, özgün adıyla listelenir.
        \Livewire\Livewire::actingAs($this->admin)
            ->test(\App\Filament\Resources\MediaItems\Pages\ManageMediaItems::class)
            ->callAction('upload', data: ['files' => [UploadedFile::fake()->image('Salon Vazosu.jpg', 50, 50)]])
            ->assertHasNoActionErrors();
        $m = MediaItem::where('folder', 'ortam')->first();
        $this->assertNotNull($m);
        $this->assertSame('ortam/'.now()->format('Y/m').'/Salon Vazosu.jpg', $m->path);
        $this->assertSame('Salon Vazosu.jpg', $m->name);
        Storage::disk('medya')->assertExists($m->path);
        $this->actingAs(User::factory()->create(['is_admin' => true, 'role' => 'catalog']))->get('/admin/ortam')->assertOk();
        $this->actingAs(User::factory()->create(['is_admin' => true, 'role' => 'orders']))->get('/admin/ortam')->assertForbidden();
    }
}
