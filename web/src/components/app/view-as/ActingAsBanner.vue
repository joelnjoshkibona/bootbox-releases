<script setup lang="ts">
import { intl } from '@/app/i18n'
import { Icon } from '@/components/ui/icon'
import { useI18n } from 'vue-i18n'

/*
 * "You are acting as Amina Juma until 5 Dec": above the header while an accepted delegation lets the user act
 * as someone (only where the product turned acting-as on). Renders nothing when they act as nobody.
 */
export interface ActingAs {
  name: string
  /** The last day (ISO), or null. */
  until: string | null
}

defineProps<{ actingAs?: ActingAs[] }>()
const { t, locale } = useI18n()
const day = (iso: string) => new Date(`${iso}T00:00:00`).toLocaleDateString(intl(locale.value), { day: 'numeric', month: 'short' })
</script>

<template>
  <div v-for="a in actingAs ?? []" :key="a.name" class="flex flex-wrap items-center gap-x-3 gap-y-1 border-b border-c3/40 bg-c3/10 px-3 py-2 text-sm sm:px-5" role="status" data-testid="acting-as-banner">
    <Icon name="Forward" :size="16" class="shrink-0 text-c3" />
    <p class="min-w-0 flex-1">
      <span class="font-semibold">{{ a.until ? t('viewAs.actingAs.until', { name: a.name, until: day(a.until) }) : t('viewAs.actingAs.now', { name: a.name }) }}</span>
      <span class="text-muted-foreground"> · {{ t('viewAs.actingAs.meta') }}</span>
    </p>
  </div>
</template>
