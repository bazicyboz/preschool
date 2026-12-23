<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Finance: tax_rates, fee_heads, fee_structures, fee_structure_items, installment_plans, installment_plan_items, discounts, student_fee_plans, student_discounts, invoices, invoice_lines, payments, payment_allocations, payment_gateway_events, refunds */
    public function up(): void
    {
        Schema::create('tax_rates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('name')->comment('"VAT 5%", "Zero-rated", "Exempt"');
            $table->decimal('rate', 5, 2);
            $table->string('code')->comment('SR, ZR, EX (UAE FTA categories)');
            $table->boolean('is_active')->default(true);
            $table->datetimes(3);
            $table->unique(['tenant_id', 'code'], 'tax_rates_tenant_id_code_unique');
        });

        Schema::create('fee_heads', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('code')->comment('TUITION, REGISTRATION, ADMISSION, TRANSPORT, UNIFORM, BOOKS, MEALS, ACTIVITY');
            $table->string('name_en');
            $table->string('name_ar')->nullable();
            $table->uuid('tax_rate_id')->nullable();
            $table->boolean('is_refundable')->default(true);
            $table->boolean('is_discountable')->default(true);
            $table->string('gl_account')->nullable();
            $table->boolean('is_active')->default(true);
            $table->datetimes(3);
            $table->unique(['tenant_id', 'code'], 'fee_heads_tenant_id_code_unique');
        });

        Schema::create('fee_structures', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('school_id');
            $table->uuid('academic_year_id');
            $table->uuid('program_id');
            $table->string('name');
            $table->char('currency', 3)->default('AED');
            $table->boolean('is_active')->default(true);
            $table->string('approved_ref')->nullable()->comment('regulator fee approval reference');
            $table->datetimes(3);
            $table->unique(['school_id', 'academic_year_id', 'program_id', 'name'], 'fee_structures_school_id_academic_year_id_program_id_name_unique');
            $table->index(['tenant_id'], 'fee_structures_tenant_id_index');
        });

        Schema::create('fee_structure_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('fee_structure_id');
            $table->uuid('fee_head_id');
            $table->decimal('amount', 12, 2);
            $table->enum('frequency', ['ONE_TIME', 'MONTHLY', 'TERM', 'ANNUAL']);
            $table->boolean('is_mandatory')->default(true);
            $table->datetimes(3);
            $table->unique(['fee_structure_id', 'fee_head_id'], 'fee_structure_items_fee_structure_id_fee_head_id_unique');
        });

        Schema::create('installment_plans', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('name')->comment('Annual, 3 terms, 10 months');
            $table->boolean('is_active')->default(true);
            $table->datetimes(3);
            $table->unique(['tenant_id', 'name'], 'installment_plans_tenant_id_name_unique');
        });

        Schema::create('installment_plan_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('installment_plan_id');
            $table->integer('sequence');
            $table->string('label')->comment('e.g. Term 1');
            $table->decimal('percentage', 5, 2);
            $table->date('due_date');
            $table->datetimes(3);
            $table->unique(['installment_plan_id', 'sequence'], 'installment_plan_items_installment_plan_id_sequence_unique');
        });

        Schema::create('discounts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('code');
            $table->string('name');
            $table->enum('category', ['SIBLING', 'SCHOLARSHIP', 'STAFF', 'EARLY_PAYMENT', 'PROMOTIONAL', 'OTHER']);
            $table->enum('type', ['PERCENT', 'FIXED']);
            $table->decimal('value', 12, 2)->comment('percent or AED amount');
            $table->uuid('fee_head_id')->nullable()->comment('NULL = applies to all discountable heads');
            $table->integer('sibling_order')->nullable()->comment('for SIBLING: applies from the Nth child (2 = second child)');
            $table->boolean('requires_approval')->default(true);
            $table->date('valid_from')->nullable();
            $table->date('valid_to')->nullable();
            $table->boolean('is_active')->default(true);
            $table->datetimes(3);
            $table->unique(['tenant_id', 'code'], 'discounts_tenant_id_code_unique');
        });

        Schema::create('student_fee_plans', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('student_id');
            $table->uuid('academic_year_id');
            $table->uuid('fee_structure_id');
            $table->uuid('installment_plan_id')->nullable();
            $table->uuid('bill_to_guardian_id')->nullable();
            $table->datetimes(3);
            $table->unique(['student_id', 'academic_year_id'], 'student_fee_plans_student_id_academic_year_id_unique');
            $table->index(['tenant_id', 'fee_structure_id'], 'student_fee_plans_tenant_id_fee_structure_id_index');
        });

        Schema::create('student_discounts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('student_id');
            $table->uuid('discount_id');
            $table->uuid('academic_year_id');
            $table->decimal('override_value', 12, 2)->nullable();
            $table->text('reason')->nullable();
            $table->string('status')->default('pending')->comment('pending, approved, rejected');
            $table->uuid('approved_by_id')->nullable();
            $table->dateTime('approved_at', 3)->nullable();
            $table->datetimes(3);
            $table->unique(['student_id', 'discount_id', 'academic_year_id'], 'student_discounts_student_id_discount_id_academic_year_id_unique');
            $table->index(['tenant_id', 'status'], 'student_discounts_tenant_id_status_index');
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('school_id');
            $table->string('invoice_no');
            $table->uuid('student_id')->nullable()->comment('NULL for pre-enrolment registration fee invoices');
            $table->uuid('application_id')->nullable();
            $table->uuid('family_id')->nullable();
            $table->uuid('bill_to_guardian_id')->nullable();
            $table->uuid('academic_year_id')->nullable();
            $table->string('installment_label')->nullable();
            $table->date('issue_date');
            $table->date('due_date');
            $table->char('currency', 3)->default('AED');
            $table->decimal('subtotal', 12, 2)->default(0);
            $table->decimal('discount_total', 12, 2)->default(0);
            $table->decimal('tax_total', 12, 2)->default(0);
            $table->decimal('total', 12, 2)->default(0);
            $table->decimal('amount_paid', 12, 2)->default(0);
            $table->decimal('balance_due', 12, 2)->default(0);
            $table->enum('status', ['DRAFT', 'ISSUED', 'PARTIALLY_PAID', 'PAID', 'OVERDUE', 'VOID'])->default('DRAFT');
            $table->text('notes')->nullable();
            $table->text('void_reason')->nullable();
            $table->uuid('issued_by_id')->nullable();
            $table->dateTime('issued_at', 3)->nullable();
            $table->datetimes(3);
            $table->unique(['tenant_id', 'invoice_no'], 'invoices_tenant_id_invoice_no_unique');
            $table->index(['tenant_id', 'student_id'], 'invoices_tenant_id_student_id_index');
            $table->index(['tenant_id', 'family_id'], 'invoices_tenant_id_family_id_index');
            $table->index(['tenant_id', 'status', 'due_date'], 'invoices_tenant_id_status_due_date_index');
            $table->index(['tenant_id', 'school_id', 'issue_date'], 'invoices_tenant_id_school_id_issue_date_index');
        });

        Schema::create('invoice_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('invoice_id');
            $table->uuid('fee_head_id');
            $table->text('description');
            $table->decimal('quantity', 10, 2)->default(1);
            $table->decimal('unit_amount', 12, 2);
            $table->decimal('discount_amount', 12, 2)->default(0);
            $table->uuid('discount_id')->nullable();
            $table->uuid('tax_rate_id')->nullable();
            $table->decimal('tax_rate_percent', 5, 2)->default(0)->comment('snapshot at invoice time');
            $table->decimal('tax_amount', 12, 2)->default(0);
            $table->decimal('line_total', 12, 2);
            $table->integer('sequence')->default(0);
            $table->datetimes(3);
            $table->index(['tenant_id', 'invoice_id'], 'invoice_lines_tenant_id_invoice_id_index');
            $table->index(['tenant_id', 'fee_head_id'], 'invoice_lines_tenant_id_fee_head_id_index');
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('school_id');
            $table->string('receipt_no')->nullable();
            $table->uuid('family_id')->nullable();
            $table->uuid('payer_guardian_id')->nullable();
            $table->decimal('amount', 12, 2);
            $table->char('currency', 3)->default('AED');
            $table->enum('method', ['CARD_ONLINE', 'POS_CARD', 'CASH', 'CHEQUE', 'BANK_TRANSFER', 'WALLET']);
            $table->enum('status', ['PENDING', 'SUCCEEDED', 'FAILED', 'PARTIALLY_REFUNDED', 'REFUNDED'])->default('PENDING');
            $table->string('reference')->nullable()->comment('cheque no, bank transfer ref, POS slip');
            $table->date('cheque_date')->nullable();
            $table->string('bank_name')->nullable();
            $table->string('gateway')->nullable()->comment('ngenius, telr, checkout, stripe');
            $table->string('gateway_payment_id')->nullable();
            $table->string('gateway_order_ref')->nullable();
            $table->dateTime('paid_at', 3)->nullable();
            $table->uuid('received_by_id')->nullable();
            $table->text('notes')->nullable();
            $table->datetimes(3);
            $table->unique(['tenant_id', 'receipt_no'], 'payments_tenant_id_receipt_no_unique');
            $table->unique(['gateway', 'gateway_payment_id'], 'payments_gateway_gateway_payment_id_unique');
            $table->index(['tenant_id', 'family_id'], 'payments_tenant_id_family_id_index');
            $table->index(['tenant_id', 'status', 'paid_at'], 'payments_tenant_id_status_paid_at_index');
            $table->index(['tenant_id', 'school_id', 'paid_at'], 'payments_tenant_id_school_id_paid_at_index');
        });

        Schema::create('payment_allocations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('payment_id');
            $table->uuid('invoice_id');
            $table->decimal('amount', 12, 2);
            $table->datetimes(3);
            $table->unique(['payment_id', 'invoice_id'], 'payment_allocations_payment_id_invoice_id_unique');
            $table->index(['tenant_id', 'invoice_id'], 'payment_allocations_tenant_id_invoice_id_index');
        });

        Schema::create('payment_gateway_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->nullable();
            $table->string('gateway');
            $table->string('event_id')->comment('provider\'s event id, for idempotency');
            $table->string('event_type');
            $table->uuid('payment_id')->nullable();
            $table->json('payload');
            $table->boolean('signature_ok');
            $table->dateTime('processed_at', 3)->nullable();
            $table->text('error')->nullable();
            $table->datetimes(3);
            $table->unique(['gateway', 'event_id'], 'payment_gateway_events_gateway_event_id_unique');
            $table->index(['payment_id'], 'payment_gateway_events_payment_id_index');
        });

        Schema::create('refunds', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('refund_no');
            $table->uuid('payment_id');
            $table->uuid('invoice_id')->nullable();
            $table->decimal('amount', 12, 2);
            $table->text('reason');
            $table->enum('status', ['REQUESTED', 'APPROVED', 'REJECTED', 'PROCESSED'])->default('REQUESTED');
            $table->enum('method', ['CARD_ONLINE', 'POS_CARD', 'CASH', 'CHEQUE', 'BANK_TRANSFER', 'WALLET']);
            $table->string('gateway_refund_id')->nullable();
            $table->uuid('requested_by_id')->nullable();
            $table->uuid('approved_by_id')->nullable();
            $table->dateTime('approved_at', 3)->nullable();
            $table->dateTime('processed_at', 3)->nullable();
            $table->datetimes(3);
            $table->unique(['tenant_id', 'refund_no'], 'refunds_tenant_id_refund_no_unique');
            $table->index(['tenant_id', 'status'], 'refunds_tenant_id_status_index');
            $table->index(['tenant_id', 'payment_id'], 'refunds_tenant_id_payment_id_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('refunds');
        Schema::dropIfExists('payment_gateway_events');
        Schema::dropIfExists('payment_allocations');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('invoice_lines');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('student_discounts');
        Schema::dropIfExists('student_fee_plans');
        Schema::dropIfExists('discounts');
        Schema::dropIfExists('installment_plan_items');
        Schema::dropIfExists('installment_plans');
        Schema::dropIfExists('fee_structure_items');
        Schema::dropIfExists('fee_structures');
        Schema::dropIfExists('fee_heads');
        Schema::dropIfExists('tax_rates');
    }
};
