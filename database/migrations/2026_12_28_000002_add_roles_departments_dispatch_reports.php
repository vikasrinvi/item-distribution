<?php

use App\Support\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $t) {
            $t->id();
            $t->string('key', 40)->nullable()->unique();
            $t->string('name_en', 100)->unique();
            $t->string('name_hi', 100)->nullable();
            $t->string('home', 10)->default('office');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('role_permissions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('role_id')->constrained()->cascadeOnDelete();
            $t->string('permission', 40);
            $t->unique(['role_id', 'permission']);
        });

        Schema::create('departments', function (Blueprint $t) {
            $t->id();
            $t->string('name_en', 150)->unique();
            $t->string('name_hi', 150)->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('department_item', function (Blueprint $t) {
            $t->id();
            $t->foreignId('department_id')->constrained()->cascadeOnDelete();
            $t->foreignId('item_id')->constrained()->cascadeOnDelete();
            $t->unique(['department_id', 'item_id']);
        });
        Schema::create('department_user', function (Blueprint $t) {
            $t->id();
            $t->foreignId('department_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->unique(['department_id', 'user_id']);
        });
        // Empty for a user = every item of the user's departments.
        Schema::create('item_user', function (Blueprint $t) {
            $t->id();
            $t->foreignId('item_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->unique(['item_id', 'user_id']);
        });

        Schema::create('vehicles', function (Blueprint $t) {
            $t->id();
            $t->string('name_en', 150)->unique();
            $t->string('name_hi', 150)->nullable();
            $t->string('details', 150)->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('drivers', function (Blueprint $t) {
            $t->id();
            $t->string('name_en', 150)->unique();
            $t->string('name_hi', 150)->nullable();
            $t->string('mobile', 20)->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('saved_reports', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained();
            $t->string('name', 120);
            $t->boolean('is_shared')->default(false);
            $t->text('config');
            $t->timestamps();
        });

        Schema::table('users', fn (Blueprint $t) => $t->foreignId('role_id')->nullable()->constrained());
        Schema::table('receipts', fn (Blueprint $t) => $t->foreignId('department_id')->nullable()->constrained());
        Schema::table('issues', function (Blueprint $t) {
            $t->foreignId('department_id')->nullable()->constrained();
            $t->foreignId('vehicle_id')->nullable()->constrained();
            $t->foreignId('driver_id')->nullable()->constrained();
            $t->string('dispatch_status', 20)->nullable()->index();
            $t->date('dispatched_on')->nullable();
            $t->date('delivered_on')->nullable();
            $t->string('delivery_note')->nullable();
        });

        foreach (Permissions::ROLES as $key => [$en, $hi, $home]) {
            $id = DB::table('roles')->insertGetId(['key' => $key, 'name_en' => $en, 'name_hi' => $hi, 'home' => $home, 'created_at' => now(), 'updated_at' => now()]);
            foreach (Permissions::defaults($key) as $p) {
                DB::table('role_permissions')->insert(['role_id' => $id, 'permission' => $p]);
            }
            DB::table('users')->where('role', $key)->update(['role_id' => $id]);
        }
        Schema::useNativeSchemaOperationsIfPossible();
        Schema::table('users', fn (Blueprint $t) => $t->dropIndex(['role']));
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('role'));
    }

    public function down(): void
    {
        throw new RuntimeException('Restore a backup to go back to the earlier version.');
    }
};
