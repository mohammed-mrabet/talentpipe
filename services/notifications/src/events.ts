/**
 * Domain events published by the core API (Symfony Messenger) on the
 * `talentpipe.events` topic exchange. The contract is documented in docs/EVENTS.md;
 * every message is validated here before use: a malformed event is rejected to
 * the dead-letter queue instead of crashing the consumer.
 */
export const STAGES = ['applied', 'screening', 'interview', 'offer', 'hired', 'rejected'] as const;
export type Stage = (typeof STAGES)[number];

interface Envelope<T extends string, P> {
  eventId: string;
  type: T;
  version: 1;
  occurredAt: string;
  payload: P;
}

interface ApplicationRef {
  applicationId: string;
  jobId: string;
  jobTitle: string;
  candidateName: string;
  candidateEmail: string;
  hiringManagerId: string | null;
}

export type ApplicationSubmitted = Envelope<'application.submitted', ApplicationRef>;
export type StageChanged = Envelope<
  'application.stage_changed',
  ApplicationRef & { from: Stage; to: Stage; changedBy: string }
>;
export type InterviewScheduled = Envelope<
  'interview.scheduled',
  ApplicationRef & { interviewId: string; scheduledAt: string; durationMinutes: number; location: string }
>;
export type DomainEvent = ApplicationSubmitted | StageChanged | InterviewScheduled;

export class InvalidEventError extends Error {}

const UUID = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;
const EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

function str(obj: Record<string, unknown>, key: string, max = 300): string {
  const v = obj[key];
  if (typeof v !== 'string' || v.length === 0 || v.length > max) {
    throw new InvalidEventError(`payload.${key} must be a non-empty string (max ${max})`);
  }
  return v;
}

function stage(obj: Record<string, unknown>, key: string): Stage {
  const v = obj[key];
  if (!STAGES.includes(v as Stage)) throw new InvalidEventError(`payload.${key} is not a known stage`);
  return v as Stage;
}

function isoDate(obj: Record<string, unknown>, key: string): string {
  const v = str(obj, key, 40);
  if (Number.isNaN(Date.parse(v))) throw new InvalidEventError(`payload.${key} must be an ISO-8601 date`);
  return v;
}

/** Parses and validates a raw message body. */
export function parseEvent(raw: Buffer | string): DomainEvent {
  let data: unknown;
  try {
    data = JSON.parse(raw.toString());
  } catch {
    throw new InvalidEventError('Body is not valid JSON');
  }
  if (typeof data !== 'object' || data === null) throw new InvalidEventError('Body must be an object');
  const e = data as Record<string, unknown>;
  if (typeof e.eventId !== 'string' || !UUID.test(e.eventId)) throw new InvalidEventError('eventId must be a UUID');
  if (e.version !== 1) throw new InvalidEventError(`Unsupported event version ${String(e.version)}`);
  if (typeof e.occurredAt !== 'string' || Number.isNaN(Date.parse(e.occurredAt))) {
    throw new InvalidEventError('occurredAt must be an ISO-8601 date');
  }
  if (typeof e.payload !== 'object' || e.payload === null) throw new InvalidEventError('payload must be an object');
  const p = e.payload as Record<string, unknown>;

  const ref: ApplicationRef = {
    applicationId: str(p, 'applicationId', 64),
    jobId: str(p, 'jobId', 64),
    jobTitle: str(p, 'jobTitle', 200),
    candidateName: str(p, 'candidateName', 120),
    candidateEmail: str(p, 'candidateEmail', 254),
    hiringManagerId: p.hiringManagerId == null ? null : str(p, 'hiringManagerId', 64),
  };
  if (!EMAIL.test(ref.candidateEmail)) throw new InvalidEventError('payload.candidateEmail is not an e-mail');
  const base = { eventId: e.eventId, version: 1 as const, occurredAt: e.occurredAt };

  switch (e.type) {
    case 'application.submitted':
      return { ...base, type: e.type, payload: ref };
    case 'application.stage_changed':
      return {
        ...base,
        type: e.type,
        payload: { ...ref, from: stage(p, 'from'), to: stage(p, 'to'), changedBy: str(p, 'changedBy', 64) },
      };
    case 'interview.scheduled': {
      const durationMinutes = p.durationMinutes;
      if (typeof durationMinutes !== 'number' || !Number.isInteger(durationMinutes) || durationMinutes <= 0 || durationMinutes > 480) {
        throw new InvalidEventError('payload.durationMinutes must be an integer between 1 and 480');
      }
      return {
        ...base,
        type: e.type,
        payload: {
          ...ref,
          interviewId: str(p, 'interviewId', 64),
          scheduledAt: isoDate(p, 'scheduledAt'),
          durationMinutes,
          location: str(p, 'location', 200),
        },
      };
    }
    default:
      throw new InvalidEventError(`Unknown event type ${String(e.type)}`);
  }
}
