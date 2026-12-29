<?php

use App\Services\Vouchers;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('receipts', fn (Blueprint $t) => $t->date('bill_date')->nullable());
        Schema::table('receipt_lines', function (Blueprint $t) {
            $t->unsignedInteger('vr_no')->nullable()->unique();
            $t->string('remark', 1000)->nullable();
        });
        Schema::table('issue_lines', fn (Blueprint $t) => $t->unsignedInteger('vr_no')->nullable()->unique());
        Vouchers::fill();
    }

    public function down(): void
    {
        throw new RuntimeException('Restore a backup to go back to the earlier version.');
    }
};
