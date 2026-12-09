<?php

namespace Tests\Feature\Tempahan;

use App\Livewire\Tempahan\ProductEditor;
use App\Models\Product;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

class ProductGalleryTest extends PmwTestCase
{
    private function img(string $name): UploadedFile
    {
        return UploadedFile::fake()->image($name, 50, 50);
    }

    public function test_multiple_photos_are_saved_capped_at_seven_and_sent_to_customer_page(): void
    {
        Storage::fake('public');
        $product = Product::where('name', 'Double Butter Kaya Toast')->firstOrFail();

        // Gambar utama + 8 gambar tambahan dipilih: hanya 6 diterima (jumlah 7)
        Livewire::actingAs($this->owner)->test(ProductEditor::class, ['product' => $product])
            ->set('photo', $this->img('utama.jpg'))
            ->set('galleryBatch', array_map(fn ($n) => $this->img("g{$n}.jpg"), range(1, 4)))
            ->assertHasNoErrors()
            ->set('galleryBatch', array_map(fn ($n) => $this->img("h{$n}.jpg"), range(1, 4)))
            ->assertHasErrors('galleryUploads')
            ->assertCount('galleryUploads', 6)
            ->call('save')->assertHasNoErrors();

        $product->refresh();
        $this->assertCount(Product::MAX_IMAGES, $product->images());
        $this->assertCount(6, $product->gallery);
        $this->assertCount(7, Storage::disk('public')->files('products'));

        // Halaman pelanggan menerima semua gambar
        $html = $this->get('/p/pak-maon-western')->assertOk()->getContent();
        foreach ($product->images() as $url) {
            $this->assertStringContainsString(basename($url), $html);
        }

        // Had dicapai: tiada lagi gambar boleh ditambah
        Livewire::actingAs($this->owner)->test(ProductEditor::class, ['product' => $product])
            ->assertSet('gallery', $product->gallery)
            ->set('galleryBatch', [$this->img('lebih.jpg')])
            ->assertHasErrors('galleryUploads')
            ->assertCount('galleryUploads', 0);
    }

    public function test_removing_photos_deletes_files_and_promotes_first_extra_to_main(): void
    {
        Storage::fake('public');
        $product = Product::where('name', 'Double Butter Kaya Toast')->firstOrFail();

        Livewire::actingAs($this->owner)->test(ProductEditor::class, ['product' => $product])
            ->set('photo', $this->img('utama.jpg'))
            ->set('galleryBatch', [$this->img('a.jpg'), $this->img('b.jpg')])
            ->call('save')->assertHasNoErrors();
        $product->refresh();
        [$main, $a, $b] = $product->images();

        // Buang gambar tambahan pertama
        Livewire::actingAs($this->owner)->test(ProductEditor::class, ['product' => $product])
            ->call('removeGalleryImage', 0)->call('save')->assertHasNoErrors();
        $this->assertSame([$main, $b], $product->fresh()->images());
        Storage::disk('public')->assertMissing('products/'.basename($a));

        // Buang gambar utama: gambar tambahan jadi gambar utama
        Livewire::actingAs($this->owner)->test(ProductEditor::class, ['product' => $product->fresh()])
            ->call('removePhoto')->call('save')->assertHasNoErrors();
        $product->refresh();
        $this->assertSame($b, $product->image_url);
        $this->assertNull($product->gallery);
        Storage::disk('public')->assertMissing('products/'.basename($main));
        Storage::disk('public')->assertExists('products/'.basename($b));

        // Padam produk: semua fail gambar dipadam
        Livewire::actingAs($this->owner)->test(ProductEditor::class, ['product' => $product])
            ->call('removePhoto')->set('galleryBatch', [$this->img('c.jpg')])->call('save');
        $product->refresh();
        Livewire::actingAs($this->owner)->test(ProductEditor::class, ['product' => $product])->call('deleteProduct');
        $this->assertSame([], Storage::disk('public')->files('products'));
    }

    public function test_gallery_rejects_non_images(): void
    {
        Storage::fake('public');
        $product = Product::where('name', 'Double Butter Kaya Toast')->firstOrFail();

        Livewire::actingAs($this->owner)->test(ProductEditor::class, ['product' => $product])
            ->set('galleryBatch', [UploadedFile::fake()->create('virus.pdf', 10, 'application/pdf')])
            ->assertHasErrors('galleryBatch.0')
            ->assertCount('galleryUploads', 0);
    }
}
