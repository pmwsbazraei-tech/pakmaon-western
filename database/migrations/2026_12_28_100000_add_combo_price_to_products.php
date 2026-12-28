<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Harga combo (pilihan): beli combo_qty unit dengan jumlah harga combo_price_cents, cth. 2 = RM17. */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->unsignedSmallInteger('combo_qty')->nullable()->after('promo_price_cents');
            $table->unsignedInteger('combo_price_cents')->nullable()->after('combo_qty');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['combo_qty', 'combo_price_cents']);
        });
    }
};
