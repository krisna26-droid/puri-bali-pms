<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('guests', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('property_id', 36);
            $table->string('first_name', 80);
            $table->string('last_name', 80);
            $table->string('email', 190)->nullable();
            $table->string('phone', 40)->nullable();
            $table->char('nationality', 2)->nullable();
            $table->string('id_type', 30)->nullable();
            $table->text('id_number_encrypted')->nullable();
            $table->string('id_number_last4', 8)->nullable();
            $table->string('vip_tier', 20)->default('none');
            $table->text('preferences')->nullable();
            $table->string('status', 20)->default('active'); // active, merged, anonymized
            $table->char('merged_into_guest_id', 36)->nullable();
            $table->timestamps();

            $table->index(['property_id', 'email']);
            $table->index(['property_id', 'phone']);
            $table->index(['property_id', 'last_name']);
            $table->foreign('property_id')->references('id')->on('properties')->restrictOnDelete();
        });

        Schema::create('guest_consents', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('property_id', 36);
            $table->char('guest_id', 36);
            $table->string('consent_type', 40);
            $table->boolean('granted')->default(false);
            $table->string('source', 40)->default('front_desk');
            $table->timestamp('recorded_at')->useCurrent();

            $table->index(['guest_id', 'consent_type']);
            $table->foreign('property_id')->references('id')->on('properties')->restrictOnDelete();
            $table->foreign('guest_id')->references('id')->on('guests')->restrictOnDelete();
        });

        Schema::create('guest_merge_history', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('property_id', 36);
            $table->char('survivor_guest_id', 36);
            $table->char('merged_guest_id', 36);
            $table->json('merged_snapshot');
            $table->char('merged_by', 36);
            $table->timestamp('merged_at')->useCurrent();

            $table->index(['property_id', 'survivor_guest_id']);
            $table->foreign('property_id')->references('id')->on('properties')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guest_merge_history');
        Schema::dropIfExists('guest_consents');
        Schema::dropIfExists('guests');
    }
};
