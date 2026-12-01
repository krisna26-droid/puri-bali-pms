<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('folios', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('property_id', 36);
            $table->char('reservation_id', 36)->nullable();
            $table->char('guest_id', 36)->nullable();
            $table->string('folio_number', 32);
            $table->string('folio_type', 20)->default('guest'); // guest, master, company_ar
            $table->string('label', 120)->default('Primary Guest Folio');
            $table->char('currency', 3)->default('IDR');
            $table->string('status', 20)->default('open'); // open, settled, closed, voided
            $table->decimal('total_charges', 15, 2)->default(0);
            $table->decimal('total_payments', 15, 2)->default(0);
            $table->decimal('balance', 15, 2)->default(0);
            $table->char('created_by', 36)->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->unique(['property_id', 'folio_number'], 'uk_folio_number');
            $table->index(['property_id', 'reservation_id']);
            $table->foreign('property_id')->references('id')->on('properties')->restrictOnDelete();
            $table->foreign('reservation_id')->references('id')->on('reservations')->restrictOnDelete();
            $table->foreign('guest_id')->references('id')->on('guests')->restrictOnDelete();
        });

        Schema::create('folio_items', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('property_id', 36);
            $table->char('folio_id', 36);
            $table->char('reservation_id', 36)->nullable();
            $table->date('business_date');
            $table->string('item_type', 30); // room_charge, fnb, spa, minibar, adjustment, transfer_in, transfer_out
            $table->string('description', 200);
            $table->decimal('quantity', 10, 2)->default(1);
            $table->decimal('unit_amount', 15, 2);
            $table->decimal('subtotal_amount', 15, 2);
            $table->decimal('service_charge_amount', 15, 2)->default(0);
            $table->decimal('tax_amount', 15, 2)->default(0);
            $table->decimal('total_amount', 15, 2);
            $table->boolean('is_voided')->default(false);
            $table->string('void_reason', 255)->nullable();
            $table->char('voided_by', 36)->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->char('posted_by', 36)->nullable();
            $table->string('source_reference', 120)->nullable();
            $table->timestamps();

            $table->index(['property_id', 'folio_id', 'is_voided']);
            $table->unique(['property_id', 'source_reference'], 'uk_folio_item_source_ref');
            $table->foreign('property_id')->references('id')->on('properties')->restrictOnDelete();
            $table->foreign('folio_id')->references('id')->on('folios')->restrictOnDelete();
        });

        Schema::create('cashier_shifts', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('property_id', 36);
            $table->char('user_id', 36);
            $table->string('shift_code', 32);
            $table->date('business_date');
            $table->decimal('opening_float', 15, 2)->default(0);
            $table->decimal('expected_cash', 15, 2)->default(0);
            $table->decimal('actual_cash', 15, 2)->nullable();
            $table->decimal('variance', 15, 2)->nullable();
            $table->string('status', 20)->default('open'); // open, closed
            $table->timestamp('opened_at')->useCurrent();
            $table->timestamp('closed_at')->nullable();
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->unique(['property_id', 'shift_code'], 'uk_shift_code');
            $table->index(['property_id', 'user_id', 'status']);
            $table->foreign('property_id')->references('id')->on('properties')->restrictOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->restrictOnDelete();
        });

        Schema::create('payments', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('property_id', 36);
            $table->char('folio_id', 36);
            $table->char('reservation_id', 36)->nullable();
            $table->char('cashier_shift_id', 36)->nullable();
            $table->string('payment_reference', 64);
            $table->string('provider', 30); // cash, card_edc, bank_transfer, xendit, flywire, direct_bill_ar
            $table->string('provider_transaction_id', 120)->nullable();
            $table->string('direction', 20)->default('payment'); // payment, refund, deposit
            $table->string('status', 20)->default('captured'); // pending, captured, failed, refunded
            $table->decimal('amount', 15, 2);
            $table->char('currency', 3)->default('IDR');
            $table->decimal('fx_rate', 12, 6)->default(1);
            $table->decimal('original_amount', 15, 2)->nullable();
            $table->char('original_currency', 3)->nullable();
            $table->string('payment_url', 255)->nullable();
            $table->json('metadata')->nullable();
            $table->char('recorded_by', 36)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->unique(['property_id', 'payment_reference'], 'uk_payment_ref');
            $table->index(['property_id', 'provider', 'status']);
            $table->foreign('property_id')->references('id')->on('properties')->restrictOnDelete();
            $table->foreign('folio_id')->references('id')->on('folios')->restrictOnDelete();
            $table->foreign('cashier_shift_id')->references('id')->on('cashier_shifts')->nullOnDelete();
        });

        Schema::create('payment_webhook_events', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('property_id', 36)->nullable();
            $table->string('provider', 30); // xendit, flywire
            $table->string('event_id', 120);
            $table->string('event_type', 60);
            $table->boolean('signature_valid')->default(false);
            $table->json('payload');
            $table->string('processing_status', 30)->default('processed'); // processed, duplicate_ignored, rejected_signature
            $table->timestamp('processed_at')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['provider', 'event_id'], 'uk_webhook_provider_event');
        });

        Schema::create('refund_approval_requests', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('property_id', 36);
            $table->char('folio_id', 36);
            $table->char('payment_id', 36)->nullable();
            $table->char('folio_item_id', 36)->nullable();
            $table->string('request_type', 30); // refund, high_value_void, adjustment
            $table->decimal('amount', 15, 2);
            $table->string('reason', 255);
            $table->string('status', 20)->default('pending'); // pending, approved, rejected
            $table->char('requested_by', 36);
            $table->char('approved_by', 36)->nullable();
            $table->string('decision_note', 255)->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->index(['property_id', 'status']);
            $table->foreign('property_id')->references('id')->on('properties')->restrictOnDelete();
            $table->foreign('folio_id')->references('id')->on('folios')->restrictOnDelete();
            $table->foreign('requested_by')->references('id')->on('users')->restrictOnDelete();
        });

        Schema::create('ar_accounts', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('property_id', 36);
            $table->string('account_code', 32);
            $table->string('company_name', 150);
            $table->string('contact_email', 150)->nullable();
            $table->decimal('credit_limit', 15, 2)->default(50000000);
            $table->decimal('current_balance', 15, 2)->default(0);
            $table->unsignedSmallInteger('payment_terms_days')->default(30);
            $table->string('status', 20)->default('active'); // active, suspended
            $table->timestamps();

            $table->unique(['property_id', 'account_code'], 'uk_ar_account_code');
            $table->foreign('property_id')->references('id')->on('properties')->restrictOnDelete();
        });

        Schema::create('ar_invoices', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('property_id', 36);
            $table->char('ar_account_id', 36);
            $table->char('folio_id', 36);
            $table->string('invoice_number', 40);
            $table->date('issue_date');
            $table->date('due_date');
            $table->decimal('total_amount', 15, 2);
            $table->decimal('paid_amount', 15, 2)->default(0);
            $table->string('status', 20)->default('open'); // open, partially_paid, paid, overdue
            $table->timestamps();

            $table->unique(['property_id', 'invoice_number'], 'uk_ar_invoice_num');
            $table->foreign('property_id')->references('id')->on('properties')->restrictOnDelete();
            $table->foreign('ar_account_id')->references('id')->on('ar_accounts')->restrictOnDelete();
            $table->foreign('folio_id')->references('id')->on('folios')->restrictOnDelete();
        });

        Schema::create('night_audit_runs', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('property_id', 36);
            $table->date('business_date');
            $table->date('next_business_date');
            $table->string('idempotency_key', 80);
            $table->string('status', 20)->default('completed'); // completed, blocked
            $table->unsignedInteger('rooms_posted_count')->default(0);
            $table->decimal('room_revenue_posted', 15, 2)->default(0);
            $table->decimal('tax_posted', 15, 2)->default(0);
            $table->json('summary_snapshot')->nullable();
            $table->char('executed_by', 36)->nullable();
            $table->timestamp('executed_at')->useCurrent();
            $table->timestamps();

            $table->unique(['property_id', 'business_date'], 'uk_night_audit_bdate');
            $table->foreign('property_id')->references('id')->on('properties')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('night_audit_runs');
        Schema::dropIfExists('ar_invoices');
        Schema::dropIfExists('ar_accounts');
        Schema::dropIfExists('refund_approval_requests');
        Schema::dropIfExists('payment_webhook_events');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('cashier_shifts');
        Schema::dropIfExists('folio_items');
        Schema::dropIfExists('folios');
    }
};
