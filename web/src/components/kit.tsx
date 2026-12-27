"use client";

/**
 * Shared building blocks for the module screens, in the light style: page
 * headers, filter chips, tables, status pills, side panels and form fields.
 */
import Link from "next/link";
import { useCallback } from "react";
import { Plus, Search, X } from "lucide-react";
import { useSession } from "@/components/AppProviders";
import { ApiError } from "@/lib/api";

export const field = "h-10 w-full rounded-[10px] border border-[#e4e3ee] bg-white px-3 text-sm text-[#1f1d3a] outline-none focus:border-brand";
export const textarea = "min-h-20 w-full rounded-[10px] border border-[#e4e3ee] bg-white px-3 py-2 text-sm text-[#1f1d3a] outline-none focus:border-brand";
export const primary = "inline-flex h-10 items-center justify-center gap-1.5 rounded-xl bg-brand px-4 text-sm font-semibold text-white hover:brightness-110 disabled:opacity-60";
export const secondary = "inline-flex h-10 items-center justify-center gap-1.5 rounded-xl bg-[#f1effe] px-4 text-sm font-semibold text-brand hover:bg-[#e7e3fd] disabled:opacity-60";
export const quiet = "inline-flex h-10 items-center justify-center rounded-xl px-3 text-sm text-[#6b6985] hover:bg-slate-50";

export const TONES = {
  green: { bg: "#e8f7f4", fg: "#177a70" },
  blue: { bg: "#eaf2fe", fg: "#1f5fc0" },
  purple: { bg: "#f1effe", fg: "#5a4bd6" },
  orange: { bg: "#fff3ec", fg: "#c85a26" },
  red: { bg: "#fdecef", fg: "#c0264a" },
  grey: { bg: "#f4f4f9", fg: "#5d5b78" },
} as const;
export type Tone = keyof typeof TONES;

export function Pill({ label, tone = "grey" }: { label: string; tone?: Tone }) {
  const c = TONES[tone];
  return (
    <span className="inline-flex items-center gap-1.5 whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-semibold" style={{ background: c.bg, color: c.fg }}>
      <span aria-hidden className="size-1.5 rounded-full" style={{ background: c.fg }} />
      {label}
    </span>
  );
}

export function PageHeader({ title, lead, action, back }: { title: string; lead?: string; action?: React.ReactNode; back?: { href: string; label: string } }) {
  const { locale } = useSession();
  return (
    <div className="mb-5 flex flex-wrap items-end gap-4">
      <div className="min-w-60 flex-1">
        {back && (
          <Link href={`/${locale}${back.href}`} className="mb-1 inline-block text-sm text-brand hover:underline">
            <span aria-hidden className="inline-block rtl:-scale-x-100">←</span> {back.label}
          </Link>
        )}
        <h1 className="text-[26px] font-semibold leading-tight"><bdi>{title}</bdi></h1>
        {lead && <p className="mt-1.5 text-sm text-[#6b6985]">{lead}</p>}
      </div>
      {action}
    </div>
  );
}

export function AddButton({ label, onClick, href }: { label: string; onClick?: () => void; href?: string }) {
  const { locale } = useSession();
  const body = (
    <>
      <Plus className="size-4" aria-hidden />
      {label}
    </>
  );
  return href ? <Link href={`/${locale}${href}`} className={primary}>{body}</Link> : <button type="button" onClick={onClick} className={primary}>{body}</button>;
}

export function SearchBox({ value, onChange, placeholder }: { value: string; onChange: (v: string) => void; placeholder: string }) {
  return (
    <label className="flex h-[42px] min-w-0 flex-[1_1_240px] items-center gap-2 rounded-xl bg-[#f4f4f9] px-3.5 text-sm text-[#8a88a6]">
      <Search className="size-4" aria-hidden />
      <span className="sr-only">{placeholder}</span>
      <input type="search" value={value} onChange={(e) => onChange(e.target.value)} placeholder={placeholder} className="min-w-0 flex-1 bg-transparent text-[#1f1d3a] outline-none" />
    </label>
  );
}

/** A row of choice chips; the empty value means "all". */
export function Chips({ options, value, onChange }: { options: { value: string; label: string }[]; value: string; onChange: (v: string) => void }) {
  return (
    <div className="flex flex-wrap gap-2">
      {options.map((o) => (
        <button
          key={o.value || "all"}
          type="button"
          aria-pressed={value === o.value}
          onClick={() => onChange(o.value)}
          className={`h-[32px] rounded-full px-3 text-[13px] font-semibold ${value === o.value ? "bg-brand text-white" : "bg-[#f4f4f9] text-[#4b4966] hover:bg-[#ecebf5]"}`}
        >
          {o.label}
        </button>
      ))}
    </div>
  );
}

export function Tabs<T extends string>({ tabs, value, onChange }: { tabs: { value: T; label: string }[]; value: T; onChange: (v: T) => void }) {
  return (
    <div role="tablist" className="mb-5 flex gap-1.5 overflow-x-auto border-b border-[#f0eff6]">
      {tabs.map((tab) => (
        <button
          key={tab.value}
          type="button"
          role="tab"
          aria-selected={value === tab.value}
          onClick={() => onChange(tab.value)}
          className={`-mb-px whitespace-nowrap border-b-2 px-3.5 py-2.5 text-sm font-semibold ${value === tab.value ? "border-brand text-[#1f1d3a]" : "border-transparent text-[#8a88a6]"}`}
        >
          {tab.label}
        </button>
      ))}
    </div>
  );
}

export type Column<T> = { label: string; cell: (row: T) => React.ReactNode; className?: string };

export function Table<T>({ rows, columns, rowKey, empty, loading, onRow, minWidth = 720 }: {
  rows: T[] | null;
  columns: Column<T>[];
  rowKey: (row: T) => string;
  empty: string;
  loading?: boolean;
  onRow?: (row: T) => void;
  minWidth?: number;
}) {
  const { t } = useSession();
  return (
    <div className="overflow-x-auto">
      <table className="w-full border-collapse text-sm" style={{ minWidth }}>
        <thead>
          <tr className="text-xs text-[#8a88a6]">
            {columns.map((c, i) => <th key={i} className={`border-b border-[#efeef5] px-2 py-2.5 text-start font-medium ${c.className ?? ""}`}>{c.label}</th>)}
          </tr>
        </thead>
        <tbody>
          {rows?.map((row) => (
            <tr key={rowKey(row)} onClick={onRow ? () => onRow(row) : undefined} className={onRow ? "cursor-pointer hover:bg-[#fbfbfe]" : ""}>
              {columns.map((c, i) => <td key={i} className={`border-b border-[#f3f2f8] px-2 py-3 align-top ${c.className ?? ""}`}>{c.cell(row)}</td>)}
            </tr>
          ))}
        </tbody>
      </table>
      {rows && rows.length === 0 && <p className="mt-4 rounded-[14px] bg-[#f7f6fc] p-4 text-sm text-[#6b6985]">{empty}</p>}
      {(!rows || loading) && <p className="mt-4 text-sm text-[#8a88a6]">{t.loading}</p>}
    </div>
  );
}

export function Pager({ page, last, onPage }: { page: number; last: number; onPage: (p: number) => void }) {
  if (last <= 1) return null;
  return (
    <div className="mt-3 flex items-center justify-end gap-2 text-sm">
      <button type="button" disabled={page <= 1} onClick={() => onPage(page - 1)} className="h-9 rounded-lg px-3 text-brand disabled:opacity-40" aria-label="‹"><span className="inline-block rtl:-scale-x-100">‹</span></button>
      <span className="tabular-nums text-[#6b6985]" dir="ltr">{page} / {last}</span>
      <button type="button" disabled={page >= last} onClick={() => onPage(page + 1)} className="h-9 rounded-lg px-3 text-brand disabled:opacity-40" aria-label="›"><span className="inline-block rtl:-scale-x-100">›</span></button>
    </div>
  );
}

/** The side panel used for adding and editing. */
export function Drawer({ title, onClose, children }: { title: string; onClose: () => void; children: React.ReactNode }) {
  const { t } = useSession();
  return (
    <div className="fixed inset-0 z-40 flex justify-end bg-[#1f1d3a]/20" onClick={onClose}>
      <aside role="dialog" aria-label={title} onClick={(e) => e.stopPropagation()} className="theme-light flex h-full w-full max-w-[460px] flex-col gap-3.5 overflow-y-auto bg-[#fbfbfe] p-6 shadow-2xl">
        <div className="flex items-center gap-2.5">
          <h2 className="flex-1 text-lg font-semibold"><bdi>{title}</bdi></h2>
          <button type="button" onClick={onClose} aria-label={t.cancel} className="flex size-[34px] items-center justify-center rounded-[10px] bg-[#f1effe] text-brand">
            <X className="size-4" aria-hidden />
          </button>
        </div>
        {children}
      </aside>
    </div>
  );
}

export function Label({ text, children, className = "" }: { text: string; children: React.ReactNode; className?: string }) {
  return (
    <label className={`flex flex-col gap-1.5 text-xs text-[#6b6985] ${className}`}>
      {text}
      {children}
    </label>
  );
}

export function Card({ title, action, children, tone }: { title?: string; action?: React.ReactNode; children: React.ReactNode; tone?: Tone }) {
  const c = tone ? TONES[tone] : null;
  return (
    <section className="rounded-2xl border border-[#f0eff6] p-4" style={c ? { background: c.bg, borderColor: c.bg } : undefined}>
      {(title || action) && (
        <div className="mb-3 flex items-center gap-2">
          {title && <h2 className="flex-1 text-[15px] font-semibold" style={c ? { color: c.fg } : undefined}>{title}</h2>}
          {action}
        </div>
      )}
      {children}
    </section>
  );
}

export function Facts({ items }: { items: [string, React.ReactNode][] }) {
  return (
    <dl className="grid grid-cols-1 gap-x-5 gap-y-3 text-sm sm:grid-cols-2">
      {items.filter(([, v]) => v !== null && v !== undefined && v !== "").map(([k, v]) => (
        <div key={k}>
          <dt className="text-xs text-[#8a88a6]">{k}</dt>
          <dd className="mt-0.5"><bdi>{v}</bdi></dd>
        </div>
      ))}
    </dl>
  );
}

export function Notice({ error, message }: { error?: string | null; message?: string | null }) {
  if (error) return <p role="alert" className="rounded-xl bg-red-50 p-3 text-sm text-red-700">{error}</p>;
  if (message) return <p role="status" className="rounded-xl bg-[#f1effe] p-3 text-sm text-[#5a4bd6]">{message}</p>;
  return null;
}

/** The first validation message from an API error, or its message. */
export function errorText(e: unknown, fallback: string): string {
  if (e instanceof ApiError) return Object.values(e.errors)[0]?.[0] ?? e.message;
  return fallback;
}

/** Dates, times, money and names in the reader's language. */
export function useFormat() {
  const { locale } = useSession();
  const tag = locale === "ar" ? "ar-AE-u-nu-latn" : "en-GB";
  const date = useCallback((value?: string | null) => (value ? new Intl.DateTimeFormat(tag, { day: "numeric", month: "short", year: "numeric", timeZone: "Asia/Dubai" }).format(new Date(value.length === 10 ? `${value}T12:00:00+04:00` : value)) : ""), [tag]);
  const dateTime = useCallback((value?: string | null) => (value ? new Intl.DateTimeFormat(tag, { day: "numeric", month: "short", hour: "2-digit", minute: "2-digit", hour12: false, timeZone: "Asia/Dubai" }).format(new Date(value)) : ""), [tag]);
  const time = useCallback((value?: string | null) => (value ? new Intl.DateTimeFormat(tag, { hour: "2-digit", minute: "2-digit", hour12: false, timeZone: "Asia/Dubai" }).format(new Date(value)) : ""), [tag]);
  const money = useCallback((value?: string | number | null, currency = "AED") => `${currency} ${new Intl.NumberFormat(tag, { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(Number(value ?? 0))}`, [tag]);
  const name = useCallback((en?: string | null, ar?: string | null) => (locale === "ar" && ar) || en || ar || "", [locale]);
  const today = new Intl.DateTimeFormat("en-CA", { timeZone: "Asia/Dubai" }).format(new Date());
  return { date, dateTime, time, money, name, today };
}
