<script setup lang="ts">
import { StatusPill, type StatusMap } from '@/components/app/status-pill'
import { Badge } from '@/components/ui/badge'
import { Icon } from '@/components/ui/icon'

// Demo map (a module's lib.ts holds the real one, with i18n keys as labels).
const DEMO: StatusMap = {
  live: { label: 'Live', cls: 'bg-c1/15', dot: 'animate-pulse bg-c1' },
  closed: { label: 'Closed', cls: 'bg-warning/15 text-warning', dot: 'bg-warning' },
}
</script>

<template>
  <div class="flex flex-wrap items-center gap-2"><Badge>Default</Badge><Badge variant="secondary">Secondary</Badge><Badge variant="outline">Outline</Badge><Badge variant="warning"><Icon name="Timer" :size="12" />Timed</Badge><Badge variant="destructive">Voided</Badge><Badge variant="success">Cleared</Badge><StatusPill status="live" :map="DEMO" /><StatusPill status="closed" :map="DEMO" /></div>
</template>
