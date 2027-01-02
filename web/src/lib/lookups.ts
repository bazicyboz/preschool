"use client";

import { useEffect, useState } from "react";
import { api } from "@/lib/api";

export type ClassSection = { id: string; name: string; school_id: string; academic_year_id: string; program_id: string; capacity: number; room: string | null; session_type: string | null; is_active: boolean; program?: { id: string; code: string; name_en: string; name_ar: string | null }; teachers?: { staff_id: string; role: string; staff?: { id: string; first_name_en: string; last_name_en: string | null } }[] };
export type Program = { id: string; code: string; name_en: string; name_ar: string | null; is_active?: boolean; sequence?: number };
export const programsPath = "/programs";
/** Programs from Classes > Programs that can be picked: the ones turned on, plus any already chosen so an edit keeps it. */
export const pickablePrograms = <P extends Program>(all: P[], ...keep: (string | null | undefined)[]) => all.filter((p) => p.is_active !== false || keep.includes(p.id));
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
