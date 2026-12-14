import { decide } from '../src/amqp.consumer';
import { parseEvent } from '../src/events';
import { escapeHtml, Mailer, OutgoingMail, templates } from '../src/mail';
import { EventProcessor, LiveNotification, LivePublisher, RecentIds } from '../src/processor';
import { buf, event, IDS } from './fixtures';

class FakeMailer implements Mailer {
  sent: OutgoingMail[] = [];
  failNext = 0;
  async send(mail: OutgoingMail) {
    if (this.failNext > 0) {
      this.failNext--;
      throw new Error('SMTP down');
    }
    this.sent.push(mail);
  }
}
class FakeLive implements LivePublisher {
  published: { rooms: string[]; n: LiveNotification }[] = [];
  publish(rooms: string[], n: LiveNotification) {
    this.published.push({ rooms, n });
  }
}

describe('EventProcessor', () => {
  let mailer: FakeMailer;
  let live: FakeLive;
  let processor: EventProcessor;
  beforeEach(() => {
    mailer = new FakeMailer();
    live = new FakeLive();
    processor = new EventProcessor(mailer, live);
  });

  it('new application: notifies staff in real time and acknowledges to the candidate', async () => {
    await processor.handle(parseEvent(buf(event('application.submitted'))));
    expect(live.published[0].rooms).toEqual(['role:RECRUITER', 'role:ADMIN', 'user:mgr-9']);
    expect(live.published[0].n.message).toContain('Sara El Amrani');
    expect(mailer.sent).toHaveLength(1);
    expect(mailer.sent[0]).toMatchObject({ to: 'sara@example.com', subject: 'Candidature reçue – Développeur Symfony' });
  });

  it('never puts the candidate e-mail in real-time notifications', async () => {
    await processor.handle(parseEvent(buf(event('application.submitted'))));
    expect(JSON.stringify(live.published)).not.toContain('sara@example.com');
  });

  it('stage change: e-mails the candidate only on rejection', async () => {
    await processor.handle(parseEvent(buf(event('application.stage_changed', { from: 'applied', to: 'screening', changedBy: 'u' }, IDS.e1))));
    expect(mailer.sent).toHaveLength(0);
    expect(live.published[0].n.message).toContain('Candidature → Présélection');
    await processor.handle(parseEvent(buf(event('application.stage_changed', { from: 'screening', to: 'rejected', changedBy: 'u' }, IDS.e2))));
    expect(mailer.sent[0].subject).toBe('Votre candidature – Développeur Symfony');
  });

  it('interview: invites the candidate with the date in Paris time', async () => {
    await processor.handle(
      parseEvent(buf(event('interview.scheduled', { interviewId: 'i1', scheduledAt: '2027-01-20T13:00:00Z', durationMinutes: 45, location: 'Toulouse, 3 rue X' }))),
    );
    expect(mailer.sent[0].text).toContain('14:00');
    expect(mailer.sent[0].text).toContain('45 minutes');
    expect(mailer.sent[0].text).toContain('Toulouse, 3 rue X');
  });

  it('omits the manager room when there is no hiring manager', async () => {
    await processor.handle(parseEvent(buf(event('application.submitted', { hiringManagerId: null }))));
    expect(live.published[0].rooms).toEqual(['role:RECRUITER', 'role:ADMIN']);
  });

  it('ignores a redelivered event (no second e-mail)', async () => {
    const e = parseEvent(buf(event('application.submitted')));
    expect(await processor.handle(e)).toBe(true);
    expect(await processor.handle(e)).toBe(false);
    expect(mailer.sent).toHaveLength(1);
  });

  it('a failed e-mail is retried on redelivery, not lost as a duplicate', async () => {
    const e = parseEvent(buf(event('application.submitted')));
    mailer.failNext = 1;
    await expect(processor.handle(e)).rejects.toThrow('SMTP down');
    await processor.handle(e);
    expect(mailer.sent).toHaveLength(1);
  });
});

describe('delivery policy', () => {
  const processorWith = (mailer: FakeMailer) => new EventProcessor(mailer, new FakeLive());

  it('acks processed events', async () => {
    expect(await decide(processorWith(new FakeMailer()), buf(event('application.submitted')), 0, 3)).toBe('ack');
  });
  it('dead-letters malformed events immediately', async () => {
    expect(await decide(processorWith(new FakeMailer()), Buffer.from('{bad'), 0, 3)).toBe('dead-letter');
  });
  it('retries transient failures, then dead-letters', async () => {
    const m = new FakeMailer();
    m.failNext = 10;
    expect(await decide(processorWith(m), buf(event('application.submitted')), 2, 3)).toBe('retry');
    expect(await decide(processorWith(m), buf(event('application.submitted')), 3, 3)).toBe('dead-letter');
  });
});

describe('mail safety', () => {
  it('escapes HTML coming from candidate input', () => {
    const t = templates.applicationReceived('<img src=x onerror=alert(1)>', 'Dev');
    expect(t.html).not.toContain('<img');
    expect(t.html).toContain('&lt;img');
    expect(escapeHtml(`"'&`)).toBe('&quot;&#39;&amp;');
  });
  it('prevents header injection through the subject', () => {
    const t = templates.applicationReceived('A', 'Dev\r\nBcc: victim@example.com');
    expect(t.subject).not.toMatch(/[\r\n]/);
  });
  it('bounds the memory used for duplicate detection', () => {
    const ids = new RecentIds(2);
    ids.add('a');
    ids.add('b');
    ids.add('c');
    expect(ids.has('a')).toBe(false);
    expect(ids.has('c')).toBe(true);
  });
});
