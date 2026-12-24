<script setup lang="ts">
import { Icon } from '@/components/ui/icon'
import { useI18n } from 'vue-i18n'
import { CHANNELS, type Delivery } from '@/components/app/approvals/types'

// Delivery chips per channel (prototype request → Notifications tab): sent (c1 tint), held for quiet hours
// (amber, moon), skipped (crossed out) with the reason.
defineProps<{ items: Delivery[] }>()
const { t } = useI18n()
const iconOf = (d: Delivery) => (d.status === 'held' ? 'Moon' : (CHANNELS.find((c) => c.key === d.channel)?.icon ?? 'Bell'))
</script>

<template>
  <div class="flex flex-wrap gap-1">
    <span v-for="x in items" :key="x.channel" :title="x.why" :class="['inline-flex items-center gap-1 rounded-md px-1.5 py-0.5 text-[11px] font-medium', x.status === 'sent' ? 'bg-c1/15' : x.status === 'held' ? 'bg-warning/15 text-warning' : 'bg-muted text-muted-foreground line-through decoration-muted-foreground/60']"><Icon :name="iconOf(x)" :size="11" />{{ t(`approvals.channels.${x.channel}`) }}<span v-if="x.why" class="no-underline">· {{ x.why }}</span><span class="sr-only">({{ t(`approvals.delivery.${x.status}`) }})</span></span>
  </div>
</template>
