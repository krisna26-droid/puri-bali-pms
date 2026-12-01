<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('reservations', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('property_id', 36);
            $table->string('confirmation_code', 32);
            $table->char('primary_guest_id', 36);
            $table->date('check_in_date');
            $table->date('check_out_date');
            $table->unsignedTinyInteger('adults')->default(1);
            $table->unsignedTinyInteger('children')->default(0);
            // Operational status strictly separated from financial status (BR-036)
            $table->string('operational_status', 25)->default('confirmed'); // pending_payment, confirmed, checked_in, checked_out, cancelled, no_show
            $table->string('financial_status', 25)->default('unpaid'); // unpaid, deposit_paid, partially_paid, paid, overpaid, refunded
            $table->string('source', 30)->default('direct'); // direct, walk_in, phone, booking_engine, ota
            $table->boolean('guarantee_verified')->default(true);
            $table->decimal('total_estimated', 15, 2)->default(0);
            $table->char('currency', 3)->default('IDR');
            $table->timestamp('checked_in_at')->nullable();
            $table->timestamp('checked_out_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->char('created_by', 36)->nullable();
            $table->timestamps();

            $table->unique(['property_id', 'confirmation_code']);
            $table->index(['property_id', 'check_in_date', 'operational_status'], 'idx_res_arrivals');
            $table->index(['property_id', 'check_out_date', 'operational_status'], 'idx_res_departures');
            $table->foreign('property_id')->references('id')->on('properties')->restrictOnDelete();
            $table->foreign('primary_guest_id')->references('id')->on('guests')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE reservations ADD CONSTRAINT chk_res_dates CHECK (check_out_date > check_in_date)');

        Schema::create('reservation_rooms', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('property_id', 36);
            $table->char('reservation_id', 36);
            $table->char('room_type_id', 36);
            $table->char('rate_plan_id', 36);
            $table->unsignedTinyInteger('adults')->default(1);
            $table->unsignedTinyInteger('children')->default(0);
            $table->decimal('subtotal_amount', 15, 2);
            $table->decimal('service_charge_amount', 15, 2)->default(0);
            $table->decimal('tax_amount', 15, 2);
            $table->decimal('total_amount', 15, 2);
            $table->timestamps();

            $table->index('reservation_id');
            $table->foreign('property_id')->references('id')->on('properties')->restrictOnDelete();
            $table->foreign('reservation_id')->references('id')->on('reservations')->restrictOnDelete();
            $table->foreign('room_type_id')->references('id')->on('room_types')->restrictOnDelete();
            $table->foreign('rate_plan_id')->references('id')->on('rate_plans')->restrictOnDelete();
        });

        Schema::create('reservation_daily_rates', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('property_id', 36);
            $table->char('reservation_room_id', 36);
            $table->date('stay_date');
            $table->decimal('base_rate', 15, 2);
            $table->decimal('service_charge', 15, 2)->default(0);
            $table->decimal('tax_amount', 15, 2)->default(0);
            $table->decimal('total_night_amount', 15, 2);
            $table->json('tax_rule_snapshot'); // Immutable effective-dated snapshot (A-005 / ADR-014)
            $table->timestamps();

            $table->unique(['reservation_room_id', 'stay_date'], 'uk_res_daily_rate');
            $table->foreign('property_id')->references('id')->on('properties')->restrictOnDelete();
            $table->foreign('reservation_room_id')->references('id')->on('reservation_rooms')->restrictOnDelete();
        });

        Schema::create('room_assignments', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('property_id', 36);
            $table->char('reservation_id', 36);
            $table->char('reservation_room_id', 36);
            $table->char('room_id', 36);
            $table->date('start_date');
            $table->date('end_date');
            $table->string('status', 20)->default('assigned'); // assigned, active, moved_out, released
            $table->char('assigned_by', 36)->nullable();
            $table->timestamps();

            $table->index(['property_id', 'room_id', 'start_date', 'end_date'], 'idx_room_assign_range');
            $table->foreign('property_id')->references('id')->on('properties')->restrictOnDelete();
            $table->foreign('reservation_id')->references('id')->on('reservations')->restrictOnDelete();
            $table->foreign('reservation_room_id')->references('id')->on('reservation_rooms')->restrictOnDelete();
            $table->foreign('room_id')->references('id')->on('rooms')->restrictOnDelete();
        });

        // Blueprint v1.1 A-004 / ADR-013 MySQL 8.4 Adaptation:
        // Guarantees zero overlapping physical room assignments at DB UNIQUE constraint level.
        Schema::create('room_assignment_nights', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('property_id', 36);
            $table->char('room_id', 36);
            $table->char('room_assignment_id', 36);
            $table->char('reservation_id', 36);
            $table->date('stay_date');
            $table->timestamps();

            $table->unique(['property_id', 'room_id', 'stay_date'], 'uk_room_night_no_overlap');
            $table->foreign('property_id')->references('id')->on('properties')->restrictOnDelete();
            $table->foreign('room_id')->references('id')->on('rooms')->restrictOnDelete();
            $table->foreign('room_assignment_id')->references('id')->on('room_assignments')->cascadeOnDelete();
            $table->foreign('reservation_id')->references('id')->on('reservations')->restrictOnDelete();
        });

        Schema::create('reservation_notes', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('property_id', 36);
            $table->char('reservation_id', 36);
            $table->string('note_type', 20)->default('internal'); // internal, guest_request, housekeeping
            $table->text('content');
            $table->char('created_by', 36)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['reservation_id', 'created_at']);
            $table->foreign('property_id')->references('id')->on('properties')->restrictOnDelete();
            $table->foreign('reservation_id')->references('id')->on('reservations')->restrictOnDelete();
        });

        Schema::create('notifications', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('property_id', 36);
            $table->char('recipient_user_id', 36);
            $table->string('event_type', 60);
            $table->string('severity', 20)->default('info'); // info, warning, critical
            $table->string('title', 160);
            $table->text('message');
            $table->string('deep_link_url', 255)->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['recipient_user_id', 'read_at', 'created_at']);
            $table->foreign('property_id')->references('id')->on('properties')->restrictOnDelete();
            $table->foreign('recipient_user_id')->references('id')->on('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('reservation_notes');
        Schema::dropIfExists('room_assignment_nights');
        Schema::dropIfExists('room_assignments');
        Schema::dropIfExists('reservation_daily_rates');
        Schema::dropIfExists('reservation_rooms');
        Schema::dropIfExists('reservations');
    }
};
