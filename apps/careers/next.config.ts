import type { NextConfig } from 'next';

const GATEWAY = process.env.GATEWAY_INTERNAL_URL ?? 'http://localhost:3000';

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
  // The candidate's browser posts to the same origin; Next.js forwards to the gateway.
  async rewrites() {
    return [{ source: '/api/public/:path*', destination: `${GATEWAY}/api/public/:path*` }];
  },
  async headers() {
    return [{ source: '/:path*', headers: securityHeaders }];
  },
};

export default config;
