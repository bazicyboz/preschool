// Serves the static export (out/) with a sample API, so screens can be
// photographed without a real backend. For design previews only.
import { createServer } from "node:http";
import { readFile, stat } from "node:fs/promises";
import { extname, join, normalize } from "node:path";
import { roles } from "./roles.mjs";
import * as people from "./users.mjs";
import { batch1 } from "./batch1.mjs";
import { batch2 } from "./batch2.mjs";
import { batch3 } from "./batch3.mjs";
import { batch4 } from "./batch4.mjs";
import { batch5 } from "./batch5.mjs";
import { batch6 } from "./batch6.mjs";
import { batch7 } from "./batch7.mjs";
import { batch8 } from "./batch8.mjs";
import { batch9 } from "./batch9.mjs";

const root = new URL("../../out/", import.meta.url).pathname;
const types = { ".html": "text/html; charset=utf-8", ".js": "text/javascript", ".css": "text/css", ".ico": "image/x-icon", ".txt": "text/plain", ".svg": "image/svg+xml", ".woff2": "font/woff2" };
const days = [...Array(14)].map((_, i) => new Date(Date.now() - (13 - i) * 864e5).toISOString().slice(0, 10));

const boards = roles(days);
let current = "admin";

const api = () => ({
  "POST /auth/refresh": { access_token: "preview" },
  "GET /me": { data: boards[current].me },
  "GET /dashboard": { data: boards[current].dashboard },
  "GET /exports": { data: [] },
  "GET /users": people.users,
  "GET /roles": { data: people.roles },
  "GET /permissions": { data: people.permissions },
  ...batch1,
  ...batch2,
  ...batch3,
  ...batch4,
  ...batch5,
  ...batch6,
  ...batch7,
  ...batch8,
  ...batch9,
  "GET /notifications": { data: [], unread: 3 },
});

createServer(async (req, res) => {
  const url = new URL(req.url, "http://localhost");
  if (url.pathname.startsWith("/__role/")) {
    current = boards[url.pathname.slice(8)] ? url.pathname.slice(8) : "admin";
    return res.writeHead(204).end();
  }
  if (url.pathname.startsWith("/api/v1/")) {
    const body = api()[`${req.method} ${url.pathname.slice(7)}`] ?? { data: [] };
    res.writeHead(200, { "Content-Type": "application/json" });
    return res.end(JSON.stringify(body));
  }
  let path = normalize(join(root, decodeURIComponent(url.pathname)));
  if (!path.startsWith(root)) return res.writeHead(403).end();
  try {
    if ((await stat(path)).isDirectory()) path = join(path, "index.html");
    res.writeHead(200, { "Content-Type": types[extname(path)] ?? "application/octet-stream" });
    res.end(await readFile(path));
  } catch {
    res.writeHead(404).end("Not found");
  }
}).listen(4173, () => console.log("Preview on http://localhost:4173"));
