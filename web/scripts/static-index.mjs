// Writes out/index.html for the static export: sends "/" to /ar/ or /en/ by
// the browser's language (the Next.js proxy does this on Node hosting).
import { writeFileSync } from "node:fs";

writeFileSync(
  new URL("../out/index.html", import.meta.url),
  `<!doctype html><html><head><meta charset="utf-8"><title>Preschool CRM</title>
<script>location.replace((navigator.language || "").toLowerCase().startsWith("ar") ? "/ar/" : "/en/");</script>
<noscript><meta http-equiv="refresh" content="0; url=/en/"></noscript></head><body></body></html>
`,
);
console.log("Wrote out/index.html");
