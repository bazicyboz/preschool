import type { Tone } from "@/components/kit";

/** Shapes the module screens read from the API. */
export type Application = {
  id: string;
  application_no: string;
  school_id: string;
  academic_year_id: string;
  program_id: string | null;
  lead_id: string | null;
  family_id: string | null;
  student_id: string | null;
  child_first_name_en: string | null;
  child_last_name_en: string | null;
  child_first_name_ar: string | null;
  child_last_name_ar: string | null;
  date_of_birth: string | null;
  gender: string | null;
  nationality: string | null;
  preferred_start_date: string | null;
  status: string;
  submitted_at: string | null;
  decision_at: string | null;
  offer_expires_at: string | null;
  rejection_reason: string | null;
  created_at: string;
  program?: { id: string; code: string; name_en: string; name_ar: string | null } | null;
  school?: { id: string; code: string; name_en: string; name_ar?: string | null } | null;
  assigned_to?: { id: string; first_name: string; last_name: string | null } | null;
  status_history?: { id: string; from_status: string | null; to_status: string; note: string | null; created_at: string }[];
  assessments?: { id: string; scheduled_at: string; result: string; notes: string | null }[];
};

export const APPLICATION_TONE: Record<string, Tone> = {
  DRAFT: "grey", SUBMITTED: "blue", UNDER_REVIEW: "purple", ASSESSMENT_SCHEDULED: "purple", OFFERED: "green", ACCEPTED: "green",
  WAITLISTED: "orange", REJECTED: "red", WITHDRAWN: "grey", ENROLLED: "green",
};


export type GuardianLite = { id: string; first_name_en: string; last_name_en: string | null; first_name_ar: string | null; last_name_ar: string | null; phone: string | null; email: string | null; preferred_locale?: string | null; user_id?: string | null };
export type Student = {
  id: string;
  school_id: string;
  family_id: string;
  student_no: string;
  first_name_en: string;
  middle_name_en: string | null;
  last_name_en: string | null;
  first_name_ar: string | null;
  last_name_ar: string | null;
  preferred_name: string | null;
  date_of_birth: string;
  gender: "MALE" | "FEMALE";
  nationality: string | null;
  religion: string | null;
  home_language: string | null;
  admission_date: string;
  status: string;
  left_date: string | null;
  family?: { id: string; family_no: string; name: string } | null;
  active_enrollment?: { id: string; class_section_id: string; start_date: string; class_section?: { id: string; name: string; program_id: string; school_id?: string } } | null;
  guardians?: { id: string; guardian_id: string; relation: string; is_primary: boolean; is_billing_contact: boolean; can_pickup: boolean; has_custody: boolean; receives_notices: boolean; guardian?: GuardianLite }[];
  emergency_contacts?: { id: string; name: string; relation: string; phone: string; alt_phone: string | null; can_pickup: boolean; priority: number | null }[];
  allergies?: { id: string; allergen: string; reaction: string | null; severity: string; action_plan: string | null }[];
  status_changes?: { id: string; type: string; effective_date: string; reason: string | null; destination_school: string | null; created_at: string }[];
};
export const STUDENT_TONE: Record<string, Tone> = { ACTIVE: "green", ON_HOLD: "orange", TRANSFERRED: "blue", WITHDRAWN: "grey", GRADUATED: "purple" };
export type Family = {
  id: string;
  family_no: string;
  name: string;
  address_line: string | null;
  area: string | null;
  city: string | null;
  emirate: string | null;
  students_count?: number;
  guardians?: GuardianLite[];
  students?: { id: string; student_no: string; first_name_en: string; last_name_en: string | null; status: string; school_id: string }[];
};
export type DocumentRow = { id: string; category: string; file_name: string; mime_type: string; size_bytes: number; expires_on: string | null; created_at: string };
