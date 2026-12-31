<?php

use App\Support\Tabs;
use Illuminate\Database\Migrations\Migration;

/** Departments and categories become the tabs of the Excel sheet. A new installation gets them from the seeder. */
return new class extends Migration
{
    public function up(): void
    {
        Tabs::apply();
    }

    public function down(): void
    {
    }
};
