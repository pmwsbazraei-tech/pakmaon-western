<?php

namespace Tests\Feature\Tempahan;

use App\Livewire\Tempahan\ProductEditor;
use App\Services\WhatsAppService;
use Livewire\Livewire;

class ComboPriceTest extends PmwTestCase
{
    private function quote(array $items): array
    {
        return $this->postJson(route('form.quote', 'pak-maon-western'), ['items' => $items])->assertOk()->json();
    }

    public function test_combo_price_applies_per_set_and_rest_at_normal_price(): void
    {
        $toast = $this->toast();
        $toast->update(['price_cents' => 1000, 'promo_price_cents' => null, 'stock' => null, 'combo_qty' => 2, 'combo_price_cents' => 1700]);

        foreach ([1 => 1000, 2 => 1700, 3 => 2700, 4 => 3400, 5 => 4400] as $qty => $total) {
            $this->assertSame($total, $this->quote([['product_id' => $toast->id, 'quantity' => $qty]])['total_cents'], "qty {$qty}");
        }

        $order = $this->placeOrder($this->purchasePayload(['items' => [['product_id' => $toast->id, 'quantity' => 2]]]));
        $this->assertSame(1700, (int) $order->total_cents);
        $this->assertSame(1700, (int) $order->items->first()->line_total_cents);
        $this->assertMatchesRegularExpression('/- 2 x '.preg_quote($toast->name, '/').' = RM ?17\.00/', app(WhatsAppService::class)->message($order->fresh()));
        $this->actingAs($this->owner)->get(route('tempahan.orders.show', $order))->assertOk()->assertSee('Harga combo');
    }

    public function test_combo_counts_across_variants_and_keeps_addon_prices(): void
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

        // Jimat ganjil (RM3.05): jumlah semua baris mesti tepat hingga ke sen
        $talam->update(['combo_qty' => 2, 'combo_price_cents' => 1695]);
        $this->assertSame($before['total_cents'] - 305, $this->quote($items)['total_cents']);
    }

    public function test_editor_combo_is_optional_and_validated(): void
    {
        $toast = $this->toast();
        $editor = fn () => Livewire::actingAs($this->owner)->test(ProductEditor::class, ['product' => $toast->fresh()])
            ->set('p.price', '10')->set('p.promo_price', '');

        $editor()->call('save')->assertHasNoErrors();
        $this->assertNull($toast->fresh()->combo_price_cents);

        $editor()->set('p.combo_price', '20')->call('save')->assertHasErrors('p.combo_price');
        $editor()->set('p.combo_qty', '2')->call('save')->assertHasErrors('p.combo_price');
        $editor()->set('p.combo_qty', '1')->set('p.combo_price', '5')->call('save')->assertHasErrors('p.combo_qty');

        // Kuantiti kosong = 2
        $editor()->set('p.combo_price', '17')->call('save')->assertHasNoErrors()->assertSet('p.combo_qty', '2');
        $this->assertSame([2, 1700], [(int) $toast->fresh()->combo_qty, (int) $toast->fresh()->combo_price_cents]);

        $editor()->set('p.combo_qty', '')->set('p.combo_price', '')->call('save')->assertHasNoErrors();
        $this->assertNull($toast->fresh()->combo_qty);
    }
}
