export interface PublicJob {
  id: string;
  slug: string;
  title: string;
  department: string;
  location: string;
  contractType: 'CDI' | 'CDD' | 'STAGE' | 'ALTERNANCE';
  workMode: 'onsite' | 'hybrid' | 'remote';
  publishedAt: string | null;
  description?: string;
  requirements?: string;
}

export const CONTRACT_LABEL = { CDI: 'CDI', CDD: 'CDD', STAGE: 'Stage', ALTERNANCE: 'Alternance' } as const;
export const MODE_LABEL = { onsite: 'Sur site', hybrid: 'Hybride', remote: 'Télétravail' } as const;

/** Server-side only: the gateway is reached over the internal network. */
const GATEWAY = process.env.GATEWAY_INTERNAL_URL ?? 'http://localhost:3000';

export async function listJobs(params: { q?: string; contract?: string }): Promise<{ items: PublicJob[]; total: number }> {
  const qs = new URLSearchParams({ size: '50' });
  if (params.q) qs.set('q', params.q.slice(0, 100));
  if (params.contract && params.contract in CONTRACT_LABEL) qs.set('contract', params.contract);
  const res = await fetch(`${GATEWAY}/api/public/jobs?${qs}`, { next: { revalidate: 60 } });
  if (!res.ok) throw new Error(`Job board unavailable (${res.status})`);
  return res.json();
}

export async function getJob(slug: string): Promise<PublicJob | null> {
  if (!/^[a-z0-9-]{1,160}$/.test(slug)) return null;
  const res = await fetch(`${GATEWAY}/api/public/jobs/${slug}`, { next: { revalidate: 60 } });
  if (res.status === 404) return null;
  if (!res.ok) throw new Error(`Job board unavailable (${res.status})`);
  return res.json();
}

export function publishedSince(iso: string | null, now = Date.now()): string {
  if (!iso) return '';
  const days = Math.floor((now - Date.parse(iso)) / 86_400_000);
  if (days <= 0) return "Publiée aujourd'hui";
  if (days === 1) return 'Publiée hier';
  return `Publiée il y a ${days} jours`;
}
