<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Harga seunit ikut kuantiti (pilihan): [{qty, price_cents}], cth. 2 = RM8.50/unit, 3 = RM7.50/unit.
     * Menggantikan harga combo; nilai combo sedia ada ditukar (cth. 2 = RM17 → 2 = RM8.50/unit).
     * Lajur combo lama dikekalkan tetapi tidak lagi digunakan.
     */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->json('price_tiers')->nullable()->after('combo_price_cents');
        });

        DB::table('products')->whereNotNull('combo_price_cents')->where('combo_qty', '>=', 2)->orderBy('id')
            ->each(fn ($p) => DB::table('products')->where('id', $p->id)->update([
                'price_tiers' => json_encode([['qty' => (int) $p->combo_qty, 'price_cents' => (int) round($p->combo_price_cents / $p->combo_qty)]]),
            ]));
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('price_tiers');
        });
    }
};
