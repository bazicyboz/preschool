"use client";

import { useEffect, useState } from "react";
import { api } from "@/lib/api";

export type ClassSection = { id: string; name: string; school_id: string; academic_year_id: string; program_id: string; capacity: number; room: string | null; session_type: string | null; is_active: boolean; program?: { id: string; code: string; name_en: string; name_ar: string | null }; teachers?: { staff_id: string; role: string; staff?: { id: string; first_name_en: string; last_name_en: string | null } }[] };
export type Program = { id: string; code: string; name_en: string; name_ar: string | null };
export type Year = { id: string; name: string; is_current: boolean; start_date: string; end_date: string };

const cache = new Map<string, Promise<unknown>>();

/** Small reference lists (classes, programs, years), fetched once per page load. */
export function useLookup<T>(path: string | null): T[] {
  const [rows, setRows] = useState<T[]>([]);
  useEffect(() => {
    if (!path) return;
    if (!cache.has(path)) cache.set(path, api<{ data: T[] }>(path).then((r) => r.data).catch(() => { cache.delete(path); return []; }));
    let live = true;
    (cache.get(path) as Promise<T[]>).then((data) => live && setRows(data));
    return () => { live = false; };
  }, [path]);
  return rows;
}

export const classesPath = "/class-sections?per_page=100&filter[is_active]=1&sort=name";
