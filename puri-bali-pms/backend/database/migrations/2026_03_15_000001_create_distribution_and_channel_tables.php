<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('promo_codes', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('property_id', 36);
            $table->string('code', 32);
            $table->string('discount_type', 20)->default('percentage'); // percentage, fixed
            $table->decimal('discount_value', 15, 2);
            $table->date('valid_from');
            $table->date('valid_to');
            $table->unsignedInteger('max_uses')->default(500);
            $table->unsignedInteger('used_count')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['property_id', 'code'], 'uk_promo_property_code');
            $table->foreign('property_id')->references('id')->on('properties')->restrictOnDelete();
        });

        Schema::create('ota_channels', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('property_id', 36);
            $table->string('channel_code', 32); // BOOKING_COM, AGODA, EXPEDIA, AIRBNB
            $table->string('channel_name', 100);
            $table->string('status', 20)->default('connected'); // connected, paused
            $table->decimal('commission_pct', 5, 2)->default(15.00);
            $table->string('api_webhook_secret', 120);
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();

            $table->unique(['property_id', 'channel_code'], 'uk_ota_property_channel');
            $table->foreign('property_id')->references('id')->on('properties')->restrictOnDelete();
        });

        Schema::create('ota_room_mappings', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('property_id', 36);
            $table->char('ota_channel_id', 36);
            $table->char('room_type_id', 36);
            $table->char('rate_plan_id', 36);
            $table->string('external_room_id', 64);
            $table->string('external_rate_id', 64);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['ota_channel_id', 'external_room_id'], 'uk_ota_ext_room');
            $table->foreign('property_id')->references('id')->on('properties')->restrictOnDelete();
            $table->foreign('ota_channel_id')->references('id')->on('ota_channels')->cascadeOnDelete();
            $table->foreign('room_type_id')->references('id')->on('room_types')->restrictOnDelete();
            $table->foreign('rate_plan_id')->references('id')->on('rate_plans')->restrictOnDelete();
        });

        Schema::create('ota_sync_logs', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('property_id', 36);
            $table->char('ota_channel_id', 36);
            $table->string('direction', 30); // outbound_ari, inbound_booking, inbound_cancel
            $table->string('external_booking_id', 100)->nullable();
            $table->string('status', 30)->default('success'); // success, duplicate_ignored, failed
            $table->json('payload')->nullable();
            $table->string('response_summary', 255)->nullable();
            $table->timestamp('synced_at')->useCurrent();
            $table->timestamps();

            $table->index(['property_id', 'ota_channel_id', 'synced_at'], 'idx_ota_sync_recent');
            $table->unique(['ota_channel_id', 'external_booking_id'], 'uk_ota_inbound_booking_id');
            $table->foreign('property_id')->references('id')->on('properties')->restrictOnDelete();
            $table->foreign('ota_channel_id')->references('id')->on('ota_channels')->cascadeOnDelete();
        });

        Schema::create('direct_booking_sessions', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('property_id', 36);
            $table->string('session_token', 64)->unique();
            $table->char('room_type_id', 36);
            $table->char('rate_plan_id', 36);
            $table->date('check_in_date');
            $table->date('check_out_date');
            $table->string('promo_code', 32)->nullable();
            $table->decimal('discount_amount', 15, 2)->default(0);
            $table->decimal('quoted_total', 15, 2);
            $table->char('reservation_id', 36)->nullable();
            $table->string('status', 20)->default('confirmed');
            $table->timestamps();

            $table->foreign('property_id')->references('id')->on('properties')->restrictOnDelete();
            $table->foreign('room_type_id')->references('id')->on('room_types')->restrictOnDelete();
            $table->foreign('rate_plan_id')->references('id')->on('rate_plans')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('direct_booking_sessions');
        Schema::dropIfExists('ota_sync_logs');
        Schema::dropIfExists('ota_room_mappings');
        Schema::dropIfExists('ota_channels');
        Schema::dropIfExists('promo_codes');
    }
};
