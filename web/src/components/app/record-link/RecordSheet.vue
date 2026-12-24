<script setup lang="ts">
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import { Sheet } from '@/components/ui/sheet'
import { computed, getCurrentInstance } from 'vue'
import { useI18n } from 'vue-i18n'
import type { RouteLocationRaw } from 'vue-router'
import { relatedPanel } from '@/components/app/record-link/registry'

// The details sheet RecordLink opens through the modal host.
const props = defineProps<{ open?: boolean; module: string; value: { id: string | number; label: string; sub?: string | null }; to?: RouteLocationRaw }>()
const emit = defineEmits<{ 'update:open': [value: boolean] }>()

const { t } = useI18n()
const panel = computed(() => relatedPanel(props.module))
// Router is optional so the link also renders outside the app shell (tests, Design page).
const router = getCurrentInstance()?.appContext.config.globalProperties.$router

function fullPage() {
  emit('update:open', false)
  if (!router || !props.to) return
  const target = router.resolve(props.to)
  const back = router.currentRoute.value.fullPath
  void router.push({ path: target.path, query: { ...target.query, back }, hash: target.hash })
}
</script>

<template>
  <Sheet :open="open" :title="value.label" :description="value.sub || undefined" @update:open="emit('update:open', $event)">
    <component :is="panel" v-if="panel" :id="value.id" preview :to="to" @close="emit('update:open', false)" @full-page="fullPage" />
    <div v-else class="border-b p-4 pr-12">
      <div class="min-w-0"><h2 class="truncate font-semibold">{{ value.label }}</h2><p v-if="value.sub" class="text-xs text-muted-foreground">{{ value.sub }}</p></div>
      <div v-if="to" class="mt-3 flex gap-2"><Button size="sm" variant="outline" @click="fullPage"><Icon name="Maximize2" :size="14" />{{ t('recordLink.viewFullPage') }}</Button></div>
    </div>
  </Sheet>
</template>
