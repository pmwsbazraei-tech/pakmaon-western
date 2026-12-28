<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Produk jualan online (katalog landing page), milik pemilik dan dikongsi semua outletnya. */
class Product extends Model
{
    /** Gambar yang dimuat naik disimpan sebagai /media/products/{fail}, dihidang oleh laluan product.image. */
    public const UPLOAD_PREFIX = '/media/products/';

    /** Jumlah gambar maksimum bagi satu produk (gambar utama + gambar tambahan). */
    public const MAX_IMAGES = 7;

    protected $guarded = ['id'];

    protected $casts = ['has_variants' => 'boolean', 'is_hidden' => 'boolean', 'gallery' => 'array'];

    /** Semua gambar produk mengikut susunan: gambar utama dahulu, kemudian gambar tambahan. */
    public function images(): array
    {
        return array_values(array_filter([$this->image_url, ...($this->gallery ?? [])]));
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'product_category_id');
    }

    /** Pautan pilihan ke menu food cost. */
    public function menu(): BelongsTo
    {
        return $this->belongsTo(Menu::class);
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class)->orderBy('sort');
    }

    public function activeVariants(): HasMany
    {
        return $this->variants()->where('is_active', true);
    }

    /** Variant group yang ditick pada produk ini. */
    public function variantGroups(): BelongsToMany
    {
        return $this->belongsToMany(VariantGroup::class)->orderBy('sort')->orderBy('variant_groups.id');
    }

    /**
     * Selaraskan pautan product_variants dengan semua pilihan dalam group yang ditick.
     * Nama/harga disalin dari pilihan; pautan yang tidak lagi berkenaan dinyahaktifkan (sejarah pesanan kekal).
     */
    public function syncVariantLinks(): void
    {
        $groups = $this->variantGroups()->where('is_active', true)->with('activeVariants')->get();
        $keep = [];
        foreach ($groups->values() as $gi => $g) {
            foreach ($g->activeVariants->values() as $vi => $v) {
                $link = $this->variants()->firstOrNew(['variant_id' => $v->id]);
                $link->fill([
                    'name' => $v->name, 'sku' => $v->sku, 'price_cents' => $v->price_cents, 'promo_price_cents' => $v->promo_price_cents,
                    'stock' => null, 'max_per_order' => null, 'is_active' => true, 'sort' => $gi * 1000 + $vi,
                ])->save();
                $keep[] = $link->id;
            }
        }
        $this->variants()->whereNotIn('id', $keep)->update(['is_active' => false]);

        $hasVariants = $groups->isNotEmpty();
        if ($this->has_variants !== $hasVariants) {
            $this->has_variants = $hasVariants;
            // Tiada group lagi dan harga produk kosong/RM0: sembunyikan supaya tidak dijual percuma
            if (! $hasVariants && ! $this->price_cents) {
                $this->is_hidden = true;
            }
            $this->save();
        }
    }

    public function effectivePrice(): ?int
    {
        return $this->promo_price_cents ?? $this->price_cents;
    }

    /** Jimat (sen) bagi setiap set combo berbanding harga biasa; 0 = tiada combo yang menguntungkan. */
    public function comboSaving(): int
    {
        if (! $this->combo_qty || $this->combo_qty < 2 || $this->combo_price_cents === null) {
            return 0;
        }

        return max(0, ($this->effectivePrice() ?? 0) * $this->combo_qty - $this->combo_price_cents);
    }

    /** Stok dikira pada produk; add-on (variant) tiada stok sendiri. */
    public function isSoldOut(): bool
    {
        return $this->stock !== null && $this->stock <= 0;
    }
}
