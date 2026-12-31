<?php

use App\Models\Photo;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Goods given away without having been in stock: the entry of goods sent knows the entry of goods received made with it.
        Schema::table('issues', function (Blueprint $t) {
            $t->unsignedBigInteger('receipt_id')->nullable()->unique();
        });
        // Pictures of anything: entries, items, places, people. The files are in storage/app/attachments.
        Schema::create('photos', function (Blueprint $t) {
            $t->id();
            $t->string('owner_type', 20);
            $t->unsignedBigInteger('owner_id');
            $t->string('path');
            $t->string('name', 200)->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
            $t->index(['owner_type', 'owner_id']);
            $t->index('path');
        });
        Photo::fromAttachments();
    }

    public function down(): void
    {
        Schema::dropIfExists('photos');
        Schema::table('issues', function (Blueprint $t) {
            $t->dropUnique(['receipt_id']);
            $t->dropColumn('receipt_id');
        });
    }
};
