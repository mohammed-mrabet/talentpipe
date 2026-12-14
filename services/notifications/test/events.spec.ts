import { InvalidEventError, parseEvent } from '../src/events';
import { buf, event } from './fixtures';

describe('event contract', () => {
  it('parses the three event types', () => {
    expect(parseEvent(buf(event('application.submitted'))).type).toBe('application.submitted');
    const moved = parseEvent(buf(event('application.stage_changed', { from: 'screening', to: 'interview', changedBy: 'u1' })));
    expect(moved.type === 'application.stage_changed' && moved.payload.to).toBe('interview');
    const itw = parseEvent(
      buf(event('interview.scheduled', { interviewId: 'i1', scheduledAt: '2027-01-20T14:00:00Z', durationMinutes: 45, location: 'Visio' })),
    );
    expect(itw.type).toBe('interview.scheduled');
  });

  it('accepts a missing hiring manager', () => {
    const e = parseEvent(buf(event('application.submitted', { hiringManagerId: null })));
    expect(e.payload.hiringManagerId).toBeNull();
  });

  it.each([
    ['not JSON', Buffer.from('{oops')],
    ['unknown type', buf(event('application.deleted'))],
    ['bad event id', buf({ ...event('application.submitted'), eventId: '42' })],
    ['future version', buf({ ...event('application.submitted'), version: 2 })],
    ['bad e-mail', buf(event('application.submitted', { candidateEmail: 'nope' }))],
    ['empty name', buf(event('application.submitted', { candidateName: '' }))],
    ['huge title', buf(event('application.submitted', { jobTitle: 'x'.repeat(201) }))],
    ['unknown stage', buf(event('application.stage_changed', { from: 'applied', to: 'promoted', changedBy: 'u' }))],
    ['bad duration', buf(event('interview.scheduled', { interviewId: 'i', scheduledAt: '2027-01-01T10:00:00Z', durationMinutes: 0, location: 'x' }))],
    ['bad date', buf(event('interview.scheduled', { interviewId: 'i', scheduledAt: 'tomorrow', durationMinutes: 30, location: 'x' }))],
  ])('rejects %s', (_label, body) => {
    expect(() => parseEvent(body)).toThrow(InvalidEventError);
  });
});
