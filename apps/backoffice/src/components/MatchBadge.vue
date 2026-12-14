<script setup lang="ts">
import { computed } from 'vue';
import type { Match } from '../api/types';

const props = defineProps<{ match: Match | null }>();
// Three bands only: the score is a rough aid, not a precise ranking.
const band = computed(() => {
  const s = props.match?.score ?? 0;
  return s >= 70 ? 'high' : s >= 45 ? 'mid' : 'low';
});
</script>

<template>
  <span v-if="match" class="match" :class="band" :title="match.summary">{{ match.score }}<small>%</small></span>
  <span v-else class="match none" title="Pas encore analysé (ou CV illisible)">—</span>
</template>

<style scoped>
.match { font-size: 12px; font-weight: 700; padding: 1px 7px; border-radius: 999px; font-variant-numeric: tabular-nums; }
.match small { font-weight: 600; opacity: 0.8; }
.high { background: #e2f3ea; color: #0b6b45; }
.mid { background: #fbf1dc; color: #8a5a00; }
.low { background: #f1efeb; color: var(--muted); }
.none { color: var(--line-strong); }
</style>
