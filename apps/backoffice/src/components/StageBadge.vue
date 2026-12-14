<script setup lang="ts">
import type { Stage } from '../api/types';
import { STAGE_LABEL } from '../domain/pipeline';

defineProps<{ stage: Stage }>();
</script>

<template>
  <span class="badge"><span class="dot" :style="{ background: `var(--s-${stage})` }" />{{ STAGE_LABEL[stage] }}</span>
</template>
