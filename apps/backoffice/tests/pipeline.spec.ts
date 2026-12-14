import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import StageBadge from '../src/components/StageBadge.vue';
import { STAGES, transitionBetween } from '../src/domain/pipeline';

describe('pipeline rules (mirror of the server state machine)', () => {
  it('maps a drag & drop to the right transition', () => {
    expect(transitionBetween('applied', 'screening')).toBe('screen');
    expect(transitionBetween('screening', 'interview')).toBe('invite');
    expect(transitionBetween('interview', 'offer')).toBe('make_offer');
    expect(transitionBetween('offer', 'hired')).toBe('hire');
    for (const from of ['applied', 'screening', 'interview', 'offer'] as const) {
      expect(transitionBetween(from, 'rejected')).toBe('reject');
    }
  });

  it('refuses moves the process does not allow', () => {
    expect(transitionBetween('applied', 'hired')).toBeNull();
    expect(transitionBetween('rejected', 'applied')).toBeNull();
    expect(transitionBetween('hired', 'rejected')).toBeNull();
    expect(transitionBetween('interview', 'screening')).toBeNull();
  });

  it('renders a labelled stage badge', () => {
    expect(mount(StageBadge, { props: { stage: 'interview' } }).text()).toBe('Entretien');
    expect(STAGES).toHaveLength(6);
  });
});
