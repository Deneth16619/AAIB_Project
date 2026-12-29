<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Test stand-ins for Member 02's tables. Skipped once the real migrations exist. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('assets')) {
            Schema::create('assets', function (Blueprint $table) {
                $table->id();
                $table->string('asset_tag');
                $table->string('name');
                $table->string('serial_number')->nullable();
                $table->string('condition')->nullable();
                $table->unsignedBigInteger('office_id')->nullable();
            });
        }
        if (! Schema::hasTable('inventory_items')) {
            Schema::create('inventory_items', function (Blueprint $table) {
                $table->id();
                $table->string('item_code');
                $table->string('name');
                $table->decimal('unit_cost', 12, 2);
                $table->integer('quantity');
            });
        }
    }
};
