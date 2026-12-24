<script setup lang="ts">
import { AppDialog } from '@/components/ui/dialog'
import { useI18n } from 'vue-i18n'

/* a batch's result when rows were skipped: how many were done, and each skipped row with the reason. */
defineProps<{ open?: boolean; title: string; done: number; skipped: { uuid: string; label: string; reason: string }[] }>()
const emit = defineEmits<{ 'update:open': [value: boolean] }>()
const { t } = useI18n()
</script>

<template>
  <AppDialog kind="info" :open="open" :title="title" @update:open="emit('update:open', $event)">
    <div class="grid gap-3 text-sm">
      <p>{{ t('batch.resultBody', { n: done }) }}</p>
      <ul class="max-h-80 divide-y overflow-y-auto rounded-lg border" data-testid="batch-skipped">
        <li v-for="x in skipped" :key="x.uuid" class="flex flex-wrap items-baseline justify-between gap-x-3 px-3 py-2"><span class="font-medium">{{ x.label }}</span><span class="text-muted-foreground">{{ x.reason }}</span></li>
      </ul>
    </div>
  </AppDialog>
</template>
