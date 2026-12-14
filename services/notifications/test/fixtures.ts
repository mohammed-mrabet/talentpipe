export const IDS = {
  e1: '0b6f7c1e-1d2a-4c3b-9a8e-1f2e3d4c5b6a',
  e2: '1c7a8d2f-2e3b-4d4c-8b9f-2a3b4c5d6e7f',
  e3: '2d8b9e3a-3f4c-4e5d-9c0a-3b4c5d6e7f8a',
};

export function event(type: string, extra: Record<string, unknown> = {}, eventId = IDS.e1) {
  return {
    eventId,
    type,
    version: 1,
    occurredAt: '2027-01-15T09:30:00Z',
    payload: {
      applicationId: 'app-1',
      jobId: 'job-7',
      jobTitle: 'Développeur Symfony',
      candidateName: 'Sara El Amrani',
      candidateEmail: 'sara@example.com',
      hiringManagerId: 'mgr-9',
      ...extra,
    },
  };
}

export const buf = (o: unknown) => Buffer.from(JSON.stringify(o));
