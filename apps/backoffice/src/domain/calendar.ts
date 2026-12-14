/** Monday 00:00 (local time) of the week containing `d`. */
export function startOfWeek(d: Date): Date {
  const r = new Date(d.getFullYear(), d.getMonth(), d.getDate());
  const day = (r.getDay() + 6) % 7; // Monday = 0
  r.setDate(r.getDate() - day);
  return r;
}

export function addDays(d: Date, n: number): Date {
  const r = new Date(d);
  r.setDate(r.getDate() + n);
  return r;
}

export const DAY_START = 8;
export const DAY_END = 19;

/** Vertical position (%) of an event in a day column spanning DAY_START..DAY_END. */
export function position(start: Date, minutes: number): { top: number; height: number } {
  const span = (DAY_END - DAY_START) * 60;
  const from = (start.getHours() - DAY_START) * 60 + start.getMinutes();
  const top = Math.max(0, Math.min(span, from));
  const bottom = Math.max(top, Math.min(span, from + minutes));
  return { top: (top / span) * 100, height: Math.max(((bottom - top) / span) * 100, 2.5) };
}
