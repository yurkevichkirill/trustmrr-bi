import type { NextConfig } from "next";

/**
 * Клиентская часть — SPA на статическом экспорте Next.js.
 * В production собирается каталог `out/` (раздаётся nginx, который проксирует /api на backend).
 * В dev-режиме вместо nginx запросы /api/* проксируются на backend через rewrites
 * (rewrites несовместимы с output: 'export', поэтому подключаются только в dev).
 */
const isProd = process.env.NODE_ENV === "production";
const backendUrl = process.env.BACKEND_URL ?? "http://localhost:8080";

const nextConfig: NextConfig = {
  reactStrictMode: true,
  ...(isProd
    ? { output: "export" as const, images: { unoptimized: true } }
    : {
        async rewrites() {
          return [
            { source: "/api/:path*", destination: `${backendUrl}/api/:path*` },
            { source: "/health", destination: `${backendUrl}/health` },
          ];
        },
      }),
};

export default nextConfig;
