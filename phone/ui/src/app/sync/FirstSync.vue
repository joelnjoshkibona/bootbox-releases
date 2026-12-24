<script setup lang="ts">
import { Icon } from '@/components/ui/icon'
import { useI18n } from 'vue-i18n'
import { syncState } from './sync'

/**
 * The first sync after signing in (prototype FirstSync): the organization's records come down to the phone. The
 * server does not say how many there are, so it counts what came; it carries on where it stopped if the signal drops.
 */
const { t } = useI18n()
</script>

<template>
  <div v-if="syncState.firstSync !== null" class="absolute inset-0 z-[105] flex flex-col items-center justify-center bg-background px-8 text-center" data-testid="first-sync" role="status">
    <span class="grid h-12 w-12 place-items-center rounded-xl bg-primary/10 text-primary"><Icon name="CloudDownload" :size="24" /></span>
    <h2 class="mt-4 text-xl font-semibold">{{ t('phone.sync.firstTitle') }}</h2>
    <p class="mt-1 text-sm text-muted-foreground">{{ t('phone.sync.firstText') }}</p>
    <div class="mt-6 h-2 w-full overflow-hidden rounded-full bg-muted"><div class="h-full w-1/3 animate-pulse rounded-full bg-primary"></div></div>
    <p class="mt-2 text-xs text-muted-foreground tnum">{{ t('phone.sync.firstCount', { n: syncState.firstSync }, syncState.firstSync) }}</p>
    <p class="mt-6 text-xs text-muted-foreground">{{ t('phone.sync.firstKeepOpen') }}</p>
  </div>
</template>
