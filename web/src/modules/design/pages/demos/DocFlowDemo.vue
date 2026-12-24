<script setup lang="ts">
import { DocFlow, DocTrail, type TrailItem } from '@/components/app/doc-lines'
import type { StatusMap } from '@/components/app/status-pill'

/* Documents-with-lines demo: a document on its road, one that ended early, and the trail around the current document. */
const map: StatusMap = {
  draft: { label: 'Draft', cls: 'bg-muted text-muted-foreground', dot: 'bg-muted-foreground' },
  sent: { label: 'Sent', cls: 'bg-primary/10 text-primary', dot: 'bg-primary' },
  accepted: { label: 'Accepted', cls: 'bg-success/10 text-success', dot: 'bg-success' },
  invoiced: { label: 'Invoiced', cls: 'bg-success/10 text-success', dot: 'bg-success' },
  canceled: { label: 'Canceled', cls: 'bg-destructive/10 text-destructive', dot: 'bg-destructive' },
}
const path = ['draft', 'sent', 'accepted', 'invoiced']
const trail: TrailItem[] = [
  { module: 'Requests', value: { id: 'r13', label: 'OF-2026-0013' }, sub: 'Accepted' },
  { module: 'Requests', value: { id: 'r14', label: 'OR-2026-0014' }, sub: 'This order', current: true },
  { module: 'Requests', value: { id: 'r11', label: 'IN-2026-0011' }, sub: 'Draft' },
]
</script>

<template>
  <div class="grid gap-4">
    <DocFlow status="sent" :path="path" :exits="['canceled']" :map="map" />
    <DocFlow status="canceled" :path="path" :exits="['canceled']" :map="map" />
    <DocTrail :items="trail" />
  </div>
</template>
