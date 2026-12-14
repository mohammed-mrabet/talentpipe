<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';
import { api, ApiError } from '../api/client';
import type { Job, Page } from '../api/types';
import Modal from '../components/Modal.vue';
import { CONTRACT_LABEL, MODE_LABEL } from '../domain/pipeline';
import { useSession } from '../stores/session';

const session = useSession();
const jobs = ref<Job[]>([]);
const status = ref('');
const editing = ref<Job | null>(null);
const creating = ref(false);
const errors = ref<Record<string, string[]>>({});
const formError = ref('');
const blank = { title: '', department: '', location: 'Toulouse', contractType: 'CDI', workMode: 'hybrid', description: '', requirements: '', hiringManagerId: '' };
const form = reactive({ ...blank });

const STATUS = { draft: 'Brouillon', published: 'Publiée', closed: 'Clôturée' } as const;

async function load() {
  const q = status.value ? `?status=${status.value}` : '';
  jobs.value = (await api.get<Page<Job>>(`/api/jobs${q}`)).items;
}

function openCreate() {
  Object.assign(form, blank);
  errors.value = {};
  formError.value = '';
  editing.value = null;
  creating.value = true;
}

function openEdit(job: Job) {
  Object.assign(form, { ...job, hiringManagerId: job.hiringManagerId ?? '' });
  errors.value = {};
  formError.value = '';
  editing.value = job;
  creating.value = true;
}

async function save() {
  const payload = { ...form, hiringManagerId: form.hiringManagerId || undefined };
  try {
    if (editing.value) await api.patch(`/api/jobs/${editing.value.id}`, payload);
    else await api.post('/api/jobs', payload);
    creating.value = false;
    await load();
  } catch (e) {
    if (e instanceof ApiError) {
      errors.value = e.errors;
      formError.value = e.message;
    }
  }
}

async function act(job: Job, action: 'publish' | 'close') {
  await api.post(`/api/jobs/${job.id}/${action}`);
  await load();
}

onMounted(load);
</script>

<template>
  <div class="page">
    <div class="page-head">
      <div>
        <h1>Offres d'emploi</h1>
        <p class="muted">Rédigez, publiez et clôturez les offres du site carrières.</p>
      </div>
      <div class="row">
        <select v-model="status" class="input" style="width: 160px" @change="load">
          <option value="">Tous les statuts</option>
          <option value="draft">Brouillons</option>
          <option value="published">Publiées</option>
          <option value="closed">Clôturées</option>
        </select>
        <button v-if="session.canRecruit" class="btn primary" @click="openCreate">Nouvelle offre</button>
      </div>
    </div>

    <div class="card">
      <table v-if="jobs.length" class="table">
        <thead>
          <tr><th>Intitulé</th><th>Équipe</th><th>Contrat</th><th>Statut</th><th /></tr>
        </thead>
        <tbody>
          <tr v-for="j in jobs" :key="j.id">
            <td>
              <strong>{{ j.title }}</strong>
              <div class="muted small">{{ j.location }} · {{ MODE_LABEL[j.workMode] }}</div>
            </td>
            <td>{{ j.department }}</td>
            <td>{{ CONTRACT_LABEL[j.contractType] }}</td>
            <td>
              <span class="badge" :class="j.status">{{ STATUS[j.status] }}</span>
            </td>
            <td class="actions">
              <template v-if="session.canRecruit">
                <button class="btn sm" @click="openEdit(j)">Modifier</button>
                <button v-if="j.status === 'draft'" class="btn sm primary" @click="act(j, 'publish')">Publier</button>
                <button v-if="j.status === 'published'" class="btn sm" @click="act(j, 'close')">Clôturer</button>
              </template>
            </td>
          </tr>
        </tbody>
      </table>
      <p v-else class="empty">Aucune offre.</p>
    </div>

    <Modal v-if="creating" :title="editing ? 'Modifier l\'offre' : 'Nouvelle offre'" wide @close="creating = false">
      <form id="job-form" class="stack" @submit.prevent="save">
        <p v-if="formError" class="alert">{{ formError }}</p>
        <div class="field">
          <label>Intitulé du poste</label>
          <input v-model="form.title" class="input" required maxlength="140" />
          <span v-for="m in errors.title" :key="m" class="error-text">{{ m }}</span>
        </div>
        <div class="grid-2">
          <div class="field"><label>Équipe</label><input v-model="form.department" class="input" required /></div>
          <div class="field"><label>Lieu</label><input v-model="form.location" class="input" required /></div>
          <div class="field">
            <label>Contrat</label>
            <select v-model="form.contractType" class="input">
              <option v-for="(l, k) in CONTRACT_LABEL" :key="k" :value="k">{{ l }}</option>
            </select>
          </div>
          <div class="field">
            <label>Mode de travail</label>
            <select v-model="form.workMode" class="input">
              <option v-for="(l, k) in MODE_LABEL" :key="k" :value="k">{{ l }}</option>
            </select>
          </div>
        </div>
        <div class="field">
          <label>Description</label>
          <textarea v-model="form.description" class="input" required minlength="20" />
          <span v-for="m in errors.description" :key="m" class="error-text">{{ m }}</span>
        </div>
        <div class="field"><label>Profil recherché</label><textarea v-model="form.requirements" class="input" required /></div>
        <div class="field">
          <label>Identifiant du manager recruteur (optionnel)</label>
          <input v-model="form.hiringManagerId" class="input" placeholder="Identifiant dans l'annuaire" />
        </div>
      </form>
      <template #footer>
        <button class="btn" @click="creating = false">Annuler</button>
        <button class="btn primary" form="job-form" type="submit">Enregistrer</button>
      </template>
    </Modal>
  </div>
</template>

<style scoped>
.actions { text-align: right; white-space: nowrap; }
.actions .btn + .btn { margin-left: 6px; }
.badge.published { background: var(--accent-soft); color: var(--accent); }
.badge.closed { background: #f0eee9; color: var(--muted); }
</style>
