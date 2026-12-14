export type Role = 'ADMIN' | 'RECRUITER' | 'HIRING_MANAGER';
export type Stage = 'applied' | 'screening' | 'interview' | 'offer' | 'hired' | 'rejected';
export type Transition = 'screen' | 'invite' | 'make_offer' | 'hire' | 'reject';

export interface User {
  id: string;
  email: string;
  fullName: string;
  roles: Role[];
}

export interface Page<T> {
  items: T[];
  page: number;
  size: number;
  total: number;
}

export interface Job {
  id: string;
  slug: string;
  title: string;
  department: string;
  location: string;
  contractType: 'CDI' | 'CDD' | 'STAGE' | 'ALTERNANCE';
  workMode: 'onsite' | 'hybrid' | 'remote';
  description: string;
  requirements: string;
  status: 'draft' | 'published' | 'closed';
  hiringManagerId: string | null;
  publishedAt: string | null;
  createdAt: string;
}

export interface ApplicationSummary {
  id: string;
  reference: string;
  stage: Stage;
  version: number;
  rating: number | null;
  submittedAt: string;
  updatedAt: string;
  job: { id: string; title: string };
  candidate: { id: string; fullName: string; email?: string; phone?: string | null };
  hasCv: boolean;
  allowedTransitions: Transition[];
  match: Match | null;
}

/** Relevance computed by the matching service: an aid for the recruiter, never a decision. */
export interface Match {
  score: number;
  matchedAt: string;
  matchedSkills: string[];
  missingSkills: string[];
  extraSkills: string[];
  summary: string;
  modelVersion: string;
}

export interface ApplicationDetail extends ApplicationSummary {
  coverLetter: string | null;
  cv: { fileName: string; size: number } | null;
}

export interface HistoryEntry {
  transition: Transition;
  from: Stage;
  to: Stage;
  actorId: string;
  reason: string | null;
  occurredAt: string;
}

export interface Interview {
  id: string;
  applicationId: string;
  scheduledAt: string;
  durationMinutes: number;
  location: string;
  interviewerId: string;
  score: number | null;
  feedback: string | null;
}

export interface Dashboard {
  totalApplications: number;
  byStage: Record<Stage, number>;
  inProgress: number;
  hireRate: number | null;
  averageDaysToHire90d: number | null;
  topJobs: { jobId: string; title: string; applications: number }[];
}

export interface LiveNotification {
  eventId: string;
  type: string;
  occurredAt: string;
  applicationId: string;
  jobTitle: string;
  candidateName: string;
  message: string;
}
