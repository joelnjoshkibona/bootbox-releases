<script setup lang="ts">
import { Icon } from '@/components/ui/icon'

/*
 * Terminal-state banner (prototype RequestPage banner): explains why actions are gone and that the
 * record is read-only (closed, canceled, voided, archived, approved, rejected).
 */
export interface TerminalState {
  tone: 'ok' | 'bad' | 'muted'
  icon: string
  text: string
}
defineProps<{ banner: TerminalState }>()
</script>

<template>
  <div :class="['flex items-start gap-2.5 rounded-lg border px-3 py-2.5 text-sm', banner.tone === 'ok' ? 'border-c1/30 bg-c1/10' : banner.tone === 'bad' ? 'border-destructive/30 bg-destructive/5' : 'bg-muted/50']" role="status"><Icon :name="banner.icon" :size="16" :class="['mt-0.5 shrink-0', banner.tone === 'ok' ? 'text-c1' : banner.tone === 'bad' ? 'text-destructive' : 'text-muted-foreground']" /><p>{{ banner.text }}</p></div>
</template>
