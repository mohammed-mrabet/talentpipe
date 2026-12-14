<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { api } from '../api/client';
import ApplicationPanel from '../components/ApplicationPanel.vue';
import { addDays, DAY_END, DAY_START, position, startOfWeek } from '../domain/calendar';

interface CalendarItem {
  id: string;
  scheduledAt: string;
  endsAt: string;
  durationMinutes: number;
  location: string;
  interviewerId: string;
  applicationId: string;
  candidateName: string;
  jobTitle: string;
  hasFeedback: boolean;
}

const monday = ref(startOfWeek(new Date()));
const items = ref<CalendarItem[]>([]);
const selected = ref<string | null>(null);

const days = computed(() => Array.from({ length: 5 }, (_, i) => addDays(monday.value, i)));
const hours = Array.from({ length: DAY_END - DAY_START }, (_, i) => DAY_START + i);
const fmtDay = new Intl.DateTimeFormat('fr-FR', { weekday: 'long', day: 'numeric', month: 'short' });
const fmtTime = new Intl.DateTimeFormat('fr-FR', { hour: '2-digit', minute: '2-digit' });
const fmtRange = computed(() => {
  const f = new Intl.DateTimeFormat('fr-FR', { day: 'numeric', month: 'long' });
  return `${f.format(monday.value)} – ${f.format(addDays(monday.value, 4))}`;
});

const sameDay = (a: Date, b: Date) => a.toDateString() === b.toDateString();
const forDay = (d: Date) => items.value.filter((i) => sameDay(new Date(i.scheduledAt), d));

async function load() {
  const from = monday.value.toISOString();
  const to = addDays(monday.value, 7).toISOString();
  items.value = await api.get<CalendarItem[]>(`/api/interviews?from=${encodeURIComponent(from)}&to=${encodeURIComponent(to)}`);
}

function shift(weeks: number) {
  monday.value = addDays(monday.value, 7 * weeks);
  void load();
}

onMounted(load);
</script>

<template>
  <div class="page wide">
    <div class="page-head">
      <div>
        <h1>Entretiens</h1>
        <p class="muted">Semaine du {{ fmtRange }} · {{ items.length }} entretien{{ items.length > 1 ? 's' : '' }}</p>
      </div>
      <div class="row">
        <button class="btn" aria-label="Semaine précédente" @click="shift(-1)">←</button>
        <button class="btn" @click="monday = startOfWeek(new Date()); load()">Cette semaine</button>
        <button class="btn" aria-label="Semaine suivante" @click="shift(1)">→</button>
      </div>
    </div>

    <div class="card cal">
      <div class="hours">
        <div class="corner" />
        <div v-for="h in hours" :key="h" class="hour">{{ h }}h</div>
      </div>
      <div v-for="d in days" :key="d.toISOString()" class="day">
        <div class="dayhead" :class="{ today: sameDay(d, new Date()) }">{{ fmtDay.format(d) }}</div>
        <div class="slots">
          <div v-for="h in hours" :key="h" class="slot" />
          <button
            v-for="i in forDay(d)"
            :key="i.id"
            class="event"
            :class="{ done: i.hasFeedback }"
            :style="{ top: `${position(new Date(i.scheduledAt), i.durationMinutes).top}%`, height: `${position(new Date(i.scheduledAt), i.durationMinutes).height}%` }"
            @click="selected = i.applicationId"
          >
            <strong :title="`${i.candidateName} — ${i.jobTitle} — ${i.location}`">{{ fmtTime.format(new Date(i.scheduledAt)) }} · {{ i.candidateName }}</strong>
            <span>{{ i.jobTitle }}</span>
            <span v-if="i.durationMinutes >= 60" class="loc">{{ i.location }}</span>
          </button>
        </div>
      </div>
    </div>

    <ApplicationPanel v-if="selected" :id="selected" @close="selected = null" @changed="load" />
  </div>
</template>

<style scoped>
.page.wide { max-width: none; }
.cal { display: grid; grid-template-columns: 56px repeat(5, 1fr); overflow: hidden; }
.hours { border-right: 1px solid var(--line); }
.corner, .dayhead { height: 40px; border-bottom: 1px solid var(--line); }
.hour { height: 64px; font-size: 12px; color: var(--muted); text-align: right; padding: 2px 8px 0 0; font-variant-numeric: tabular-nums; }
.day { border-right: 1px solid var(--line); min-width: 0; }
.day:last-child { border-right: none; }
.dayhead { display: flex; align-items: center; padding: 0 10px; font-weight: 600; font-size: 13px; text-transform: capitalize; }
.dayhead.today { color: var(--accent); }
.slots { position: relative; }
.slot { height: 64px; border-bottom: 1px solid #f0eee9; }
.event {
  position: absolute; left: 4px; right: 4px; border: none; text-align: left; cursor: pointer;
  background: var(--accent-soft); border-left: 3px solid var(--accent); border-radius: 6px; padding: 4px 7px;
  display: flex; flex-direction: column; gap: 0; overflow: hidden; font: inherit; font-size: 11.5px; line-height: 1.3; color: var(--ink);
}
.event:hover { background: #d4e9e6; }
.event.done { background: #f0eee9; border-left-color: var(--muted); }
.event strong { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.event span { color: var(--ink-2); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.loc { color: var(--muted) !important; }
</style>
