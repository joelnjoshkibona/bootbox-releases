<script setup lang="ts">
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import { onBeforeUnmount, onMounted } from 'vue'
import { useI18n } from 'vue-i18n'

/*
 * Everything that shapes a report, in one panel with three parts (Chart, Table, Saved views), one at a time. On a wide screen
 * it sits beside the report and stays while the page scrolls; on a smaller one it comes from the bottom, and the page
 * behind it is neither dimmed nor blocked, so a change is seen as it is made. Escape closes it, unless something
 * opened over it (a list of choices, a menu, a dialog) takes the key.
 */
export type PanelPart = 'chart' | 'table' | 'views'
defineProps<{ part: PanelPart; parts: PanelPart[]; wide: boolean }>()
const emit = defineEmits<{ 'update:part': [value: PanelPart]; close: [] }>()
const { t } = useI18n()
const ICONS: Record<PanelPart, string> = { chart: 'ChartColumn', table: 'Table2', views: 'Bookmark' }

/* Read before anything else hears the key: what is open over the panel closes itself on it. */
const over = () => !!document.querySelector('[role=listbox],[role=menu],[role=dialog]')
function onKey(e: KeyboardEvent) {
  if (e.key === 'Escape' && !over()) emit('close')
}
onMounted(() => window.addEventListener('keydown', onKey, true))
onBeforeUnmount(() => window.removeEventListener('keydown', onKey, true))
</script>

<template>
  <Teleport to="body" :disabled="wide">
    <aside
      id="report-panel"
      role="region"
      :aria-label="t('reports.panel.title')"
      data-testid="report-panel"
      :class="wide ? 'sticky top-[4.5rem] flex max-h-[calc(100dvh-5.5rem)] min-w-0 flex-col overflow-hidden rounded-xl border bg-card shadow-sm' : 'fixed inset-x-0 bottom-0 z-40 flex h-[56dvh] flex-col overflow-hidden rounded-t-2xl border-t bg-card text-card-foreground shadow-[0_-8px_24px_rgba(0,0,0,.18)]'"
      style="padding-bottom: env(safe-area-inset-bottom, 0px)"
    >
      <div class="flex items-center gap-1 border-b p-2">
        <div class="flex min-w-0 gap-1 overflow-x-auto" role="tablist" :aria-label="t('reports.panel.parts')">
          <button v-for="p in parts" :key="p" type="button" role="tab" :aria-selected="part === p" :data-testid="`panel-${p}`" :class="['inline-flex min-h-9 items-center gap-1.5 whitespace-nowrap rounded-md px-2.5 text-sm font-medium focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-ring', part === p ? 'bg-primary/10 text-primary' : 'text-muted-foreground hover:bg-accent']" @click="emit('update:part', p)"><Icon :name="ICONS[p]" :size="15" />{{ t(`reports.panel.${p}`) }}</button>
        </div>
        <Button variant="ghost" size="icon-sm" class="ml-auto shrink-0" :aria-label="t('reports.panel.close')" @click="emit('close')"><Icon name="X" :size="16" /></Button>
      </div>
      <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain p-4 text-sm" role="tabpanel"><slot /></div>
    </aside>
  </Teleport>
</template>
