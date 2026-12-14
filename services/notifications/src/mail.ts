import { createTransport, Transporter } from 'nodemailer';

export interface OutgoingMail {
  to: string;
  subject: string;
  text: string;
  html: string;
}

export interface Mailer {
  send(mail: OutgoingMail): Promise<void>;
}

export const MAILER = Symbol('MAILER');

export class SmtpMailer implements Mailer {
  private readonly transport: Transporter;

  constructor(
    smtpUrl: string,
    private readonly from: string,
  ) {
    this.transport = createTransport(smtpUrl);
  }

  async send(mail: OutgoingMail): Promise<void> {
    await this.transport.sendMail({ from: this.from, ...mail });
  }
}

/** Every value from an event is escaped: candidate names are user input. */
export function escapeHtml(value: string): string {
  return value
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');
}

/** Strips CR/LF so a crafted job title cannot inject extra mail headers into the subject. */
export function oneLine(value: string): string {
  return value.replace(/[\r\n]+/g, ' ').trim();
}

function layout(paragraphs: string[]): { text: string; html: string } {
  return {
    text: paragraphs.join('\n\n'),
    html: `<!doctype html><html><body style="font-family:Arial,sans-serif;line-height:1.5">${paragraphs
      .map((p) => `<p>${escapeHtml(p)}</p>`)
      .join('')}</body></html>`,
  };
}

export const templates = {
  applicationReceived(name: string, jobTitle: string): Omit<OutgoingMail, 'to'> {
    return {
      subject: oneLine(`Candidature reçue – ${jobTitle}`),
      ...layout([
        `Bonjour ${name},`,
        `Nous avons bien reçu votre candidature pour le poste « ${jobTitle} ». Notre équipe l'étudie et reviendra vers vous rapidement.`,
        `L'équipe recrutement`,
      ]),
    };
  },
  interviewInvitation(name: string, jobTitle: string, when: Date, minutes: number, location: string): Omit<OutgoingMail, 'to'> {
    const date = new Intl.DateTimeFormat('fr-FR', {
      dateStyle: 'full',
      timeStyle: 'short',
      timeZone: 'Europe/Paris',
    }).format(when);
    return {
      subject: oneLine(`Entretien – ${jobTitle}`),
      ...layout([
        `Bonjour ${name},`,
        `Nous avons le plaisir de vous inviter à un entretien pour le poste « ${jobTitle} » le ${date} (heure de Paris), durée ${minutes} minutes.`,
        `Lieu : ${location}`,
        `L'équipe recrutement`,
      ]),
    };
  },
  rejection(name: string, jobTitle: string): Omit<OutgoingMail, 'to'> {
    return {
      subject: oneLine(`Votre candidature – ${jobTitle}`),
      ...layout([
        `Bonjour ${name},`,
        `Nous vous remercions pour l'intérêt porté au poste « ${jobTitle} ». Après étude, nous ne donnerons pas suite à votre candidature cette fois-ci.`,
        `Nous vous souhaitons une belle réussite dans vos projets.`,
        `L'équipe recrutement`,
      ]),
    };
  },
};
