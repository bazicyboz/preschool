<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Finance and Accounting: chart of accounts and journal, bank and cash
 * accounts with statement matching, suppliers and expenses, and payroll.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ledger_accounts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('code', 12);
            $table->string('name_en');
            $table->string('name_ar')->nullable();
            $table->enum('type', ['ASSET', 'LIABILITY', 'EQUITY', 'INCOME', 'EXPENSE']);
            $table->string('system_key', 40)->nullable()->comment('set on the accounts the app posts to by itself');
            $table->boolean('is_active')->default(true);
            $table->datetimes(3);
            $table->unique(['tenant_id', 'code'], 'ledger_accounts_tenant_code_unique');
            $table->index(['tenant_id', 'system_key'], 'ledger_accounts_tenant_key_index');
        });

        Schema::create('bank_accounts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('school_id')->nullable();
            $table->string('name');
            $table->enum('kind', ['BANK', 'CASH', 'CARD']);
            $table->string('bank_name')->nullable();
            $table->string('iban', 40)->nullable();
            $table->uuid('ledger_account_id');
            $table->decimal('opening_balance', 12, 2)->default(0);
            $table->date('opening_date')->nullable();
            $table->json('methods')->nullable()->comment('fee payment methods that land in this account');
            $table->boolean('is_active')->default(true);
            $table->datetimes(3);
            $table->index(['tenant_id'], 'bank_accounts_tenant_index');
        });

        Schema::create('journal_entries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('school_id')->nullable();
            $table->string('entry_no', 30)->nullable();
            $table->date('date');
            $table->string('memo')->nullable();
            $table->string('source_type', 30)->nullable()->comment('invoice, payment, refund, expense, payroll, bank, manual, transfer, statement');
            $table->uuid('source_id')->nullable();
            $table->string('source_key', 80)->nullable();
            $table->char('hash', 40)->nullable();
            $table->boolean('is_manual')->default(false);
            $table->uuid('created_by_id')->nullable();
            $table->datetimes(3);
            $table->unique(['tenant_id', 'source_key'], 'journal_entries_tenant_source_unique');
            $table->index(['tenant_id', 'date'], 'journal_entries_tenant_date_index');
        });

        Schema::create('journal_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('journal_entry_id');
            $table->uuid('ledger_account_id');
            $table->uuid('school_id')->nullable();
            $table->date('date');
            $table->decimal('debit', 12, 2)->default(0);
            $table->decimal('credit', 12, 2)->default(0);
            $table->string('memo')->nullable();
            $table->datetimes(3);
            $table->index(['tenant_id', 'ledger_account_id', 'date'], 'journal_lines_account_date_index');
            $table->index(['journal_entry_id'], 'journal_lines_entry_index');
        });

        Schema::create('suppliers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('name');
            $table->string('trn', 20)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('email')->nullable();
            $table->string('address')->nullable();
            $table->integer('payment_terms_days')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->datetimes(3);
            $table->index(['tenant_id', 'name'], 'suppliers_tenant_name_index');
        });

        Schema::create('expense_categories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('name_en');
            $table->string('name_ar')->nullable();
            $table->uuid('ledger_account_id');
            $table->boolean('is_active')->default(true);
            $table->datetimes(3);
            $table->unique(['tenant_id', 'name_en'], 'expense_categories_tenant_name_unique');
        });

        Schema::create('expenses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('school_id');
            $table->string('expense_no', 30);
            $table->uuid('supplier_id')->nullable();
            $table->uuid('category_id');
            $table->date('date');
            $table->string('supplier_ref', 60)->nullable()->comment("supplier's invoice number");
            $table->string('description')->nullable();
            $table->decimal('amount', 12, 2)->comment('before VAT');
            $table->uuid('tax_rate_id')->nullable();
            $table->decimal('tax_amount', 12, 2)->default(0);
            $table->decimal('total', 12, 2);
            $table->boolean('has_tax_invoice')->default(true);
            $table->boolean('reverse_charge')->default(false);
            $table->date('due_date')->nullable();
            $table->enum('status', ['UNPAID', 'PAID', 'VOID'])->default('UNPAID');
            $table->date('paid_on')->nullable();
            $table->uuid('bank_account_id')->nullable();
            $table->string('receipt_path')->nullable();
            $table->string('receipt_name')->nullable();
            $table->text('void_reason')->nullable();
            $table->uuid('created_by_id')->nullable();
            $table->datetimes(3);
            $table->unique(['tenant_id', 'expense_no'], 'expenses_tenant_no_unique');
            $table->index(['tenant_id', 'school_id', 'date'], 'expenses_tenant_school_date_index');
            $table->index(['tenant_id', 'supplier_id'], 'expenses_tenant_supplier_index');
        });

        Schema::create('bank_statement_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('bank_account_id');
            $table->date('date');
            $table->string('description')->nullable();
            $table->string('reference', 80)->nullable();
            $table->decimal('amount', 12, 2)->comment('money in is positive, out is negative');
            $table->string('line_key', 64);
            $table->enum('status', ['UNMATCHED', 'MATCHED', 'IGNORED'])->default('UNMATCHED');
            $table->uuid('journal_line_id')->nullable();
            $table->datetimes(3);
            $table->unique(['bank_account_id', 'line_key'], 'bank_statement_lines_account_key_unique');
            $table->index(['tenant_id', 'bank_account_id', 'date'], 'bank_statement_lines_account_date_index');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->enum('cheque_status', ['RECEIVED', 'DEPOSITED', 'CLEARED', 'BOUNCED'])->nullable()->after('bank_name');
            $table->date('cheque_status_on')->nullable()->after('cheque_status');
        });

        Schema::create('staff_salaries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('staff_id');
            $table->decimal('basic', 12, 2)->default(0);
            $table->decimal('housing', 12, 2)->default(0);
            $table->decimal('transport', 12, 2)->default(0);
            $table->decimal('other_allowance', 12, 2)->default(0);
            $table->enum('pay_method', ['BANK', 'CASH'])->default('BANK');
            $table->string('iban', 40)->nullable();
            $table->string('bank_routing_code', 20)->nullable()->comment('WPS agent ID of the staff member\'s bank');
            $table->string('labour_personal_no', 20)->nullable()->comment('MOHRE personal number for WPS');
            $table->datetimes(3);
            $table->unique('staff_id', 'staff_salaries_staff_unique');
        });

        Schema::create('payroll_runs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('school_id');
            $table->char('month', 7)->comment('YYYY-MM');
            $table->enum('status', ['DRAFT', 'APPROVED', 'PAID'])->default('DRAFT');
            $table->decimal('gross_total', 12, 2)->default(0);
            $table->decimal('deduction_total', 12, 2)->default(0);
            $table->decimal('net_total', 12, 2)->default(0);
            $table->uuid('approved_by_id')->nullable();
            $table->dateTime('approved_at', 3)->nullable();
            $table->date('paid_on')->nullable();
            $table->uuid('bank_account_id')->nullable();
            $table->datetimes(3);
            $table->unique(['school_id', 'month'], 'payroll_runs_school_month_unique');
            $table->index(['tenant_id'], 'payroll_runs_tenant_index');
        });

        Schema::create('payroll_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('payroll_run_id');
            $table->uuid('staff_id');
            $table->decimal('basic', 12, 2)->default(0);
            $table->decimal('housing', 12, 2)->default(0);
            $table->decimal('transport', 12, 2)->default(0);
            $table->decimal('other_allowance', 12, 2)->default(0);
            $table->decimal('gross', 12, 2)->default(0);
            $table->decimal('days_worked', 5, 1)->default(0);
            $table->decimal('unpaid_days', 5, 1)->default(0);
            $table->decimal('unpaid_deduction', 12, 2)->default(0);
            $table->decimal('advance_deduction', 12, 2)->default(0);
            $table->decimal('other_deduction', 12, 2)->default(0);
            $table->decimal('addition', 12, 2)->default(0);
            $table->decimal('net', 12, 2)->default(0);
            $table->enum('pay_method', ['BANK', 'CASH'])->default('BANK');
            $table->string('note')->nullable();
            $table->datetimes(3);
            $table->unique(['payroll_run_id', 'staff_id'], 'payroll_lines_run_staff_unique');
        });
    }

    public function down(): void
    {
        foreach (['payroll_lines', 'payroll_runs', 'staff_salaries', 'bank_statement_lines', 'expenses', 'expense_categories', 'suppliers', 'journal_lines', 'journal_entries', 'bank_accounts', 'ledger_accounts'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('payments', fn (Blueprint $table) => $table->dropColumn(['cheque_status', 'cheque_status_on']));
    }
};
