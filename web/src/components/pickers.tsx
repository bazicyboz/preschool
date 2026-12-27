"use client";

import { useEffect, useState } from "react";
import { field, Label } from "@/components/kit";
import { api, type Paginated } from "@/lib/api";

type Row = { id: string };

/** A search box with a short list of matches to pick one from (a family, a child). */
export function Picker<T extends Row>({ label, placeholder, path, value, onPick, render }: {
  label: string;
  placeholder: string;
  path: string;
  value: string;
  onPick: (row: T) => void;
  render: (row: T) => React.ReactNode;
}) {
  const [query, setQuery] = useState("");
  const [rows, setRows] = useState<T[]>([]);

  useEffect(() => {
    const timer = setTimeout(() => {
      api<Paginated<T>>(`${path}${path.includes("?") ? "&" : "?"}per_page=8&search=${encodeURIComponent(query)}`).then((r) => setRows(r.data)).catch(() => setRows([]));
    }, 250);
    return () => clearTimeout(timer);
  }, [path, query]);

  return (
    <div className="flex flex-col gap-1.5">
      <Label text={label}>
        <input type="search" placeholder={placeholder} value={query} onChange={(e) => setQuery(e.target.value)} className={`${field} w-full`} />
      </Label>
      {rows.map((row) => (
        <label key={row.id} className={`flex items-center gap-2 rounded-[10px] px-2.5 py-2 text-[13px] ${value === row.id ? "bg-[#f1effe]" : "bg-white"}`}>
          <input type="radio" checked={value === row.id} onChange={() => onPick(row)} className="accent-[#6c5ce7]" />
          <span className="flex flex-1 items-center gap-2">{render(row)}</span>
        </label>
      ))}
    </div>
  );
}

/** Fills {name} placeholders in a sentence. */
export function fill(text: string, values: Record<string, string | number>) {
  return text.replace(/\{(\w+)\}/g, (_, k) => String(values[k] ?? ""));
}
