import { Inject, Injectable, Logger } from '@nestjs/common';
import { DomainEvent } from './events';
import { Mailer, MAILER, templates } from './mail';
import { emailsSent } from './metrics';

/** A real-time message for the back-office, without candidate contact details. */
export interface LiveNotification {
  eventId: string;
  type: DomainEvent['type'];
  occurredAt: string;
  applicationId: string;
  jobId: string;
  jobTitle: string;
  candidateName: string;
  message: string;
}

export interface LivePublisher {
  /** Rooms: `role:RECRUITER`, `role:ADMIN`, `user:<id>`. */
  publish(rooms: string[], notification: LiveNotification): void;
}

export const LIVE_PUBLISHER = Symbol('LIVE_PUBLISHER');

const STAGE_LABEL: Record<string, string> = {
  applied: 'Candidature', screening: 'Présélection', interview: 'Entretien',
  offer: 'Offre', hired: 'Embauché', rejected: 'Refusé',
};

/**
 * Remembers recently processed event ids. RabbitMQ delivers at-least-once, so the
 * same event can arrive twice (e.g. after a consumer restart): it must not send
 * the candidate two e-mails.
 */
export class RecentIds {
  private readonly ids = new Set<string>();

  constructor(private readonly capacity = 10_000) {}

  has(id: string): boolean {
    return this.ids.has(id);
  }

  add(id: string): void {
    if (this.ids.has(id)) return;
    this.ids.add(id);
    if (this.ids.size > this.capacity) {
      const oldest = this.ids.values().next().value as string;
      this.ids.delete(oldest);
    }
  }
}

@Injectable()
export class EventProcessor {
  private readonly logger = new Logger(EventProcessor.name);
  private readonly seen = new RecentIds();

  constructor(
    @Inject(MAILER) private readonly mailer: Mailer,
    @Inject(LIVE_PUBLISHER) private readonly live: LivePublisher,
  ) {}

  /** Returns false when the event was a duplicate and nothing was done. */
  async handle(event: DomainEvent): Promise<boolean> {
    if (this.seen.has(event.eventId)) {
      this.logger.debug(`Duplicate event ignored: ${event.eventId}`);
      return false;
    }
    const p = event.payload;
    const staff = ['role:RECRUITER', 'role:ADMIN', ...(p.hiringManagerId ? [`user:${p.hiringManagerId}`] : [])];
    const base = {
      eventId: event.eventId,
      type: event.type,
      occurredAt: event.occurredAt,
      applicationId: p.applicationId,
      jobId: p.jobId,
      jobTitle: p.jobTitle,
      candidateName: p.candidateName,
    };

    switch (event.type) {
      case 'application.submitted':
        this.live.publish(staff, { ...base, message: `Nouvelle candidature de ${p.candidateName} – ${p.jobTitle}` });
        await this.mailer.send({ to: p.candidateEmail, ...templates.applicationReceived(p.candidateName, p.jobTitle) });
        emailsSent.inc({ template: 'application_received' });
        break;

      case 'application.stage_changed': {
        const { from, to } = event.payload;
        this.live.publish(staff, {
          ...base,
          message: `${p.candidateName} : ${STAGE_LABEL[from]} → ${STAGE_LABEL[to]} (${p.jobTitle})`,
        });
        if (to === 'rejected') {
          await this.mailer.send({ to: p.candidateEmail, ...templates.rejection(p.candidateName, p.jobTitle) });
          emailsSent.inc({ template: 'rejection' });
        }
        break;
      }

      case 'interview.scheduled': {
        const { scheduledAt, durationMinutes, location } = event.payload;
        this.live.publish(staff, { ...base, message: `Entretien planifié avec ${p.candidateName} – ${p.jobTitle}` });
        await this.mailer.send({
          to: p.candidateEmail,
          ...templates.interviewInvitation(p.candidateName, p.jobTitle, new Date(scheduledAt), durationMinutes, location),
        });
        emailsSent.inc({ template: 'interview_invitation' });
        break;
      }
    }
    // Marked as done only after success: a failed e-mail is retried on redelivery.
    this.seen.add(event.eventId);
    return true;
  }
}
