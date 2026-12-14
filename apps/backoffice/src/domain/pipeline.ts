import type { Stage, Transition } from '../api/types';

export const STAGES: { id: Stage; label: string }[] = [
  { id: 'applied', label: 'Nouvelles' },
  { id: 'screening', label: 'Présélection' },
  { id: 'interview', label: 'Entretien' },
  { id: 'offer', label: 'Offre' },
  { id: 'hired', label: 'Embauchés' },
  { id: 'rejected', label: 'Refusés' },
];

export const STAGE_LABEL = Object.fromEntries(STAGES.map((s) => [s.id, s.label])) as Record<Stage, string>;

export const TRANSITION_LABEL: Record<Transition, string> = {
  screen: 'Présélectionner',
  invite: 'Inviter en entretien',
  make_offer: 'Faire une offre',
  hire: 'Embaucher',
  reject: 'Refuser',
};

/** Mirror of config/packages/workflow.yaml in the core API. */
const MOVES: Record<Transition, { from: Stage[]; to: Stage }> = {
  screen: { from: ['applied'], to: 'screening' },
  invite: { from: ['screening'], to: 'interview' },
  make_offer: { from: ['interview'], to: 'offer' },
  hire: { from: ['offer'], to: 'hired' },
  reject: { from: ['applied', 'screening', 'interview', 'offer'], to: 'rejected' },
};

/** Which transition moves a card from one column to another (drag & drop), if any. */
export function transitionBetween(from: Stage, to: Stage): Transition | null {
  for (const [name, move] of Object.entries(MOVES) as [Transition, (typeof MOVES)[Transition]][]) {
    if (move.to === to && move.from.includes(from)) return name;
  }
  return null;
}

export const CONTRACT_LABEL = { CDI: 'CDI', CDD: 'CDD', STAGE: 'Stage', ALTERNANCE: 'Alternance' } as const;
export const MODE_LABEL = { onsite: 'Sur site', hybrid: 'Hybride', remote: 'Télétravail' } as const;
