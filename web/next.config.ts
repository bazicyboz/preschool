import type { NextConfig } from "next";

/**
 * `STATIC_EXPORT=1 npm run build` writes plain HTML, CSS and JS to `out/`
 * for PHP-only hosting (Hostinger web hosting). The normal build keeps the
 * Next.js server features for Node hosting.
 */
const staticExport = process.env.STATIC_EXPORT === "1";

const nextConfig: NextConfig = {
  ...(staticExport ? { output: "export" as const, trailingSlash: true, images: { unoptimized: true } } : { cacheComponents: true, partialPrefetching: true }),
  turbopack: {
    rules: {
      "*.css": {
        loaders: ["@tailwindcss/turbopack"],
        as: "*.css",
      },
    },
  },
};

export default nextConfig;
