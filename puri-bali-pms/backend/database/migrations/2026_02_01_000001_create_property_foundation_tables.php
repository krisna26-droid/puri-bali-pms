<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('organizations', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->string('code', 32)->unique();
            $table->string('name', 150);
            $table->string('legal_name', 200)->nullable();
            $table->string('status', 20)->default('active')->index();
            $table->timestamps();
        });

        Schema::create('properties', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('organization_id', 36);
            $table->string('code', 32);
            $table->string('slug', 80)->unique();
            $table->string('name', 150);
            $table->string('timezone', 64)->default('Asia/Makassar');
            $table->char('default_currency', 3)->default('IDR');
            $table->date('current_business_date');
            $table->time('check_in_time')->default('14:00:00');
            $table->time('check_out_time')->default('12:00:00');
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->unique(['organization_id', 'code']);
            $table->index(['organization_id', 'status']);
            $table->foreign('organization_id')->references('id')->on('organizations')->restrictOnDelete();
        });

        Schema::create('property_settings', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('property_id', 36)->unique();
            $table->boolean('hk_inspection_required')->default(true);
            $table->boolean('allow_overbooking_override')->default(false);
            $table->unsignedSmallInteger('late_checkout_grace_minutes')->default(30);
            $table->decimal('refund_manager_threshold', 15, 2)->default(500000.00);
            $table->decimal('refund_owner_threshold', 15, 2)->default(5000000.00);
            $table->decimal('discount_approval_pct', 5, 2)->default(10.00);
            $table->string('default_locale', 10)->default('id');
            $table->char('updated_by', 36)->nullable();
            $table->timestamps();

            $table->foreign('property_id')->references('id')->on('properties')->restrictOnDelete();
        });

        // Blueprint v1.1 A-005 / ADR-014: Effective-dated versioned tax & service charge rules
        Schema::create('tax_fee_rules', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('property_id', 36);
            $table->string('code', 32);
            $table->unsignedInteger('version')->default(1);
            $table->string('name', 100);
            $table->string('calc_type', 20); // percentage, fixed_per_night, fixed_per_stay
            $table->decimal('rate', 8, 4);
            $table->boolean('is_compounded')->default(false);
            $table->unsignedSmallInteger('apply_order')->default(1);
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->char('supersedes_rule_id', 36)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['property_id', 'code', 'version']);
            $table->index(['property_id', 'effective_from', 'effective_to']);
            $table->foreign('property_id')->references('id')->on('properties')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE tax_fee_rules ADD CONSTRAINT chk_tax_effective_dates CHECK (effective_to IS NULL OR effective_to >= effective_from)");

        Schema::create('document_sequences', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('property_id', 36);
            $table->string('doc_type', 30);
            $table->string('prefix', 20);
            $table->unsignedSmallInteger('fiscal_year');
            $table->unsignedBigInteger('last_number')->default(0);
            $table->timestamps();

            $table->unique(['property_id', 'doc_type', 'fiscal_year']);
            $table->foreign('property_id')->references('id')->on('properties')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_sequences');
        Schema::dropIfExists('tax_fee_rules');
        Schema::dropIfExists('property_settings');
        Schema::dropIfExists('properties');
        Schema::dropIfExists('organizations');
    }
};
