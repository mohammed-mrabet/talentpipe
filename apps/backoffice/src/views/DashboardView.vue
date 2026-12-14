<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { api } from '../api/client';
import type { Dashboard } from '../api/types';
import { STAGES } from '../domain/pipeline';
import { useLive } from '../stores/live';
import { useSession } from '../stores/session';

const session = useSession();
const live = useLive();
const data = ref<Dashboard | null>(null);
const error = ref('');

async function load() {
  try {
    data.value = await api.get<Dashboard>('/api/dashboard');
  } catch {
    error.value = 'Impossible de charger les indicateurs.';
  }
}

const max = computed(() => Math.max(1, ...Object.values(data.value?.byStage ?? {})));
const pct = (v: number | null) => (v === null ? '—' : `${Math.round(v * 100)} %`);

let stop: (() => void) | undefined;
onMounted(() => {
  load();
  stop = live.onNotification(() => load());
});
onUnmounted(() => stop?.());
</script>

<template>
  <div class="page">
    <div class="page-head">
      <div>
        <h1>Bonjour {{ session.user?.fullName.split(' ')[0] }}</h1>
        <p class="muted">Vue d'ensemble du recrutement{{ session.canRecruit ? '' : ' sur vos offres' }}.</p>
      </div>
    </div>

    <p v-if="error" class="alert">{{ error }}</p>
    <template v-if="data">
      <section class="kpis">
        <div class="card kpi">
          <span class="muted small">Candidatures</span>
          <strong>{{ data.totalApplications }}</strong>
        </div>
        <div class="card kpi">
          <span class="muted small">En cours</span>
          <strong>{{ data.inProgress }}</strong>
        </div>
        <div class="card kpi">
          <span class="muted small">Taux d'embauche (décisions)</span>
          <strong>{{ pct(data.hireRate) }}</strong>
        </div>
        <div class="card kpi">
          <span class="muted small">Délai moyen d'embauche (90 j)</span>
          <strong>{{ data.averageDaysToHire90d === null ? '—' : `${data.averageDaysToHire90d} j` }}</strong>
        </div>
      </section>

      <section class="cols">
        <div class="card panel">
          <h2>Entonnoir</h2>
          <p class="muted small">Nombre de candidatures à chaque étape</p>
          <div class="funnel">
            <div v-for="s in STAGES" :key="s.id" class="frow">
              <span class="flabel">{{ s.label }}</span>
              <div class="track">
                <div class="bar" :style="{ width: `${(data.byStage[s.id] / max) * 100}%`, background: `var(--s-${s.id})` }" />
              </div>
              <span class="fval">{{ data.byStage[s.id] }}</span>
            </div>
          </div>
        </div>
        <div class="card panel">
          <h2>Offres les plus demandées</h2>
          <p class="muted small">Par nombre de candidatures</p>
          <table v-if="data.topJobs.length" class="table">
            <tbody>
              <tr v-for="j in data.topJobs" :key="j.jobId">
                <td>{{ j.title }}</td>
                <td class="num">{{ j.applications }}</td>
              </tr>
            </tbody>
          </table>
          <p v-else class="empty">Aucune candidature pour l'instant.</p>
        </div>
      </section>
    </template>
  </div>
</template>

<style scoped>
.kpis { display: grid; grid-template-columns: repeat(4, 1fr); gap: 14px; margin-bottom: 14px; }
.kpi { padding: 16px 18px; display: flex; flex-direction: column; gap: 6px; }
.kpi strong { font-size: 26px; font-weight: 650; letter-spacing: -0.02em; font-variant-numeric: tabular-nums; }
.cols { display: grid; grid-template-columns: 1.3fr 1fr; gap: 14px; }
.panel { padding: 18px 20px; }
.panel p { margin: 2px 0 14px; }
.funnel { display: flex; flex-direction: column; gap: 10px; }
.frow { display: grid; grid-template-columns: 96px 1fr 34px; align-items: center; gap: 10px; }
.flabel { color: var(--ink-2); font-size: 13px; }
.track { height: 10px; background: #f0eee9; border-radius: 5px; overflow: hidden; }
.bar { height: 100%; border-radius: 0 5px 5px 0; min-width: 2px; transition: width 0.3s; }
.fval, .num { text-align: right; font-variant-numeric: tabular-nums; font-weight: 600; }
.table td { padding: 9px 0; }
</style>
