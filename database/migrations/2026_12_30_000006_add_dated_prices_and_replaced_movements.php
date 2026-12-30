<?php

use App\Services\Prices;
use App\Services\Vouchers;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Prices run from a date to a date instead of one per financial year, and saved entries can be corrected. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('item_prices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('item_id')->constrained();
            $t->decimal('rate', 12, 2);
            $t->date('from_date');
            $t->date('to_date')->nullable();
            $t->timestamps();
            $t->index(['item_id', 'from_date']);
        });
        Schema::create('item_price_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('item_id')->constrained();
            $t->string('action', 20);
            foreach (['old', 'new'] as $w) {
                $t->decimal("{$w}_rate", 12, 2)->nullable();
                $t->date("{$w}_from")->nullable();
                $t->date("{$w}_to")->nullable();
            }
            $t->foreignId('user_id')->nullable()->constrained();
            $t->timestamp('created_at')->nullable()->index();
        });
        Schema::table('stock_movements', function (Blueprint $t) {
            // The first version of a corrected entry and its reversal; together they are always zero.
            $t->boolean('is_replaced')->default(false);
        });
        Prices::fromYearRates();
        // Entries that wait, drafts and entries sent back have a number now too.
        Vouchers::fill();
    }

    public function down(): void
    {
        Schema::table('stock_movements', fn (Blueprint $t) => $t->dropColumn('is_replaced'));
        Schema::dropIfExists('item_price_logs');
        Schema::dropIfExists('item_prices');
    }
};
