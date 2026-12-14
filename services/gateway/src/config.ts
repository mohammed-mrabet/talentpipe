import { createHash } from 'node:crypto';

/**
 * Typed configuration, read once from the environment and validated at startup.
 * In production the process refuses to start with missing or weak settings
 * rather than running with insecure defaults.
 */
export interface GatewayConfig {
  env: 'development' | 'test' | 'production';
  port: number;
  /** Origins allowed by CORS (back-office and careers site). */
  corsOrigins: string[];
  db: { type: 'postgres' | 'better-sqlite3'; url: string };
  jwt: {
    issuer: string;
    audience: string;
    accessTtlSeconds: number;
    refreshTtlSeconds: number;
    /** PKCS#8 PEM private key. Generated in memory when absent outside production. */
    privateKeyPem?: string;
    keyId: string;
  };
  coreApiUrl: string;
  /** Account lockout after N failed logins, for lockMinutes. */
  lockout: { maxFailures: number; lockMinutes: number };
  seedAdmin?: { email: string; password: string };
  /** Machine clients: clientId -> SHA-256 of the secret (the secret itself is never kept). */
  serviceClients: Record<string, { secretSha256: string; roles: ('SERVICE_MATCHING')[] }>;
  maxBodyBytes: number;
}

const DURATION = /^(\d+)([smhd])$/;

export function parseDuration(value: string): number {
  const m = DURATION.exec(value.trim());
  if (!m) throw new Error(`Invalid duration "${value}" (expected e.g. 15m, 7d)`);
  const n = Number(m[1]);
  const unit = { s: 1, m: 60, h: 3600, d: 86400 }[m[2] as 's' | 'm' | 'h' | 'd'];
  return n * unit;
}

export function loadConfig(env: NodeJS.ProcessEnv = process.env): GatewayConfig {
  const mode = (env.NODE_ENV ?? 'development') as GatewayConfig['env'];
  if (!['development', 'test', 'production'].includes(mode)) {
    throw new Error(`NODE_ENV must be development, test or production (got "${mode}")`);
  }

  const cfg: GatewayConfig = {
    env: mode,
    port: Number(env.PORT ?? 3000),
    corsOrigins: (env.CORS_ORIGINS ?? 'http://localhost:5173,http://localhost:3001')
      .split(',')
      .map((o) => o.trim())
      .filter(Boolean),
    db: env.DATABASE_URL
      ? { type: 'postgres', url: env.DATABASE_URL }
      : { type: 'better-sqlite3', url: env.SQLITE_PATH ?? ':memory:' },
    jwt: {
      issuer: env.JWT_ISSUER ?? 'talentpipe-gateway',
      audience: env.JWT_AUDIENCE ?? 'talentpipe',
      accessTtlSeconds: parseDuration(env.JWT_ACCESS_TTL ?? '15m'),
      refreshTtlSeconds: parseDuration(env.JWT_REFRESH_TTL ?? '7d'),
      privateKeyPem: env.JWT_PRIVATE_KEY?.replace(/\\n/g, '\n'),
      keyId: env.JWT_KEY_ID ?? 'talentpipe-1',
    },
    coreApiUrl: (env.CORE_API_URL ?? 'http://localhost:8000').replace(/\/$/, ''),
    lockout: {
      maxFailures: Number(env.LOCKOUT_MAX_FAILURES ?? 5),
      lockMinutes: Number(env.LOCKOUT_MINUTES ?? 15),
    },
    seedAdmin:
      env.SEED_ADMIN_EMAIL && env.SEED_ADMIN_PASSWORD
        ? { email: env.SEED_ADMIN_EMAIL, password: env.SEED_ADMIN_PASSWORD }
        : undefined,
    maxBodyBytes: Number(env.MAX_BODY_BYTES ?? 6 * 1024 * 1024),
    serviceClients: env.MATCHING_CLIENT_SECRET
      ? { matching: { secretSha256: createHash('sha256').update(env.MATCHING_CLIENT_SECRET).digest('hex'), roles: ['SERVICE_MATCHING'] } }
      : {},
  };
  if (env.MATCHING_CLIENT_SECRET !== undefined && env.MATCHING_CLIENT_SECRET.length < 32) {
    throw new Error('MATCHING_CLIENT_SECRET must be at least 32 characters');
  }

  if (cfg.env === 'production') {
    const problems: string[] = [];
    if (!cfg.jwt.privateKeyPem) problems.push('JWT_PRIVATE_KEY is required');
    if (cfg.db.type !== 'postgres') problems.push('DATABASE_URL (PostgreSQL) is required');
    if (cfg.corsOrigins.some((o) => o === '*')) problems.push('CORS_ORIGINS must not contain "*"');
    if (cfg.seedAdmin && cfg.seedAdmin.password.length < 12) {
      problems.push('SEED_ADMIN_PASSWORD must be at least 12 characters');
    }
    if (problems.length) throw new Error(`Invalid production configuration: ${problems.join('; ')}`);
  }
  if (cfg.jwt.accessTtlSeconds > 3600) {
    throw new Error('JWT_ACCESS_TTL must not exceed 1h: access tokens cannot be revoked');
  }
  return cfg;
}

export const GATEWAY_CONFIG = Symbol('GATEWAY_CONFIG');
