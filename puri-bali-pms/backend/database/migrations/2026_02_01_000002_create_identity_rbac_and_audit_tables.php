<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('organization_id', 36);
            $table->string('full_name', 150);
            $table->string('email', 190)->unique();
            $table->string('password', 255);
            $table->string('status', 20)->default('active'); // active, suspended, inactive
            $table->boolean('mfa_enabled')->default(false);
            $table->text('mfa_secret_encrypted')->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->timestamp('deactivated_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'status']);
            $table->foreign('organization_id')->references('id')->on('organizations')->restrictOnDelete();
        });

        Schema::create('personal_access_tokens', function (Blueprint $table): void {
            $table->id();
            $table->string('tokenable_type');
            $table->char('tokenable_id', 36);
            $table->string('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->index(['tokenable_type', 'tokenable_id']);
        });

        Schema::create('roles', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->string('code', 32)->unique();
            $table->string('name', 80);
            $table->string('scope_level', 20)->default('property'); // organization, property, public
            $table->boolean('is_system')->default(true);
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('permissions', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->string('code', 80)->unique();
            $table->string('module_code', 16)->index();
            $table->string('description', 200);
            $table->boolean('is_sensitive')->default(false);
            $table->timestamps();
        });

        Schema::create('role_permissions', function (Blueprint $table): void {
            $table->char('role_id', 36);
            $table->char('permission_id', 36);
            $table->primary(['role_id', 'permission_id']);
            $table->foreign('role_id')->references('id')->on('roles')->cascadeOnDelete();
            $table->foreign('permission_id')->references('id')->on('permissions')->cascadeOnDelete();
        });

        Schema::create('user_property_roles', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('user_id', 36);
            $table->char('property_id', 36);
            $table->char('role_id', 36);
            $table->char('assigned_by', 36)->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'property_id', 'role_id']);
            $table->index(['property_id', 'role_id']);
            $table->foreign('user_id')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('property_id')->references('id')->on('properties')->restrictOnDelete();
            $table->foreign('role_id')->references('id')->on('roles')->restrictOnDelete();
        });

        // Blueprint v1.1 A-011 / ADR-016: Append-only SHA-256 hash-chained audit_logs
        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('organization_id', 36);
            $table->char('property_id', 36)->nullable();
            $table->char('actor_user_id', 36)->nullable();
            $table->string('actor_role', 32)->nullable();
            $table->string('event_code', 80)->index();
            $table->string('entity_type', 50);
            $table->char('entity_id', 36)->nullable();
            $table->json('before_state')->nullable();
            $table->json('after_state')->nullable();
            $table->text('reason')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->char('correlation_id', 36)->nullable();
            $table->char('prev_hash', 64)->nullable();
            $table->char('entry_hash', 64);
            $table->timestamp('created_at')->useCurrent();

            $table->index(['property_id', 'created_at']);
            $table->index(['entity_type', 'entity_id']);
            $table->foreign('organization_id')->references('id')->on('organizations')->restrictOnDelete();
        });

        // Enforce append-only immutability at MySQL 8.4 trigger level (ADR-016)
        DB::unprepared("
            CREATE TRIGGER trg_audit_logs_no_update
            BEFORE UPDATE ON audit_logs
            FOR EACH ROW
            BEGIN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_logs is strictly append-only (UPDATE forbidden)';
            END
        ");

        DB::unprepared("
            CREATE TRIGGER trg_audit_logs_no_delete
            BEFORE DELETE ON audit_logs
            FOR EACH ROW
            BEGIN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_logs is strictly append-only (DELETE forbidden)';
            END
        ");
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS trg_audit_logs_no_delete');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_audit_logs_no_update');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('user_property_roles');
        Schema::dropIfExists('role_permissions');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('personal_access_tokens');
        Schema::dropIfExists('users');
    }
};
