/**
 * Client for the Laravel API. The access token lives in memory only; the
 * refresh token is an httpOnly cookie the browser sends to /auth/refresh.
 * A 401 triggers one silent refresh and a retry.
 */
export const API_URL = process.env.NEXT_PUBLIC_API_URL ?? "http://localhost:8000/api/v1";

let accessToken: string | null = null;
let refreshing: Promise<boolean> | null = null;
let locale = "en";

export function setApiLocale(value: string) {
  locale = value;
}

export function hasAccessToken() {
  return accessToken !== null;
}

export class ApiError extends Error {
  constructor(
    public status: number,
    message: string,
    public errors: Record<string, string[]> = {},
    public code?: string,
  ) {
    super(message);
  }
}

async function send(path: string, init: RequestInit = {}): Promise<Response> {
  const headers = new Headers(init.headers);
  headers.set("Accept", "application/json");
  headers.set("Accept-Language", locale);
  if (init.body && !(init.body instanceof FormData) && !headers.has("Content-Type")) headers.set("Content-Type", "application/json");
  if (accessToken) headers.set("Authorization", `Bearer ${accessToken}`);

  return fetch(`${API_URL}${path}`, { ...init, headers, credentials: "include" });
}

export async function refreshSession(): Promise<boolean> {
  refreshing ??= (async () => {
    try {
      const response = await send("/auth/refresh", { method: "POST" });
      if (!response.ok) {
        accessToken = null;
        return false;
      }
      accessToken = (await response.json()).access_token;
      return true;
    } catch {
      return false;
    } finally {
      setTimeout(() => (refreshing = null), 0);
    }
  })();

  return refreshing;
}

export async function api<T = unknown>(path: string, init: RequestInit = {}): Promise<T> {
  let response = await send(path, init);

  if (response.status === 401 && !path.startsWith("/auth/") && (await refreshSession())) {
    response = await send(path, init);
  }

  if (response.status === 204) return undefined as T;

  const body = await response.json().catch(() => ({}));
  if (!response.ok) {
    throw new ApiError(response.status, body.message ?? response.statusText, body.errors ?? {}, body.code);
  }

  return body as T;
}

/** Downloads a file from the API (with the sign-in token) and saves it in the browser. */
export async function download(path: string, fallbackName: string) {
  let response = await send(path);
  if (response.status === 401 && (await refreshSession())) response = await send(path);
  if (!response.ok) {
    const body = await response.json().catch(() => ({}));
    throw new ApiError(response.status, body.message ?? response.statusText);
  }
  const name = /filename="?([^";]+)"?/.exec(response.headers.get("Content-Disposition") ?? "")?.[1] ?? fallbackName;
  const url = URL.createObjectURL(await response.blob());
  const link = document.createElement("a");
  link.href = url;
  link.download = name;
  link.click();
  setTimeout(() => URL.revokeObjectURL(url), 1000);
}

export async function login(email: string, password: string, tenant?: string) {
  const body = await api<{ access_token: string }>("/auth/login", {
    method: "POST",
    body: JSON.stringify({ email, password, ...(tenant ? { tenant } : {}) }),
  });
  accessToken = body.access_token;
}

/** Accepts an emailed invite: sets the first password and signs the user in. */
export async function acceptInvite(token: string, password: string, confirmation: string) {
  const body = await api<{ access_token: string }>("/auth/invite/accept", {
    method: "POST",
    body: JSON.stringify({ token, password, password_confirmation: confirmation }),
  });
  accessToken = body.access_token;
}

export async function logout() {
  await api("/auth/logout", { method: "POST" }).catch(() => undefined);
  accessToken = null;
}

export type Paginated<T> = {
  data: T[];
  meta: { current_page: number; last_page: number; total: number; per_page: number };
};

/** Opens a printable page from the API (invoice, receipt) in a new tab, with the sign-in token. */
/** A file from the API (such as a photo) that needs the signed-in session. */
export async function fetchBlob(path: string): Promise<Blob> {
  let response = await send(path);
  if (response.status === 401 && (await refreshSession())) response = await send(path);
  if (!response.ok) throw new ApiError(response.status, response.statusText);
  return response.blob();
}

export async function openPage(path: string) {
  const tab = window.open("", "_blank");
  let response = await send(path);
  if (response.status === 401 && (await refreshSession())) response = await send(path);
  if (!response.ok) {
    tab?.close();
    const body = await response.json().catch(() => ({}));
    throw new ApiError(response.status, body.message ?? response.statusText);
  }
  const url = URL.createObjectURL(new Blob([await response.text()], { type: "text/html" }));
  if (tab) tab.location.href = url;
  else window.location.href = url;
  setTimeout(() => URL.revokeObjectURL(url), 60000);
}
