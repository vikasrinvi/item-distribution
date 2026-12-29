<?php

use App\Services\Vouchers;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_corrections', fn (Blueprint $t) => $t->unsignedInteger('vr_no')->nullable()->unique());
        Vouchers::fill();
    }

    public function down(): void
    {
        throw new RuntimeException('Restore a backup to go back to the earlier version.');
    }
};
