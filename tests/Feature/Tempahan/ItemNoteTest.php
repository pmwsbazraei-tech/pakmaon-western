<?php

namespace Tests\Feature\Tempahan;

use App\Services\WhatsAppService;

class ItemNoteTest extends PmwTestCase
{
    public function test_item_note_is_saved_and_sent_in_whatsapp(): void
    {
        $talam = $this->talam();
        $opt = $talam->activeVariants()->first();

        $order = $this->placeOrder($this->purchasePayload(['items' => [
            ['product_id' => $this->toast()->id, 'options' => [], 'quantity' => 1, 'note' => "  kurang \n manis  "],
            ['product_id' => $talam->id, 'options' => [$opt->id], 'quantity' => 2],
        ]]));

        $toast = $order->items->firstWhere('product_id', $this->toast()->id);
        $this->assertSame('kurang manis', $toast->note);
        $this->assertNull($order->items->firstWhere('product_id', $talam->id)->note);

        $msg = app(WhatsAppService::class)->message($order->fresh());
        $this->assertStringContainsString('- 1 x Double Butter Kaya Toast (kurang manis) = ', $msg);
        // Tanpa nota: tiada kurungan nota tambahan selepas variant
        $this->assertMatchesRegularExpression('/- 2 x '.preg_quote($talam->name, '/').' \('.preg_quote($opt->name, '/').'\) = /', $msg);

        // Butiran pesanan (admin) memaparkan nota
        $this->actingAs($this->owner)->get(route('tempahan.orders.show', $order))->assertOk()->assertSee('kurang manis');
    }

    public function test_note_is_optional_and_limited(): void
    {
        $this->postJson(route('form.store', 'pak-maon-western'), $this->purchasePayload([
            'items' => [['product_id' => $this->toast()->id, 'quantity' => 1, 'note' => str_repeat('a', 151)]],
        ]))->assertStatus(422)->assertJsonValidationErrors('items.0.note');

        $order = $this->placeOrder($this->purchasePayload());
        $this->assertNull($order->items->first()->note);
    }
}
