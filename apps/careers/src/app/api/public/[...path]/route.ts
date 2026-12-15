import type { NextRequest } from 'next/server';

/**
 * Same-origin proxy: the candidate's browser posts to /api/public/* on this site,
 * and the request is forwarded to the gateway.
 *
 * Why a route handler and not a `rewrites()` entry in next.config.ts:
 * with `output: 'standalone'`, rewrites are frozen at build time, so the
 * gateway address in the Docker image would be whatever was set during the
 * build (localhost). Here GATEWAY_INTERNAL_URL is read at runtime, so the same
 * image works with Docker Compose, Kubernetes, or a local dev server.
 */
export const dynamic = 'force-dynamic';

const FORWARDED_REQUEST_HEADERS = ['content-type', 'accept', 'accept-language', 'user-agent'];
const FORWARDED_RESPONSE_HEADERS = ['content-type', 'retry-after', 'x-request-id', 'cache-control'];

type Context = { params: Promise<{ path: string[] }> };

async function proxy(request: NextRequest, { params }: Context): Promise<Response> {
  const { path } = await params;
  // Never let "." or ".." segments climb out of /api/public.
  if (path.some((segment) => segment === '.' || segment === '..' || segment === '')) {
    return new Response(null, { status: 404 });
  }
  const gateway = process.env.GATEWAY_INTERNAL_URL ?? 'http://localhost:3000';
  const target = new URL(`/api/public/${path.map(encodeURIComponent).join('/')}`, gateway);
  target.search = request.nextUrl.search;

  const headers = new Headers();
  for (const name of FORWARDED_REQUEST_HEADERS) {
    const value = request.headers.get(name);
    if (value) headers.set(name, value);
  }

  let upstream: Response;
  try {
    upstream = await fetch(target, {
      method: request.method,
      headers,
      body: request.method === 'GET' || request.method === 'HEAD' ? undefined : request.body,
      // Required by Node's fetch to stream a request body (the CV upload).
      duplex: 'half',
      redirect: 'manual',
      cache: 'no-store',
    } as RequestInit & { duplex: 'half' });
  } catch {
    return Response.json(
      { type: 'about:blank', title: 'Service momentanément indisponible', status: 502 },
      { status: 502, headers: { 'content-type': 'application/problem+json' } },
    );
  }

  const responseHeaders = new Headers();
  for (const name of FORWARDED_RESPONSE_HEADERS) {
    const value = upstream.headers.get(name);
    if (value) responseHeaders.set(name, value);
  }
  return new Response(upstream.body, { status: upstream.status, headers: responseHeaders });
}

export { proxy as GET, proxy as POST };
