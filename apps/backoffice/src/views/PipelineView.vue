<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { api, ApiError } from '../api/client';
import type { ApplicationSummary, Job, Page, Stage, Transition } from '../api/types';
import ApplicationPanel from '../components/ApplicationPanel.vue';
import MatchBadge from '../components/MatchBadge.vue';
import Modal from '../components/Modal.vue';
import { STAGES, TRANSITION_LABEL, transitionBetween } from '../domain/pipeline';
import { useLive } from '../stores/live';
import { useSession } from '../stores/session';

const live = useLive();
const session = useSession();
const jobs = ref<Job[]>([]);
const jobId = ref('');
const sort = ref<'recent' | 'match'>('recent');
const cards = ref<ApplicationSummary[]>([]);
const notice = ref('');
const selected = ref<string | null>(null);
const dragging = ref<ApplicationSummary | null>(null);
const over = ref<Stage | null>(null);
const pendingReject = ref<ApplicationSummary | null>(null);
const reason = ref('');

async function exportCsv() {
  const q = new URLSearchParams();
  if (jobId.value) q.set('jobId', jobId.value);
  const blob = await api.blob(`/api/exports/applications.csv?${q}`);
  const url = URL.createObjectURL(blob);
  Object.assign(document.createElement('a'), { href: url, download: `candidatures-${new Date().toISOString().slice(0, 10)}.csv` }).click();
  URL.revokeObjectURL(url);
}

const columns = computed(() =>
  STAGES.map((s) => ({ ...s, items: cards.value.filter((c) => c.stage === s.id) })),
);

async function load() {
  const q = new URLSearchParams({ size: '100' });
  if (jobId.value) q.set('jobId', jobId.value);
  if (sort.value === 'match') q.set('sort', 'match');
  cards.value = (await api.get<Page<ApplicationSummary>>(`/api/applications?${q}`)).items;
}

function flash(message: string) {
  notice.value = message;
  setTimeout(() => (notice.value = ''), 4000);
}

async function apply(card: ApplicationSummary, transition: Transition, why?: string) {
  try {
    const updated = await api.post<ApplicationSummary>(`/api/applications/${card.id}/transitions`, {
      transition,
      expectedVersion: card.version,
      reason: why,
    });
    cards.value = cards.value.map((c) => (c.id === updated.id ? updated : c));
  } catch (e) {
    if (e instanceof ApiError && e.status === 409) {
      flash('Cette candidature a été modifiée par quelqu’un d’autre : la liste a été actualisée.');
      await load();
    } else if (e instanceof ApiError) {
      flash(e.message);
    }
  }
}

function onDrop(to: Stage) {
  const card = dragging.value;
  over.value = null;
  dragging.value = null;
  if (!card || card.stage === to) return;
  const t = transitionBetween(card.stage, to);
  if (!t) return flash('Ce déplacement ne respecte pas le processus de recrutement.');
  if (!card.allowedTransitions.includes(t)) return flash(`Vous n'avez pas le droit de « ${TRANSITION_LABEL[t]} ».`);
  if (t === 'reject') {
    reason.value = '';
    pendingReject.value = card;
    return;
  }
  void apply(card, t);
}

async function confirmReject() {
  if (!pendingReject.value || !reason.value.trim()) return;
  await apply(pendingReject.value, 'reject', reason.value.trim());
  pendingReject.value = null;
}

const daysAgo = (iso: string) => {
  const d = Math.floor((Date.now() - Date.parse(iso)) / 86_400_000);
  return d <= 0 ? "aujourd'hui" : `il y a ${d} j`;
};

let stop: (() => void) | undefined;
onMounted(async () => {
  jobs.value = (await api.get<Page<Job>>('/api/jobs?size=100')).items;
  await load();
  stop = live.onNotification(() => load());
});
onUnmounted(() => stop?.());
</script>

<template>
  <div class="page wide">
    <div class="page-head">
      <div>
        <h1>Pipeline</h1>
        <p class="muted">Glissez une carte vers l'étape suivante ; le serveur vérifie les droits et l'ordre du processus.</p>
      </div>
      <div class="row">
      <button v-if="session.canRecruit" class="btn" @click="exportCsv">Exporter (Excel)</button>
      <select v-model="sort" class="input" style="width: 230px" aria-label="Ordre des cartes" @change="load">
        <option value="recent">Plus récentes d'abord</option>
        <option value="match">Plus pertinentes d'abord</option>
      </select>
      <select v-model="jobId" class="input" style="width: 280px" @change="load">
        <option value="">Toutes les offres</option>
        <option v-for="j in jobs" :key="j.id" :value="j.id">{{ j.title }}</option>
      </select>
      </div>
    </div>
    <p v-if="notice" class="alert notice">{{ notice }}</p>

    <div class="board">
      <section
        v-for="col in columns"
        :key="col.id"
        class="col"
        :class="{ over: over === col.id }"
        @dragover.prevent="over = col.id"
        @dragleave="over = null"
        @drop.prevent="onDrop(col.id)"
      >
        <header>
          <span class="dot" :style="{ background: `var(--s-${col.id})` }" />
          <h3>{{ col.label }}</h3>
          <span class="count">{{ col.items.length }}</span>
        </header>
        <article
          v-for="c in col.items"
          :key="c.id"
          class="card tile"
          draggable="true"
          tabindex="0"
          @dragstart="dragging = c"
          @dragend="dragging = null"
          @click="selected = c.id"
          @keydown.enter="selected = c.id"
        >
          <strong>{{ c.candidate.fullName }}</strong>
          <span class="muted small">{{ c.job.title }}</span>
          <div class="row meta">
            <span class="small muted">{{ daysAgo(c.submittedAt) }}</span>
            <span class="spacer" />
            <MatchBadge :match="c.match" />
            <span v-if="c.rating" class="stars" :aria-label="`${c.rating} sur 5`">{{ '★'.repeat(c.rating) }}</span>
          </div>
        </article>
        <p v-if="!col.items.length" class="none small muted">—</p>
      </section>
    </div>

    <ApplicationPanel v-if="selected" :id="selected" @close="selected = null" @changed="load" />

    <Modal v-if="pendingReject" title="Refuser la candidature" @close="pendingReject = null">
      <div class="stack">
        <p class="muted" style="margin: 0">Le motif reste interne (historique d'audit). Le candidat reçoit un e-mail de réponse courtois.</p>
        <div class="field">
          <label for="reason">Motif</label>
          <textarea id="reason" v-model="reason" class="input" maxlength="500" required />
        </div>
      </div>
      <template #footer>
        <button class="btn" @click="pendingReject = null">Annuler</button>
        <button class="btn danger" :disabled="!reason.trim()" @click="confirmReject">Refuser</button>
      </template>
    </Modal>
  </div>
</template>

<style scoped>
.page.wide { max-width: none; }
.notice { margin-bottom: 12px; }
.board { display: grid; grid-template-columns: repeat(6, minmax(160px, 1fr)); gap: 12px; align-items: start; overflow-x: auto; padding-bottom: 8px; }
.col { background: #efede8; border-radius: 10px; padding: 10px; min-height: 340px; display: flex; flex-direction: column; gap: 8px; transition: background 0.12s, box-shadow 0.12s; }
.col.over { background: var(--accent-soft); box-shadow: inset 0 0 0 2px var(--accent); }
.col header { display: flex; align-items: center; gap: 7px; padding: 2px 4px 4px; }
.count { margin-left: auto; font-size: 12px; color: var(--muted); font-variant-numeric: tabular-nums; }
.tile { padding: 10px 12px; display: flex; flex-direction: column; gap: 3px; cursor: grab; box-shadow: none; }
.tile:hover { border-color: var(--line-strong); }
.tile:active { cursor: grabbing; }
.meta { margin-top: 4px; }
.stars { color: var(--s-offer); font-size: 12px; letter-spacing: 1px; }
.none { text-align: center; margin: 12px 0; }
</style>
