"use client";

import { useSession } from "@/components/AppProviders";
import { SubNav } from "@/components/SubNav";

export type LedgerAccount = { id: string; code: string; name_en: string; name_ar: string | null; type: string; system_key: string | null; is_active: boolean; balance: string };
export type BankAccount = { id: string; name: string; kind: "BANK" | "CASH" | "CARD"; bank_name: string | null; iban: string | null; ledger_account_id: string; opening_balance: string; opening_date: string | null; methods: string[] | null; is_active: boolean; balance: string; unmatched: number; unmatched_total: string; statement_to: string | null; school_id: string | null };
export type Supplier = { id: string; name: string; trn: string | null; phone: string | null; email: string | null; address: string | null; payment_terms_days: number | null; notes: string | null; is_active: boolean; owed: string; paid: string };
export type ExpenseCategory = { id: string; name_en: string; name_ar: string | null; ledger_account_id: string; is_active: boolean; account?: { id: string; code: string; name_en: string } };
export type Expense = {
  id: string; expense_no: string; school_id: string; supplier_id: string | null; category_id: string; date: string; supplier_ref: string | null; description: string | null;
  amount: string; tax_rate_id: string | null; tax_amount: string; total: string; has_tax_invoice: boolean; reverse_charge: boolean; due_date: string | null;
  status: "UNPAID" | "PAID" | "VOID"; paid_on: string | null; bank_account_id: string | null; receipt_name: string | null; has_receipt: boolean; void_reason: string | null;
  supplier?: { id: string; name: string } | null; category?: { id: string; name_en: string; name_ar: string | null } | null; bank_account?: { id: string; name: string } | null;
};

export const EXPENSE_TONE = { UNPAID: "orange", PAID: "green", VOID: "grey" } as const;
export const RUN_TONE = { DRAFT: "orange", APPROVED: "blue", PAID: "green" } as const;
export const LINE_TONE = { UNMATCHED: "orange", MATCHED: "green", IGNORED: "grey" } as const;
export const CHEQUE_TONE = { RECEIVED: "blue", DEPOSITED: "purple", CLEARED: "green", BOUNCED: "red" } as const;

/** A money amount typed in a box: digits with up to two decimals. */
export const isMoney = (v: string) => /^\d{1,10}(\.\d{1,2})?$/.test(v.trim());
export const num = (v: string | number | null | undefined) => Number(v ?? 0);

/** "January 2027" in the reader's language. */
export const monthName = (m: string, locale: string) => new Intl.DateTimeFormat(locale === "ar" ? "ar-AE-u-nu-latn" : "en-GB", { month: "long", year: "numeric", timeZone: "UTC" }).format(new Date(`${m}-15T00:00:00Z`));

/** First day and last day of a month, as YYYY-MM-DD. */
export function monthRange(month: string): [string, string] {
  const [y, m] = month.split("-").map(Number);
  const last = new Date(Date.UTC(y, m, 0)).getUTCDate();
  return [`${month}-01`, `${month}-${String(last).padStart(2, "0")}`];
}

/** Links between the accounts screens. */
export function AccountsNav() {
  const { t, can } = useSession();
  const a = t.m.acc;
  return (
    <SubNav label={a.nav} links={[
      { href: "/expenses", label: a.tabs.expenses, show: can("finance.expense.read") },
      { href: "/bank", label: a.tabs.bank, show: can("finance.bank.read") },
      { href: "/accounts", label: a.tabs.accounts, show: can("finance.ledger.read") },
      { href: "/profit-loss", label: a.tabs.pl, show: can("finance.ledger.read") },
      { href: "/vat", label: a.tabs.vat, show: can("finance.vat.read") },
      { href: "/payroll", label: a.tabs.payroll, show: can("finance.payroll.read") },
    ]} />
  );
}

/** A small figure card for the top of a page. */
export function Stat({ label, value, hint }: { label: string; value: string; hint?: string }) {
  return (
    <div className="rounded-2xl border border-[#efeef6] bg-white p-4">
      <div className="text-xs text-[#6b6985]">{label}</div>
      <div className="mt-1 text-lg font-semibold tabular-nums text-[#1f1d3a]">{value}</div>
      {hint && <div className="mt-0.5 text-xs text-[#8a88a6]">{hint}</div>}
    </div>
  );
}
