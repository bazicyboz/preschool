export type Me = {
  user: { id: string; first_name: string; last_name: string | null; email: string; preferred_locale: "en" | "ar"; must_change_password?: boolean };
  tenant: { id: string; name: string; slug: string } | null;
  schools: { id: string; code: string; name_en: string; name_ar: string | null }[];
  permissions: string[];
};

export type Stage = { id: string; key: string; name_en: string; name_ar: string | null; color: string | null; sequence: number; is_won: boolean; is_lost: boolean };
export type Source = { id: string; key: string; name_en: string; name_ar: string | null };

export type LeadChild = { id: string; first_name: string; last_name: string | null; date_of_birth: string | null; gender: string | null };

export type Activity = {
  id: string;
  type: string;
  subject: string | null;
  body: string | null;
  outcome: string | null;
  occurred_at: string;
};

export type Lead = {
  id: string;
  lead_no: string;
  parent_first_name: string;
  parent_last_name: string | null;
  email: string | null;
  phone: string | null;
  status: string;
  stage_id: string;
  stage?: Stage;
  source?: Source | null;
  assigned_to?: { id: string; first_name: string; last_name: string | null } | null;
  next_follow_up_at: string | null;
  last_contacted_at: string | null;
  lost_reason: string | null;
  notes: string | null;
  created_at: string;
  children?: LeadChild[];
  activities?: Activity[];
};
