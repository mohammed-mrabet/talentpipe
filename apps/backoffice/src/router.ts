import { createRouter, createWebHistory } from 'vue-router';
import { useSession } from './stores/session';

export const router = createRouter({
  history: createWebHistory(),
  routes: [
    { path: '/login', component: () => import('./views/LoginView.vue'), meta: { public: true } },
    { path: '/', component: () => import('./views/DashboardView.vue') },
    { path: '/offres', component: () => import('./views/JobsView.vue') },
    { path: '/entretiens', component: () => import('./views/CalendarView.vue') },
    { path: '/pipeline', component: () => import('./views/PipelineView.vue') },
    { path: '/equipe', component: () => import('./views/UsersView.vue'), meta: { admin: true } },
    { path: '/:pathMatch(.*)*', redirect: '/' },
  ],
});

router.beforeEach(async (to) => {
  const session = useSession();
  await session.restore();
  if (to.meta.public) return session.user ? '/' : true;
  if (!session.user) return { path: '/login', query: { next: to.fullPath } };
  if (to.meta.admin && !session.isAdmin) return '/';
  return true;
});
