<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('name', 100);
            $t->string('username', 50)->unique();
            $t->string('mobile', 20)->nullable();
            $t->string('role', 20)->default('operator')->index();
            $t->string('password');
            $t->string('locale', 5)->default('hi');
            $t->boolean('must_change_password')->default(false);
            $t->boolean('is_active')->default(true);
            $t->rememberToken();
            $t->timestamps();
        });

        Schema::create('settings', function (Blueprint $t) {
            $t->string('key', 60)->primary();
            $t->text('value')->nullable();
        });

        Schema::create('item_categories', function (Blueprint $t) {
            $t->id();
            $t->string('name_en', 100)->unique();
            $t->string('name_hi', 100)->nullable();
            $t->unsignedInteger('sort_order')->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('items', function (Blueprint $t) {
            $t->id();
            $t->string('code', 40)->nullable()->unique();
            $t->foreignId('category_id')->constrained('item_categories');
            $t->string('name_en', 150)->unique();
            $t->string('name_hi', 150)->nullable();
            $t->string('unit', 20)->default('piece');
            $t->unsignedInteger('pack_size')->nullable();
            $t->decimal('mrp', 12, 2)->nullable();
            $t->boolean('is_stock_tracked')->default(true);
            $t->decimal('minimum_stock', 12, 2)->nullable();
            $t->unsignedInteger('sort_order')->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('financial_years', function (Blueprint $t) {
            $t->id();
            $t->string('name', 10)->unique();
            $t->date('starts_on');
            $t->date('ends_on');
            $t->timestamp('closed_at')->nullable();
            $t->foreignId('closed_by')->nullable()->constrained('users');
            $t->string('reopen_reason')->nullable();
            $t->timestamps();
        });

        Schema::create('item_rates', function (Blueprint $t) {
            $t->id();
            $t->foreignId('item_id')->constrained();
            $t->foreignId('financial_year_id')->constrained();
            $t->decimal('rate', 12, 2);
            $t->timestamps();
            $t->unique(['item_id', 'financial_year_id']);
        });

        Schema::create('suppliers', function (Blueprint $t) {
            $t->id();
            $t->string('name_en', 150)->unique();
            $t->string('name_hi', 150)->nullable();
            $t->string('contact', 150)->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('destinations', function (Blueprint $t) {
            $t->id();
            $t->string('name_en', 150)->unique();
            $t->string('name_hi', 150)->nullable();
            $t->string('type', 20)->default('town');
            $t->string('district', 100)->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('people', function (Blueprint $t) {
            $t->id();
            $t->string('name_en', 150)->unique();
            $t->string('name_hi', 150)->nullable();
            $t->string('mobile', 20)->nullable();
            $t->string('designation', 100)->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('receipts', function (Blueprint $t) {
            $t->id();
            $t->date('received_on')->index();
            $t->string('type', 20)->default('purchase');
            $t->foreignId('supplier_id')->nullable()->constrained();
            $t->foreignId('destination_id')->nullable()->constrained();
            $t->string('invoice_no', 60)->nullable()->index();
            $t->text('remark')->nullable();
            $t->string('attachment')->nullable();
            $t->string('status', 20)->default('posted')->index();
            $t->string('cancel_reason')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users');
            $t->foreignId('cancelled_by')->nullable()->constrained('users');
            $t->unsignedBigInteger('import_batch_id')->nullable()->index();
            $t->timestamps();
        });

        Schema::create('receipt_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('receipt_id')->constrained()->cascadeOnDelete();
            $t->foreignId('item_id')->constrained();
            $t->decimal('cartons', 12, 2)->nullable();
            $t->decimal('quantity', 12, 2);
        });

        Schema::create('issues', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('gate_pass_no')->nullable()->unique();
            $t->date('issued_on')->index();
            $t->foreignId('destination_id')->constrained();
            $t->foreignId('requested_by')->nullable()->constrained('people');
            $t->foreignId('received_by')->nullable()->constrained('people');
            $t->text('remark')->nullable();
            $t->string('status', 20)->default('draft')->index();
            $t->string('reason')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users');
            $t->foreignId('approved_by')->nullable()->constrained('users');
            $t->timestamp('approved_at')->nullable();
            $t->foreignId('cancelled_by')->nullable()->constrained('users');
            $t->unsignedBigInteger('import_batch_id')->nullable()->index();
            $t->timestamps();
        });

        Schema::create('issue_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('issue_id')->constrained()->cascadeOnDelete();
            $t->foreignId('item_id')->constrained();
            $t->decimal('cartons', 12, 2)->nullable();
            $t->decimal('quantity', 12, 2);
        });

        Schema::create('stock_corrections', function (Blueprint $t) {
            $t->id();
            $t->foreignId('item_id')->constrained();
            $t->date('corrected_on');
            $t->decimal('system_quantity', 12, 2);
            $t->decimal('counted_quantity', 12, 2);
            $t->decimal('quantity', 12, 2);
            $t->string('reason');
            $t->string('status', 20)->default('submitted')->index();
            $t->foreignId('created_by')->nullable()->constrained('users');
            $t->foreignId('approved_by')->nullable()->constrained('users');
            $t->timestamps();
        });

        Schema::create('stock_movements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('item_id')->constrained();
            $t->foreignId('financial_year_id')->constrained();
            $t->date('moved_on');
            $t->decimal('quantity', 12, 2);
            $t->string('source_type', 20);
            $t->unsignedBigInteger('source_id');
            $t->boolean('is_reversal')->default(false);
            $t->timestamp('created_at')->nullable();
            $t->index(['item_id', 'moved_on', 'id']);
            $t->index(['source_type', 'source_id']);
        });

        Schema::create('import_batches', function (Blueprint $t) {
            $t->id();
            $t->string('type', 20);
            $t->string('file_name');
            $t->string('status', 20)->default('review');
            $t->longText('options')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users');
            $t->timestamp('confirmed_at')->nullable();
            $t->timestamps();
        });

        Schema::create('import_rows', function (Blueprint $t) {
            $t->id();
            $t->foreignId('import_batch_id')->constrained()->cascadeOnDelete();
            $t->string('sheet', 60);
            $t->unsignedInteger('row_no');
            $t->string('kind', 20);
            $t->longText('payload');
            $t->string('level', 10)->default('ok')->index();
            $t->text('problem')->nullable();
            $t->boolean('include')->default(true);
        });

        Schema::create('activity_log', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('action', 30);
            $t->string('record_type', 40)->nullable();
            $t->unsignedBigInteger('record_id')->nullable();
            $t->longText('changes')->nullable();
            $t->timestamp('created_at')->nullable()->index();
            $t->index(['record_type', 'record_id']);
        });
    }

    public function down(): void
    {
        foreach (['activity_log', 'import_rows', 'import_batches', 'stock_movements', 'stock_corrections', 'issue_lines', 'issues', 'receipt_lines', 'receipts', 'people', 'destinations', 'suppliers', 'item_rates', 'financial_years', 'items', 'item_categories', 'settings', 'users'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
