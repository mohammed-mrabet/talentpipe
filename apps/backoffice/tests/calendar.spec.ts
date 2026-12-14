import { describe, expect, it } from 'vitest';
import { addDays, position, startOfWeek } from '../src/domain/calendar';

describe('calendar helpers', () => {
  it('finds the Monday of the week, Sunday included', () => {
    expect(startOfWeek(new Date(2027, 1, 3, 15, 30)).toDateString()).toBe(new Date(2027, 1, 1).toDateString()); // Wednesday
    expect(startOfWeek(new Date(2027, 1, 7)).toDateString()).toBe(new Date(2027, 1, 1).toDateString()); // Sunday
    expect(addDays(new Date(2027, 1, 1), 4).getDate()).toBe(5);
  });

  it('places an interview in the 8h-19h day column', () => {
    expect(position(new Date(2027, 1, 1, 8, 0), 66)).toEqual({ top: 0, height: 10 });
    const late = position(new Date(2027, 1, 1, 18, 30), 60); // clipped at 19h
    expect(late.top).toBeCloseTo(95.45, 1);
    expect(late.top + late.height).toBeLessThanOrEqual(100.0001);
    expect(position(new Date(2027, 1, 1, 6, 0), 30).height).toBe(2.5); // before opening: minimal marker
  });
});
