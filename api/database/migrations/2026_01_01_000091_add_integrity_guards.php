<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Generated-column uniques (soft delete, nullable scopes) and CHECK constraints MySQL cannot express in Blueprint.
     * RTRIM keeps the expressions valid on MariaDB (Hostinger web hosting), which rejects bare CHAR columns there.
     */
    public function up(): void
    {
        DB::statement(<<<'SQL'
ALTER TABLE `users`
  ADD COLUMN `tenant_key` CHAR(36) AS (COALESCE(RTRIM(`tenant_id`), '')) STORED,
  ADD COLUMN `active_flag` TINYINT AS (IF(`deleted_at` IS NULL, 1, NULL)) STORED,
  ADD UNIQUE KEY `users_tenant_email_active_unique` (`tenant_key`, `email`, `active_flag`),
  ADD UNIQUE KEY `users_tenant_phone_active_unique` (`tenant_key`, `phone`, `active_flag`)
SQL);
        DB::statement(<<<'SQL'
ALTER TABLE `roles`
  ADD COLUMN `tenant_key` CHAR(36) AS (COALESCE(RTRIM(`tenant_id`), '')) STORED,
  ADD UNIQUE KEY `roles_tenant_key_unique` (`tenant_key`, `key`)
SQL);
        DB::statement(<<<'SQL'
ALTER TABLE `user_roles`
  ADD COLUMN `school_key` CHAR(36) AS (COALESCE(RTRIM(`school_id`), '')) STORED,
  ADD UNIQUE KEY `user_roles_user_role_school_unique` (`user_id`, `role_id`, `school_key`)
SQL);
        DB::statement(<<<'SQL'
ALTER TABLE `message_templates`
  ADD COLUMN `tenant_key` CHAR(36) AS (COALESCE(RTRIM(`tenant_id`), '')) STORED,
  ADD UNIQUE KEY `message_templates_scope_unique` (`tenant_key`, `event`, `channel`, `locale`)
SQL);
        DB::statement(<<<'SQL'
ALTER TABLE `settings`
  ADD COLUMN `school_key` CHAR(36) AS (COALESCE(RTRIM(`school_id`), '')) STORED,
  ADD UNIQUE KEY `settings_tenant_school_key_unique` (`tenant_id`, `school_key`, `key`)
SQL);
        DB::statement(<<<'SQL'
ALTER TABLE `enrollments`
  ADD COLUMN `active_flag` TINYINT AS (IF(`status` = 'ACTIVE', 1, NULL)) STORED,
  ADD UNIQUE KEY `enrollments_one_active_per_year_unique` (`student_id`, `academic_year_id`, `active_flag`)
SQL);
        DB::statement(<<<'SQL'
ALTER TABLE `academic_years` ADD CONSTRAINT `academic_years_dates_check` CHECK (`end_date` > `start_date`)
SQL);
        DB::statement(<<<'SQL'
ALTER TABLE `terms` ADD CONSTRAINT `terms_dates_check` CHECK (`end_date` > `start_date`)
SQL);
        DB::statement(<<<'SQL'
ALTER TABLE `holidays` ADD CONSTRAINT `holidays_dates_check` CHECK (`end_date` >= `start_date`)
SQL);
        DB::statement(<<<'SQL'
ALTER TABLE `leave_requests` ADD CONSTRAINT `leave_requests_dates_check` CHECK (`end_date` >= `start_date` AND `days` > 0)
SQL);
        DB::statement(<<<'SQL'
ALTER TABLE `leads` ADD CONSTRAINT `leads_contact_check` CHECK (`phone` IS NOT NULL OR `email` IS NOT NULL)
SQL);
        DB::statement(<<<'SQL'
ALTER TABLE `class_sections` ADD CONSTRAINT `class_sections_capacity_check` CHECK (`capacity` > 0)
SQL);
        DB::statement(<<<'SQL'
ALTER TABLE `student_attendance` ADD CONSTRAINT `student_attendance_times_check` CHECK (`check_out_at` IS NULL OR `check_in_at` IS NULL OR `check_out_at` >= `check_in_at`)
SQL);
        DB::statement(<<<'SQL'
ALTER TABLE `tax_rates` ADD CONSTRAINT `tax_rates_rate_check` CHECK (`rate` >= 0 AND `rate` <= 100)
SQL);
        DB::statement(<<<'SQL'
ALTER TABLE `installment_plan_items` ADD CONSTRAINT `installment_items_pct_check` CHECK (`percentage` > 0 AND `percentage` <= 100)
SQL);
        DB::statement(<<<'SQL'
ALTER TABLE `discounts` ADD CONSTRAINT `discounts_value_check` CHECK (`value` >= 0 AND (`type` <> 'PERCENT' OR `value` <= 100))
SQL);
        DB::statement(<<<'SQL'
ALTER TABLE `fee_structure_items` ADD CONSTRAINT `fee_structure_items_amount_check` CHECK (`amount` >= 0)
SQL);
        DB::statement(<<<'SQL'
ALTER TABLE `invoice_lines` ADD CONSTRAINT `invoice_lines_amounts_check` CHECK (`quantity` > 0 AND `unit_amount` >= 0 AND `discount_amount` >= 0 AND `tax_amount` >= 0)
SQL);
        DB::statement(<<<'SQL'
ALTER TABLE `invoices` ADD CONSTRAINT `invoices_amounts_check` CHECK (`subtotal` >= 0 AND `discount_total` >= 0 AND `tax_total` >= 0 AND `total` >= 0 AND `amount_paid` >= 0 AND `due_date` >= `issue_date`)
SQL);
        DB::statement(<<<'SQL'
ALTER TABLE `payments` ADD CONSTRAINT `payments_amount_check` CHECK (`amount` > 0)
SQL);
        DB::statement(<<<'SQL'
ALTER TABLE `payment_allocations` ADD CONSTRAINT `payment_allocations_amount_check` CHECK (`amount` > 0)
SQL);
        DB::statement(<<<'SQL'
ALTER TABLE `refunds` ADD CONSTRAINT `refunds_amount_check` CHECK (`amount` > 0)
SQL);
        DB::statement(<<<'SQL'
ALTER TABLE `otp_codes` ADD CONSTRAINT `otp_codes_attempts_check` CHECK (`attempts` >= 0 AND `attempts` <= `max_attempts`)
SQL);
    }

    public function down(): void
    {
        // Dropping the tables in the earlier migrations removes these as well.
    }
};
