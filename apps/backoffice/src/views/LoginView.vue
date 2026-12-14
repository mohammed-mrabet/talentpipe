<script setup lang="ts">
import { ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { ApiError } from '../api/client';
import { useSession } from '../stores/session';

const session = useSession();
const router = useRouter();
const route = useRoute();
const email = ref('');
const password = ref('');
const error = ref('');
const busy = ref(false);

async function submit() {
  error.value = '';
  busy.value = true;
  try {
    await session.login(email.value, password.value);
    const next = typeof route.query.next === 'string' && route.query.next.startsWith('/') ? route.query.next : '/';
    await router.push(next);
  } catch (e) {
    error.value =
      e instanceof ApiError && e.status === 429
        ? 'Trop de tentatives. Réessayez dans une minute.'
        : 'Identifiants incorrects.';
  } finally {
    busy.value = false;
  }
}
</script>

<template>
  <div class="wrap">
    <form class="card box stack" @submit.prevent="submit">
      <div>
        <span class="mark">T</span>
        <h1>Connexion à TalentPipe</h1>
        <p class="muted">Espace réservé aux équipes recrutement.</p>
      </div>
      <div class="field">
        <label for="email">E-mail professionnel</label>
        <input id="email" v-model="email" class="input" type="email" autocomplete="username" required />
      </div>
      <div class="field">
        <label for="password">Mot de passe</label>
        <input id="password" v-model="password" class="input" type="password" autocomplete="current-password" required />
      </div>
      <p v-if="error" class="alert" role="alert">{{ error }}</p>
      <button class="btn primary" :disabled="busy" type="submit">{{ busy ? 'Connexion…' : 'Se connecter' }}</button>
    </form>
  </div>
</template>

<style scoped>
.wrap { min-height: 100vh; display: grid; place-items: center; padding: 24px; }
.box { width: 380px; padding: 28px; }
.mark { width: 36px; height: 36px; border-radius: 9px; background: var(--ink); color: #fff; display: grid; place-items: center; font-weight: 700; margin-bottom: 14px; }
p { margin: 6px 0 0; }
</style>
