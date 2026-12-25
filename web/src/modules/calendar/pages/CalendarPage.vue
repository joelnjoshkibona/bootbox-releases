<script setup lang="ts">
import { intl } from '@/app/i18n'
import { CalendarView, iso, rangeOf, step, type CalendarItem, type CalendarMode as View, type CalendarSource } from '@/components/app/calendar'
import { recordModule } from '@/app/recordModules'
import { openRecordTab } from '@/components/app/record-dialog/recordDialogs'
import RecordSheet from '@/components/app/record-link/RecordSheet.vue'
import { EmptyState, Skeleton } from '@/components/app/states'
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import { Tabs } from '@/components/ui/tabs'
import { openModal } from '@/app/composables/useModal'
import { usePageTitle } from '@/app/composables/usePageTitle'
import { api } from '@/app/lib/api'
import { payload } from '@/app/lib/payload'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'

/*
 * /:org/calendar: the records of every module that names its dates, for the modules the user may list. Month,
 * week or agenda (the view and the day are in the link); Previous, Today, Next; a legend that hides a source (kept on
 * this device). A record opens its page in the record dialog.
 */
const { t, locale } = useI18n()
const route = useRoute()
const router = useRouter()
usePageTitle(() => t('calendar.title'))

const today = iso(new Date(Date.UTC(new Date().getFullYear(), new Date().getMonth(), new Date().getDate())))
const VIEWS: View[] = ['month', 'week', 'agenda']
const narrow = typeof window !== 'undefined' && window.matchMedia?.('(max-width: 639px)').matches
const view = ref<View>(VIEWS.includes(route.query.view as View) ? (route.query.view as View) : narrow ? 'agenda' : 'month')
const anchor = ref(/^\d{4}-\d{2}-\d{2}$/.test(String(route.query.day ?? '')) ? String(route.query.day) : today)
const sources = ref<CalendarSource[]>([])
const items = ref<CalendarItem[] | null>(null)
const failed = ref(false)

const HIDDEN = 'calendar.hidden'
const hidden = ref<string[]>((() => {
  try {
    return JSON.parse(localStorage.getItem(HIDDEN) ?? '[]') as string[]
  } catch {
    return []
  }
})())
function toggle(module: string) {
  hidden.value = hidden.value.includes(module) ? hidden.value.filter((m) => m !== module) : [...hidden.value, module]
  try {
    localStorage.setItem(HIDDEN, JSON.stringify(hidden.value))
  } catch {
    // remembering is a convenience
  }
}
const shown = computed(() => (items.value ?? []).filter((i) => !hidden.value.includes(i.module)))

let ctrl: AbortController | null = null
async function load() {
  ctrl?.abort()
  const c = (ctrl = new AbortController())
  const { start, end } = rangeOf(view.value, anchor.value)
  failed.value = false
  try {
    const r = payload<{ sources: CalendarSource[]; items: CalendarItem[] }>(await api(`/calendar?start=${start}&end=${end}`, { signal: c.signal }))
    if (c.signal.aborted) return
    sources.value = r.sources
    items.value = r.items
  } catch {
    if (c.signal.aborted) return
    failed.value = true
    items.value = []
  }
}
watch([view, anchor], () => {
  void router.replace({ query: { ...route.query, view: view.value, day: anchor.value } })
  void load()
}, { immediate: true })

const title = computed(() => {
  const d = new Date(`${anchor.value}T12:00:00Z`)
  const loc = intl(locale.value)
  if (view.value === 'month') return d.toLocaleDateString(loc, { timeZone: 'UTC', month: 'long', year: 'numeric' })
  const { start, end } = rangeOf(view.value, anchor.value)
  const f = (s: string) => new Date(`${s}T12:00:00Z`).toLocaleDateString(loc, { timeZone: 'UTC', day: 'numeric', month: 'short' })
  return `${f(start)} – ${f(end)}`
})
const viewItems = computed(() => VIEWS.map((v) => ({ value: v, label: t(`calendar.views.${v}`) })))

function open(item: CalendarItem) {
  if (recordModule(item.module)) {
    openRecordTab(item.module, item.uuid, undefined, { label: item.title })
    return
  }
  openModal(RecordSheet, { module: item.module, value: { id: item.uuid, uuid: item.uuid, label: item.title } })
}
function showDay(d: string) {
  anchor.value = d
  view.value = 'week'
}
</script>

<template>
  <div class="page-wide grid grid-cols-[minmax(0,1fr)] gap-4">
    <div class="flex flex-wrap items-center gap-3">
      <div class="min-w-0 flex-1">
        <h2 class="text-xl font-semibold tracking-tight sm:text-2xl">{{ t('calendar.title') }}</h2>
        <p class="text-sm text-muted-foreground">{{ title }}</p>
      </div>
      <Tabs v-model="view" :items="viewItems" />
    </div>
    <div class="flex flex-wrap items-center gap-2">
      <Button variant="outline" size="icon" :aria-label="t('calendar.previous')" @click="anchor = step(view, anchor, -1)"><Icon name="ChevronLeft" :size="16" /></Button>
      <Button variant="outline" size="sm" @click="anchor = today">{{ t('calendar.today') }}</Button>
      <Button variant="outline" size="icon" :aria-label="t('calendar.next')" @click="anchor = step(view, anchor, 1)"><Icon name="ChevronRight" :size="16" /></Button>
      <div class="ml-auto flex flex-wrap gap-1.5" role="group" :aria-label="t('calendar.legend')">
        <Button v-for="s in sources" :key="s.module" variant="outline" size="sm" :aria-pressed="!hidden.includes(s.module)" :class="hidden.includes(s.module) && 'opacity-50 line-through'" @click="toggle(s.module)">
          <span class="h-2.5 w-2.5 rounded-full" :class="`calendar-dot-${s.color}`" />{{ s.label }}
        </Button>
      </div>
    </div>
    <Skeleton v-if="items === null" class="h-96 w-full" />
    <EmptyState v-else-if="failed" icon="TriangleAlert" :title="t('calendar.failed')" />
    <EmptyState v-else-if="!sources.length" icon="CalendarDays" :title="t('calendar.noSources')" :description="t('calendar.noSourcesHelp')" />
    <CalendarView v-else :view="view" :anchor="anchor" :items="shown" :sources="sources" :today="today" @open="open" @day="showDay" />
  </div>
</template>

<style scoped>
.calendar-dot-blue { background: rgb(59 130 246); }
.calendar-dot-emerald { background: rgb(16 185 129); }
.calendar-dot-amber { background: rgb(245 158 11); }
.calendar-dot-violet { background: rgb(139 92 246); }
.calendar-dot-rose { background: rgb(244 63 94); }
.calendar-dot-cyan { background: rgb(6 182 212); }
.calendar-dot-lime { background: rgb(132 204 22); }
.calendar-dot-orange { background: rgb(249 115 22); }
</style>
