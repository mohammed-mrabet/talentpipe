<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';
import { api, ApiError } from '../api/client';
import type { ApplicationDetail, HistoryEntry, Interview, Transition } from '../api/types';
import { STAGE_LABEL, TRANSITION_LABEL } from '../domain/pipeline';
import { useSession } from '../stores/session';
import MatchBadge from './MatchBadge.vue';
import StageBadge from './StageBadge.vue';

const props = defineProps<{ id: string }>();
const emit = defineEmits<{ close: []; changed: [] }>();
const session = useSession();

const app = ref<ApplicationDetail | null>(null);
const history = ref<HistoryEntry[]>([]);
const interviews = ref<Interview[]>([]);
const error = ref('');
const itw = reactive({ date: '', time: '10:00', durationMinutes: 60, location: 'Visioconférence', interviewerId: '' });
const reason = ref('');

const fmt = (iso: string) => new Intl.DateTimeFormat('fr-FR', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(iso));

async function load() {
  const base = `/api/applications/${props.id}`;
  [app.value, history.value, interviews.value] = await Promise.all([
    api.get<ApplicationDetail>(base),
    api.get<HistoryEntry[]>(`${base}/history`),
    api.get<Interview[]>(`${base}/interviews`),
  ]);
  itw.interviewerId ||= session.user?.id ?? '';
}

async function run(fn: () => Promise<unknown>) {
  error.value = '';
  try {
    await fn();
    await load();
    emit('changed');
  } catch (e) {
    error.value = e instanceof ApiError ? e.message : 'Erreur inattendue.';
  }
}

const move = (t: Transition) =>
  run(() => api.post(`/api/applications/${props.id}/transitions`, {
    transition: t,
    expectedVersion: app.value!.version,
    reason: t === 'reject' ? reason.value : undefined,
  }));

const rate = (n: number) => run(() => api.put(`/api/applications/${props.id}/rating`, { rating: n }));

const schedule = () =>
  run(() => {
    // The browser's local time, sent with its UTC offset (ISO 8601).
    const local = new Date(`${itw.date}T${itw.time}`);
    const off = -local.getTimezoneOffset();
    const sign = off >= 0 ? '+' : '-';
    const hh = String(Math.floor(Math.abs(off) / 60)).padStart(2, '0');
    const mm = String(Math.abs(off) % 60).padStart(2, '0');
    return api.post(`/api/applications/${props.id}/interviews`, {
      scheduledAt: `${itw.date}T${itw.time}:00${sign}${hh}:${mm}`,
      durationMinutes: Number(itw.durationMinutes),
      location: itw.location,
      interviewerId: itw.interviewerId,
    });
  });

async function downloadCv() {
  // Fetched with the bearer token, then handed to the browser as a download.
  const blob = await api.blob(`/api/applications/${props.id}/cv`);
  const url = URL.createObjectURL(blob);
  const a = Object.assign(document.createElement('a'), { href: url, download: app.value?.cv?.fileName ?? 'cv.pdf' });
  a.click();
  URL.revokeObjectURL(url);
}

onMounted(load);
</script>

<template>
  <div class="scrim" @mousedown.self="emit('close')">
    <aside class="panel" role="dialog" aria-label="Candidature">
      <header class="row">
        <div v-if="app">
          <h2>{{ app.candidate.fullName }}</h2>
          <div class="muted small">{{ app.job.title }} · réf. {{ app.reference }}</div>
        </div>
        <span class="spacer" />
        <button class="btn ghost sm" aria-label="Fermer" @click="emit('close')">✕</button>
      </header>

      <div v-if="app" class="content stack">
        <p v-if="error" class="alert">{{ error }}</p>
        <div class="row">
          <StageBadge :stage="app.stage" />
          <span class="spacer" />
          <span class="small muted">Note</span>
          <button v-for="n in 5" :key="n" class="star" :class="{ on: (app.rating ?? 0) >= n }" :aria-label="`Noter ${n} sur 5`" @click="rate(n)">★</button>
        </div>

        <section class="box">
          <div class="row">
            <h3>Pertinence du CV</h3>
            <span class="spacer" />
            <MatchBadge :match="app.match" />
          </div>
          <template v-if="app.match">
            <p class="small">{{ app.match.summary }}</p>
            <div class="skills">
              <span v-for="s in app.match.matchedSkills" :key="s" class="skill ok">✓ {{ s }}</span>
              <span v-for="s in app.match.missingSkills" :key="s" class="skill ko">✗ {{ s }}</span>
            </div>
            <p v-if="app.match.extraSkills.length" class="small muted">Autres compétences : {{ app.match.extraSkills.join(', ') }}</p>
          </template>
          <p v-else class="small muted">Analyse en cours, ou CV non lisible automatiquement (document scanné).</p>
          <p class="small muted disclaimer">Aide à la lecture calculée à partir des compétences de l'offre. Elle ne remplace pas l'avis du recruteur et ne déclenche aucune décision automatique (RGPD, art. 22).</p>
        </section>

        <section class="box">
          <h3>Contact</h3>
          <p><a :href="`mailto:${app.candidate.email}`">{{ app.candidate.email }}</a><br />{{ app.candidate.phone ?? '' }}</p>
          <button v-if="app.cv" class="btn sm" @click="downloadCv">Télécharger le CV ({{ Math.round(app.cv.size / 1024) }} Ko)</button>
        </section>

        <section v-if="app.coverLetter" class="box">
          <h3>Message du candidat</h3>
          <!-- Rendered as text: user input is never interpreted as HTML. -->
          <p class="letter">{{ app.coverLetter }}</p>
        </section>

        <section v-if="app.allowedTransitions.length" class="box">
          <h3>Décision</h3>
          <div class="row wrap">
            <template v-for="t in app.allowedTransitions" :key="t">
              <button v-if="t !== 'reject'" class="btn primary sm" @click="move(t)">{{ TRANSITION_LABEL[t] }}</button>
            </template>
          </div>
          <div v-if="app.allowedTransitions.includes('reject')" class="row reject">
            <input v-model="reason" class="input" placeholder="Motif du refus (interne)" maxlength="500" />
            <button class="btn danger sm" :disabled="!reason.trim()" @click="move('reject')">Refuser</button>
          </div>
        </section>

        <section class="box">
          <h3>Entretiens</h3>
          <ul v-if="interviews.length" class="list">
            <li v-for="i in interviews" :key="i.id">
              <strong>{{ fmt(i.scheduledAt) }}</strong> · {{ i.durationMinutes }} min · {{ i.location }}
              <span v-if="i.score" class="muted"> — évaluation {{ i.score }}/5</span>
            </li>
          </ul>
          <p v-else class="muted small">Aucun entretien planifié.</p>
          <form v-if="app.stage === 'interview' && session.canRecruit" class="itw" @submit.prevent="schedule">
            <input v-model="itw.date" class="input" type="date" required />
            <input v-model="itw.time" class="input" type="time" required />
            <select v-model.number="itw.durationMinutes" class="input">
              <option :value="30">30 min</option><option :value="45">45 min</option><option :value="60">1 h</option><option :value="90">1 h 30</option>
            </select>
            <input v-model="itw.location" class="input" placeholder="Lieu ou lien" required />
            <input v-model="itw.interviewerId" class="input" placeholder="Identifiant de l'intervieweur" required />
            <button class="btn sm primary" type="submit">Planifier</button>
          </form>
        </section>

        <section class="box">
          <h3>Historique</h3>
          <ol class="timeline">
            <li>
              <span class="when">{{ fmt(app.submittedAt) }}</span>
              Candidature reçue
            </li>
            <li v-for="h in history" :key="h.occurredAt + h.transition">
              <span class="when">{{ fmt(h.occurredAt) }}</span>
              {{ STAGE_LABEL[h.from] }} → <strong>{{ STAGE_LABEL[h.to] }}</strong>
              <span v-if="h.reason" class="muted"> — « {{ h.reason }} »</span>
            </li>
          </ol>
        </section>
      </div>
    </aside>
  </div>
</template>

<style scoped>
.scrim { position: fixed; inset: 0; background: rgba(24, 24, 22, 0.22); z-index: 30; display: flex; justify-content: flex-end; }
.panel { width: 520px; max-width: 100%; height: 100%; background: var(--surface); border-left: 1px solid var(--line); display: flex; flex-direction: column; animation: slide 0.18s ease-out; }
@keyframes slide { from { transform: translateX(16px); opacity: 0; } }
header { padding: 18px 20px; border-bottom: 1px solid var(--line); }
.content { padding: 18px 20px 28px; overflow: auto; }
.box { border: 1px solid var(--line); border-radius: 10px; padding: 12px 14px; display: flex; flex-direction: column; gap: 8px; }
.box p { margin: 0; }
.letter { white-space: pre-wrap; color: var(--ink-2); }
.skills { display: flex; flex-wrap: wrap; gap: 6px; }
.skill { font-size: 12px; padding: 2px 8px; border-radius: 6px; font-weight: 550; }
.skill.ok { background: #e2f3ea; color: #0b6b45; }
.skill.ko { background: #f6efe6; color: #8a5a00; }
.disclaimer { border-top: 1px dashed var(--line); padding-top: 6px; }
.star { border: none; background: none; font-size: 16px; color: var(--line-strong); cursor: pointer; padding: 0 1px; }
.star.on { color: var(--s-offer); }
.wrap { flex-wrap: wrap; }
.reject { margin-top: 4px; }
.itw { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 8px; margin-top: 6px; }
.itw .btn { grid-column: span 3; justify-self: end; }
.list { margin: 0; padding-left: 18px; }
.timeline { list-style: none; margin: 0; padding: 0 0 0 14px; border-left: 2px solid var(--line); display: flex; flex-direction: column; gap: 8px; }
.timeline li { position: relative; }
.timeline li::before { content: ''; position: absolute; left: -19px; top: 6px; width: 8px; height: 8px; border-radius: 50%; background: var(--line-strong); }
.when { display: block; font-size: 12px; color: var(--muted); }
</style>
