<script setup lang="ts">
import { EmptyState, Skeleton } from '@/components/app/states'

const newForm = { label: 'New form', icon: 'Plus', onClick: () => {} }
</script>

<template>
  <div class="grid gap-2 sm:grid-cols-2">
    <EmptyState icon="ClipboardPlus" title="No forms yet" :action="newForm" />
    <EmptyState size="lg" icon="ClipboardPlus" title="Create the first form" description="Start blank or from a template." :action="newForm" :secondary="{ label: 'Browse templates', icon: 'LayoutTemplate', onClick: () => undefined }" />
    <div class="grid gap-2 rounded-xl border bg-card p-3"><Skeleton class="h-3 w-24" /><Skeleton class="h-6 w-16" /><Skeleton class="h-16 rounded-lg bg-muted/70" /></div>
  </div>
</template>
