<?php

namespace Tests\Feature\Tempahan;

class StockLimitTest extends PmwTestCase
{
    private function quote(array $items): array
    {
        return $this->postJson(route('form.quote', 'pak-maon-western'), ['items' => $items])->assertOk()->json();
    }

    public function test_page_receives_stock_and_order_over_stock_is_rejected(): void
    {
        $toast = $this->toast();
        $toast->update(['stock' => 19]);

        $page = $this->get(route('form.show', 'pak-maon-western'))->assertOk();
        $item = $page->viewData('catalog')->flatten(1)->firstWhere('id', $toast->id);
        $this->assertSame(19, $item['stock']);

        $this->assertSame([], $this->quote([['product_id' => $toast->id, 'quantity' => 19]])['errors']);
        $over = $this->quote([['product_id' => $toast->id, 'quantity' => 20]]);
        $this->assertCount(1, $over['errors']);
        $this->assertSame(19, $over['lines'][0]['quantity']);

        $this->postJson(route('form.store', 'pak-maon-western'), $this->purchasePayload(['items' => [['product_id' => $toast->id, 'quantity' => 20]]]))
            ->assertUnprocessable()->assertJsonValidationErrors('items');
        $this->assertSame(19, $toast->fresh()->stock);
    }

    public function test_variants_of_one_product_share_its_stock(): void
    {
        $talam = $this->talam();
        $group = $talam->variantGroups()->first();
        [$a, $b] = $talam->activeVariants()->get()->filter(fn ($v) => $v->variant->variant_group_id === $group->id)->take(2)->values()->all();
        $talam->update(['stock' => 3]);
        $items = fn (int $x, int $y) => [
            ['product_id' => $talam->id, 'options' => [$a->id], 'quantity' => $x],
            ['product_id' => $talam->id, 'options' => [$b->id], 'quantity' => $y],
        ];

        $this->assertSame([], $this->quote($items(1, 2))['errors']);
        $over = $this->quote($items(2, 2));
        $this->assertCount(1, $over['errors']);
        $this->assertSame([2, 1], array_column($over['lines'], 'quantity'));
        $this->assertCount(1, $this->quote($items(3, 1))['lines']);
    }
}
