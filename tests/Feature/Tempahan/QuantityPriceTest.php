<?php

namespace Tests\Feature\Tempahan;

use App\Livewire\Tempahan\ProductEditor;
use App\Services\WhatsAppService;
use Livewire\Livewire;

class QuantityPriceTest extends PmwTestCase
{
    private const TIERS = [['qty' => 2, 'price_cents' => 850], ['qty' => 3, 'price_cents' => 750]];

    private function quote(array $items): array
    {
        return $this->postJson(route('form.quote', 'pak-maon-western'), ['items' => $items])->assertOk()->json();
    }

    public function test_unit_price_follows_highest_tier_reached(): void
    {
        $toast = $this->toast();
        $toast->update(['price_cents' => 1000, 'promo_price_cents' => null, 'stock' => null, 'price_tiers' => self::TIERS]);

        foreach ([1 => 1000, 2 => 1700, 3 => 2250, 4 => 3000] as $qty => $total) {
            $this->assertSame($total, $this->quote([['product_id' => $toast->id, 'quantity' => $qty]])['total_cents'], "qty {$qty}");
        }

        $order = $this->placeOrder($this->purchasePayload(['items' => [['product_id' => $toast->id, 'quantity' => 3]]]));
        $item = $order->items->first();
        $this->assertSame([2250, 750, 2250], [(int) $order->total_cents, (int) $item->unit_price_cents, (int) $item->line_total_cents]);
        $this->assertMatchesRegularExpression('/- 3 x '.preg_quote($toast->name, '/').' = RM ?22\.50/', app(WhatsAppService::class)->message($order->fresh()));
    }

    public function test_quantity_counts_across_variants_and_keeps_addon_prices(): void
    {
        $talam = $this->talam();
        $group = $talam->variantGroups()->first();
        [$a, $b] = $talam->activeVariants()->get()->filter(fn ($v) => $v->variant->variant_group_id === $group->id)->take(2)->values()->all();
        $items = [
            ['product_id' => $talam->id, 'options' => [$a->id], 'quantity' => 1],
            ['product_id' => $talam->id, 'options' => [$b->id], 'quantity' => 2],
        ];
        $talam->update(['price_cents' => 1000, 'promo_price_cents' => null, 'stock' => null]);
        $before = $this->quote($items);
        $this->assertSame([], $before['errors']);

        $talam->update(['price_tiers' => self::TIERS]);
        $this->assertSame($before['total_cents'] - 3 * 250, $this->quote($items)['total_cents']);
    }

    public function test_editor_tiers_are_optional_and_validated(): void
    {
        $toast = $this->toast();
        $editor = fn (array $tiers) => Livewire::actingAs($this->owner)->test(ProductEditor::class, ['product' => $toast->fresh()])
            ->set('p.price', '10')->set('p.promo_price', '')->set('tiers', $tiers)->call('save');

        // Baris tanpa harga diabaikan
        $editor([['qty' => '2', 'price' => '']])->assertHasNoErrors();
        $this->assertNull($toast->fresh()->price_tiers);

        $editor([['qty' => '1', 'price' => '9']])->assertHasErrors('tiers.0.qty');
        $editor([['qty' => '', 'price' => '9']])->assertHasErrors('tiers.0.qty');
        $editor([['qty' => '2', 'price' => '10']])->assertHasErrors('tiers.0.price');
        $editor([['qty' => '2', 'price' => '8'], ['qty' => '3', 'price' => '9']])->assertHasErrors('tiers.1.price');
        $editor([['qty' => '2', 'price' => '8'], ['qty' => '2', 'price' => '7']])->assertHasErrors('tiers.1.qty');

        // Disusun mengikut kuantiti
        $editor([['qty' => '3', 'price' => '7.50'], ['qty' => '2', 'price' => '8.50']])->assertHasNoErrors()
            ->assertSet('tiers.0', ['qty' => '2', 'to' => '2', 'price' => '8.50'])
            ->call('addTier')->assertSet('tiers.2.qty', '4')->call('removeTier', 2)->assertCount('tiers', 2);
        $this->assertSame(self::TIERS, $toast->fresh()->price_tiers);

        $editor([])->assertHasNoErrors();
        $this->assertNull($toast->fresh()->price_tiers);
    }

    public function test_editor_accepts_ranges_and_last_row_is_open_ended(): void
    {
        $toast = $this->toast();
        $editor = fn (array $rows) => Livewire::actingAs($this->owner)->test(ProductEditor::class, ['product' => $toast->fresh()])
            ->set('p.price', '12')->set('p.promo_price', '')->set('p.stock', '')
            ->set('tiers', array_map(fn ($r) => ['qty' => $r[0], 'to' => $r[1], 'price' => $r[2]], $rows))->call('save');

        $editor([['2', '3', '9.50'], ['5', '', '9']])->assertHasErrors('tiers.1.qty');            // 4 tiada harga
        $editor([['2', '5', '9.50'], ['4', '', '9']])->assertHasErrors('tiers.0.to');             // bertindih
        $editor([['4', '3', '9.50']])->assertHasErrors('tiers.0.to');
        $editor([['2', '3', '9.50']])->assertHasErrors('tiers.0.to');                             // baris terakhir mesti terbuka
        $editor([['2', '3', '']])->assertHasErrors('tiers.0.price');

        // Contoh pemilik: 2–3, 4–7, 7 ke atas; 7 ikut baris terakhir
        $editor([['2', '3', '9.50'], ['4', '7', '9'], ['7', '', '7.50']])->assertHasNoErrors()
            ->assertSet('tiers.1.to', '6')->assertSet('tiers.2.to', '');

        foreach ([1 => 1200, 2 => 950, 3 => 950, 4 => 900, 6 => 900, 7 => 750, 10 => 750] as $qty => $unit) {
            $this->assertSame($unit * $qty, $this->quote([['product_id' => $toast->id, 'quantity' => $qty]])['total_cents'], "qty {$qty}");
        }
    }
}
