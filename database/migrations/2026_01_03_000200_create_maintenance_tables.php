<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('maintenance_schedules', function (Blueprint $table) {
            $table->id();
            $table->string('title', 150);
            $table->text('instructions')->nullable();
            $table->unsignedBigInteger('asset_id')->nullable()->index(); // Member 02: assets
            $table->foreignId('office_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('technician_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('frequency', 20); // App\Enums\Ticketing\Frequency
            $table->unsignedSmallInteger('interval_count')->default(1);
            $table->date('start_date');
            $table->date('next_due_date');
            $table->date('last_completed_date')->nullable();
            $table->unsignedSmallInteger('lead_days')->default(3);
            $table->date('upcoming_alert_for')->nullable(); // due date the alert was already sent for
            $table->date('overdue_alert_for')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['is_active', 'next_due_date']);
        });

        Schema::create('maintenance_records', function (Blueprint $table) {
            $table->id();
            $table->string('record_no', 40)->unique();
            $table->string('type', 20); // corrective, preventive
            $table->string('title', 150);
            $table->text('description')->nullable();
            $table->string('status', 20); // App\Enums\Ticketing\MaintenanceStatus
            $table->foreignId('ticket_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('schedule_id')->nullable()->constrained('maintenance_schedules')->restrictOnDelete();
            $table->unsignedBigInteger('asset_id')->nullable(); // Member 02: assets
            $table->foreignId('office_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('technician_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->date('scheduled_date')->nullable();
            $table->string('condition_before', 30)->nullable();
            $table->string('condition_after', 30)->nullable();
            $table->decimal('labour_cost', 12, 2)->default(0);
            $table->decimal('parts_cost', 12, 2)->default(0);
            $table->decimal('other_cost', 12, 2)->default(0);
            $table->text('outcome')->nullable();
            $table->dateTime('started_at')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'scheduled_date']);
            $table->index(['asset_id', 'completed_at']);
        });

        // Only ever added to, so inspections, repairs and costs stay as history.
        Schema::create('maintenance_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('record_id')->constrained('maintenance_records')->restrictOnDelete();
            $table->string('entry_type', 20); // inspection, repair, cost, status
            $table->text('body');
            $table->string('cost_type', 20)->nullable(); // labour, other
            $table->decimal('amount', 12, 2)->default(0);
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('maintenance_parts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('record_id')->constrained('maintenance_records')->restrictOnDelete();
            $table->unsignedBigInteger('inventory_item_id')->index(); // Member 02: inventory_items
            $table->string('item_name', 150);
            $table->unsignedInteger('quantity');
            $table->decimal('unit_cost', 12, 2)->default(0);
            $table->string('status', 20)->index(); // App\Enums\Ticketing\PartStatus
            $table->string('note')->nullable();
            $table->string('decision_note')->nullable();
            $table->foreignId('approval_request_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('stock_reference', 60)->nullable();
            $table->string('return_reference', 60)->nullable();
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('issued_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('decided_at')->nullable();
            $table->dateTime('issued_at')->nullable();
            $table->dateTime('returned_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['maintenance_parts', 'maintenance_logs', 'maintenance_records', 'maintenance_schedules'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
