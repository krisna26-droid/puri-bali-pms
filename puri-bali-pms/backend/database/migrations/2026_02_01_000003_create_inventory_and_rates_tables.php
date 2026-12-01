<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('room_types', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('property_id', 36);
            $table->string('code', 32);
            $table->string('name', 120);
            $table->unsignedTinyInteger('base_occupancy')->default(2);
            $table->unsignedTinyInteger('max_adults')->default(2);
            $table->unsignedTinyInteger('max_children')->default(1);
            $table->string('bed_config', 80)->nullable();
            $table->decimal('base_rate', 15, 2);
            $table->char('currency', 3)->default('IDR');
            $table->json('amenities')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['property_id', 'code']);
            $table->index(['property_id', 'is_active']);
            $table->foreign('property_id')->references('id')->on('properties')->restrictOnDelete();
        });

        Schema::create('rooms', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('property_id', 36);
            $table->char('room_type_id', 36);
            $table->string('room_number', 20);
            $table->string('floor', 20)->nullable();
            $table->string('wing', 40)->nullable();
            $table->string('occupancy_status', 20)->default('vacant'); // vacant, occupied
            $table->string('hk_status', 20)->default('inspected'); // dirty, cleaning, clean, inspected
            $table->string('restriction_status', 10)->default('none'); // none, oos, ooo
            $table->boolean('is_rush')->default(false);
            $table->unsignedInteger('version')->default(1);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['property_id', 'room_number']);
            $table->index(['property_id', 'room_type_id', 'hk_status', 'occupancy_status'], 'idx_rooms_ops_lookup');
            $table->foreign('property_id')->references('id')->on('properties')->restrictOnDelete();
            $table->foreign('room_type_id')->references('id')->on('room_types')->restrictOnDelete();
        });

        Schema::create('inventory_date_buckets', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('property_id', 36);
            $table->char('room_type_id', 36);
            $table->date('stay_date');
            $table->unsignedInteger('physical_count')->default(0);
            $table->unsignedInteger('ooo_count')->default(0);
            $table->unsignedInteger('reserved_count')->default(0);
            $table->unsignedInteger('blocked_unpicked_count')->default(0);
            $table->unsignedInteger('hold_count')->default(0);
            $table->timestamps();

            $table->unique(['property_id', 'room_type_id', 'stay_date'], 'uk_inventory_bucket');
            $table->foreign('property_id')->references('id')->on('properties')->restrictOnDelete();
            $table->foreign('room_type_id')->references('id')->on('room_types')->restrictOnDelete();
        });

        Schema::create('room_blocks', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('property_id', 36);
            $table->string('block_code', 32);
            $table->string('group_name', 150);
            $table->date('start_date');
            $table->date('end_date');
            $table->date('cutoff_date');
            $table->string('status', 20)->default('active'); // active, released, expired, cancelled
            $table->char('created_by', 36)->nullable();
            $table->timestamps();

            $table->unique(['property_id', 'block_code']);
            $table->index(['property_id', 'cutoff_date', 'status']);
            $table->foreign('property_id')->references('id')->on('properties')->restrictOnDelete();
        });

        Schema::create('room_block_allocations', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('room_block_id', 36);
            $table->char('room_type_id', 36);
            $table->date('stay_date');
            $table->unsignedInteger('allocated_count');
            $table->unsignedInteger('picked_up_count')->default(0);
            $table->decimal('negotiated_rate', 15, 2);
            $table->timestamps();

            $table->unique(['room_block_id', 'room_type_id', 'stay_date'], 'uk_block_alloc');
            $table->foreign('room_block_id')->references('id')->on('room_blocks')->cascadeOnDelete();
            $table->foreign('room_type_id')->references('id')->on('room_types')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE room_block_allocations ADD CONSTRAINT chk_block_pickup CHECK (picked_up_count <= allocated_count)');

        Schema::create('cancellation_policies', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('property_id', 36);
            $table->string('name', 120);
            $table->unsignedInteger('free_cancel_hours_before_checkin')->default(48);
            $table->string('penalty_type', 20)->default('first_night');
            $table->decimal('penalty_value', 15, 2)->default(0);
            $table->string('noshow_penalty_type', 20)->default('first_night');
            $table->decimal('noshow_penalty_value', 15, 2)->default(0);
            $table->timestamps();

            $table->foreign('property_id')->references('id')->on('properties')->restrictOnDelete();
        });

        Schema::create('deposit_policies', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('property_id', 36);
            $table->string('name', 120);
            $table->string('deposit_type', 20)->default('first_night');
            $table->decimal('deposit_value', 15, 2)->default(0);
            $table->string('due_timing', 30)->default('at_booking');
            $table->timestamps();

            $table->foreign('property_id')->references('id')->on('properties')->restrictOnDelete();
        });

        Schema::create('rate_plans', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('property_id', 36);
            $table->string('code', 32);
            $table->string('name', 120);
            $table->char('cancellation_policy_id', 36);
            $table->char('deposit_policy_id', 36);
            $table->string('meal_plan', 30)->default('room_only');
            $table->boolean('is_refundable')->default(true);
            $table->boolean('is_public_booking_engine')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['property_id', 'code']);
            $table->foreign('property_id')->references('id')->on('properties')->restrictOnDelete();
            $table->foreign('cancellation_policy_id')->references('id')->on('cancellation_policies')->restrictOnDelete();
            $table->foreign('deposit_policy_id')->references('id')->on('deposit_policies')->restrictOnDelete();
        });

        Schema::create('nightly_rates', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('property_id', 36);
            $table->char('rate_plan_id', 36);
            $table->char('room_type_id', 36);
            $table->date('stay_date');
            $table->decimal('rate_amount', 15, 2);
            $table->char('currency', 3)->default('IDR');
            $table->unsignedTinyInteger('min_los')->default(1);
            $table->unsignedTinyInteger('max_los')->nullable();
            $table->boolean('cta')->default(false);
            $table->boolean('ctd')->default(false);
            $table->boolean('stop_sell')->default(false);
            $table->timestamps();

            $table->unique(['property_id', 'rate_plan_id', 'room_type_id', 'stay_date'], 'uk_nightly_rate');
            $table->foreign('property_id')->references('id')->on('properties')->restrictOnDelete();
            $table->foreign('rate_plan_id')->references('id')->on('rate_plans')->restrictOnDelete();
            $table->foreign('room_type_id')->references('id')->on('room_types')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nightly_rates');
        Schema::dropIfExists('rate_plans');
        Schema::dropIfExists('deposit_policies');
        Schema::dropIfExists('cancellation_policies');
        Schema::dropIfExists('room_block_allocations');
        Schema::dropIfExists('room_blocks');
        Schema::dropIfExists('inventory_date_buckets');
        Schema::dropIfExists('rooms');
        Schema::dropIfExists('room_types');
    }
};
