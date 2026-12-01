<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('housekeeping_tasks', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('property_id', 36);
            $table->char('room_id', 36);
            $table->string('task_type', 30); // departure_clean, stayover_clean, post_maintenance, rush_clean, inspection
            $table->unsignedTinyInteger('priority')->default(3); // 1=Rush, 2=Departure/PostMaint, 3=Stayover
            $table->string('status', 20)->default('pending'); // pending, in_progress, completed, inspected, cancelled
            $table->char('assigned_to', 36)->nullable();
            $table->date('business_date');
            $table->unsignedInteger('version')->default(1);
            $table->timestamp('completed_at')->nullable();
            $table->char('inspected_by', 36)->nullable();
            $table->timestamps();

            $table->index(['property_id', 'business_date', 'status', 'priority'], 'idx_hk_board');
            $table->foreign('property_id')->references('id')->on('properties')->restrictOnDelete();
            $table->foreign('room_id')->references('id')->on('rooms')->restrictOnDelete();
        });

        Schema::create('housekeeping_discrepancies', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('property_id', 36);
            $table->char('room_id', 36);
            $table->string('discrepancy_type', 20); // sleeper, skipper, dnd
            $table->char('reported_by', 36);
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('open'); // open, resolved
            $table->char('resolved_by', 36)->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['property_id', 'status']);
            $table->foreign('property_id')->references('id')->on('properties')->restrictOnDelete();
            $table->foreign('room_id')->references('id')->on('rooms')->restrictOnDelete();
        });

        Schema::create('maintenance_tickets', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('property_id', 36);
            $table->char('room_id', 36)->nullable();
            $table->string('ticket_number', 32);
            $table->string('title', 160);
            $table->text('description');
            $table->string('severity', 20)->default('medium'); // low, medium, high, critical
            $table->string('status', 25)->default('open'); // open, assigned, in_progress, waiting_parts, resolved, closed, cancelled
            $table->char('reported_by', 36);
            $table->char('assigned_to', 36)->nullable();
            // Strictly hidden and server-stripped for ROL-08 Maintenance Technician (BR-024 / INV-19)
            $table->decimal('estimated_cost', 15, 2)->nullable();
            $table->timestamp('sla_due_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();

            $table->unique(['property_id', 'ticket_number']);
            $table->index(['property_id', 'status', 'severity']);
            $table->foreign('property_id')->references('id')->on('properties')->restrictOnDelete();
            $table->foreign('room_id')->references('id')->on('rooms')->restrictOnDelete();
        });

        Schema::create('room_restrictions', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('property_id', 36);
            $table->char('room_id', 36);
            $table->string('restriction_type', 10); // oos, ooo
            $table->date('start_date');
            $table->date('end_date');
            $table->text('reason');
            $table->char('maintenance_ticket_id', 36)->nullable();
            $table->string('status', 20)->default('active'); // active, released, cancelled
            $table->char('created_by', 36);
            $table->timestamp('released_at')->nullable();
            $table->timestamps();

            $table->index(['property_id', 'room_id', 'status', 'start_date', 'end_date'], 'idx_room_restr_range');
            $table->foreign('property_id')->references('id')->on('properties')->restrictOnDelete();
            $table->foreign('room_id')->references('id')->on('rooms')->restrictOnDelete();
            $table->foreign('maintenance_ticket_id')->references('id')->on('maintenance_tickets')->nullOnDelete();
        });

        DB::statement('ALTER TABLE room_restrictions ADD CONSTRAINT chk_restriction_dates CHECK (end_date > start_date)');
    }

    public function down(): void
    {
        Schema::dropIfExists('room_restrictions');
        Schema::dropIfExists('maintenance_tickets');
        Schema::dropIfExists('housekeeping_discrepancies');
        Schema::dropIfExists('housekeeping_tasks');
    }
};
