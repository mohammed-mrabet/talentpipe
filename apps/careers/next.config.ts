import type { NextConfig } from 'next';

const securityHeaders = [
  { key: 'X-Content-Type-Options', value: 'nosniff' },
  { key: 'X-Frame-Options', value: 'DENY' },
  { key: 'Referrer-Policy', value: 'strict-origin-when-cross-origin' },
  { key: 'Permissions-Policy', value: 'camera=(), microphone=(), geolocation=()' },
  { key: 'Strict-Transport-Security', value: 'max-age=31536000; includeSubDomains' },
];

const config: NextConfig = {
  output: 'standalone',
  poweredByHeader: false,
  // The candidate's browser posts to the same origin; src/app/api/public/[...path]/route.ts
  // forwards to the gateway (read at runtime, unlike rewrites, which a standalone build freezes).
  async headers() {
    return [{ source: '/:path*', headers: securityHeaders }];
  },
};

export default config;
