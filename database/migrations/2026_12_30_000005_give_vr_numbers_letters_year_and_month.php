<?php

use App\Services\Vouchers;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The plain running number of versions 2.2 and 2.3 becomes one like GR2612-418. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::useNativeSchemaOperationsIfPossible();
        foreach (['receipt_lines', 'issue_lines', 'stock_corrections'] as $t) {
            Schema::table($t, fn (Blueprint $x) => $x->dropUnique(['vr_no']));
            Schema::table($t, fn (Blueprint $x) => $x->dropColumn('vr_no'));
            Schema::table($t, fn (Blueprint $x) => $x->string('vr_no', 20)->nullable()->unique());
        }
        DB::table('settings')->where('key', 'next_vr_no')->delete();
        Vouchers::fill();
    }

    public function down(): void
    {
        throw new RuntimeException('Restore a backup to go back to the earlier version.');
    }
};
