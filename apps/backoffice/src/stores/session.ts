import { defineStore } from 'pinia';
import { computed, ref } from 'vue';
import { api } from '../api/client';
import type { Role, User } from '../api/types';

export const useSession = defineStore('session', () => {
  const user = ref<User | null>(null);
  const ready = ref(false);

  api.onSessionChange = (s) => {
    user.value = s?.user ?? null;
  };

  const has = (role: Role) => user.value?.roles.includes(role) ?? false;
  const canRecruit = computed(() => has('RECRUITER') || has('ADMIN'));
  const isAdmin = computed(() => has('ADMIN'));

  async function restore() {
    if (!ready.value) {
      await api.restore().catch(() => null);
      ready.value = true;
    }
  }

  async function login(email: string, password: string) {
    await api.login(email, password);
  }

  async function logout() {
    await api.logout();
  }

  return { user, ready, canRecruit, isAdmin, has, restore, login, logout };
});
