<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';
import { api, ApiError } from '../api/client';
import type { Role, User } from '../api/types';
import Modal from '../components/Modal.vue';

const users = ref<User[]>([]);
const open = ref(false);
const error = ref('');
const form = reactive({ fullName: '', email: '', password: '', roles: ['RECRUITER'] as Role[] });
const ROLES: { id: Role; label: string }[] = [
  { id: 'RECRUITER', label: 'Recrutement' },
  { id: 'HIRING_MANAGER', label: 'Manager' },
  { id: 'ADMIN', label: 'Administrateur' },
];

async function load() {
  users.value = await api.get<User[]>('/auth/users');
}

async function create() {
  error.value = '';
  try {
    await api.post('/auth/users', form);
    open.value = false;
    Object.assign(form, { fullName: '', email: '', password: '', roles: ['RECRUITER'] });
    await load();
  } catch (e) {
    error.value = e instanceof ApiError ? e.message : 'Erreur';
  }
}

async function copy(id: string) {
  await navigator.clipboard?.writeText(id);
}

onMounted(load);
</script>

<template>
  <div class="page">
    <div class="page-head">
      <div>
        <h1>Équipe</h1>
        <p class="muted">Comptes du back-office. L'identifiant d'un manager se renseigne sur ses offres.</p>
      </div>
      <button class="btn primary" @click="open = true">Ajouter un membre</button>
    </div>
    <div class="card">
      <table class="table">
        <thead><tr><th>Nom</th><th>E-mail</th><th>Rôles</th><th>Identifiant</th></tr></thead>
        <tbody>
          <tr v-for="u in users" :key="u.id">
            <td><strong>{{ u.fullName }}</strong></td>
            <td>{{ u.email }}</td>
            <td><span v-for="r in u.roles" :key="r" class="badge">{{ ROLES.find((x) => x.id === r)?.label }}</span></td>
            <td><button class="btn ghost sm mono" title="Copier" @click="copy(u.id)">{{ u.id.slice(0, 8) }}…</button></td>
          </tr>
        </tbody>
      </table>
    </div>

    <Modal v-if="open" title="Nouveau membre" @close="open = false">
      <form id="user-form" class="stack" @submit.prevent="create">
        <p v-if="error" class="alert">{{ error }}</p>
        <div class="field"><label>Nom complet</label><input v-model="form.fullName" class="input" required /></div>
        <div class="field"><label>E-mail</label><input v-model="form.email" class="input" type="email" required /></div>
        <div class="field">
          <label>Mot de passe initial (12 caractères minimum)</label>
          <input v-model="form.password" class="input" type="password" minlength="12" autocomplete="new-password" required />
        </div>
        <fieldset class="field roles">
          <label>Rôles</label>
          <label v-for="r in ROLES" :key="r.id" class="row check"><input v-model="form.roles" type="checkbox" :value="r.id" /> {{ r.label }}</label>
        </fieldset>
      </form>
      <template #footer>
        <button class="btn" @click="open = false">Annuler</button>
        <button class="btn primary" form="user-form" type="submit">Créer</button>
      </template>
    </Modal>
  </div>
</template>

<style scoped>
.roles { border: none; padding: 0; margin: 0; }
.check { font-weight: 500; color: var(--ink); }
.mono { font-family: ui-monospace, monospace; }
.badge + .badge { margin-left: 4px; }
</style>
