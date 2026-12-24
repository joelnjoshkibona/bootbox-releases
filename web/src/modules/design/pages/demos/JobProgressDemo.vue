<script setup lang="ts">
import { toast } from '@/components/app/toast'
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import { orgPath } from '@/app/lib/menus'
import { computed, provide, ref, shallowReactive } from 'vue'
import { createMemoryHistory, createRouter, routeLocationKey, routerKey, useRoute, type RouteLocationNormalizedLoaded } from 'vue-router'
import type { ReportRun, RunStatus } from '@/modules/reports/pages/report'
import type { RunPageClient } from '@/modules/reports/pages/runs'
import ReportRunPage from '@/modules/reports/pages/ReportRunPage.vue'

/*
 * Job progress · Job page: the real run page (ReportRunPage) for one report export in each state. Faked: the API, by an
 * in-memory client passed as the page's `client` (runs kept here; Download only toasts), and the address, by a router
 * in memory provided to the page alone, so Run again opens the new run here instead of leaving the Design page.
 * "Start an export" makes a run that waits, runs with its progress bar on the page's own 2-second follow, then is done.
 */
const slug = String(useRoute().params.org ?? 'kilima')
const DAY = 86_400_000
const iso = (ms: number) => new Date(Date.now() + ms).toISOString()
const PARAMS = { report: 'users', report_name: 'Users', view: 'By branch', format: 'xlsx', filters: { branch: { value: ['Arusha Branch'] }, search: { value: 'Juma' } }, cols: ['Name', 'Email', 'Branch', 'Role'], group: 'Branch', aggs: {} }
const PREVIEW = {
  columns: ['Name', 'Email', 'Branch', 'Role'],
  rows: [
    ['Amina Juma', 'amina@kilima.example', 'Arusha Branch', 'Owner'],
    ['Omari Mwinyi', 'omari@kilima.example', 'Arusha Branch', 'Admin'],
    ['Rehema Mrema', 'rehema@kilima.example', 'Moshi Branch', 'Viewer'],
  ],
}

function sample(uuid: string, status: RunStatus, extra: Partial<ReportRun> = {}): ReportRun {
  const ended = status !== 'pending' && status !== 'running'
  return { uuid, type: 'view', status, title: 'Users · By branch', report: 'users', format: 'xlsx', params: PARAMS, progress: status === 'running' ? 45 : null, result: null, error_message: null, created_at: iso(-90_000), finished_at: ended ? iso(-60_000) : null, expires_at: null, keep_days: 7, ...extra }
}
const done = { file: 'users-by-branch.xlsx', format: 'xlsx' as const, rows: 1284, size: 86_528, preview: PREVIEW }
const runs = new Map<string, ReportRun>([
  ['waiting', sample('waiting', 'pending')],
  ['running', sample('running', 'running')],
  ['done', sample('done', 'completed', { progress: 100, result: done, expires_at: iso(6 * DAY) })],
  ['failed', sample('failed', 'failed', { error_message: 'Row 7 · the branch "Shinyanga Branch" is archived\nRow 12 · the role is missing' })],
  ['expired', sample('expired', 'expired', { created_at: iso(-9 * DAY), finished_at: iso(-9 * DAY), expires_at: iso(-2 * DAY) })],
  ['canceled', sample('canceled', 'canceled')],
])
const STATES: Array<[string, string]> = [['waiting', 'Waiting'], ['running', 'Running'], ['done', 'Done'], ['failed', 'Failed'], ['expired', 'Expired'], ['canceled', 'Canceled']]

// A started run moves with time: waiting for 2.5 s, then running to 100 % over 10 s, then done.
const started = new Map<string, number>()
function live(uuid: string): ReportRun {
  const run = runs.get(uuid)!
  const at = started.get(uuid)
  if (at === undefined || run.status === 'canceled') return run
  const ms = Date.now() - at
  if (ms < 2500) return run
  if (ms < 12_500) return { ...run, status: 'running', progress: Math.min(99, Math.round((ms - 2500) / 100)) }
  const finished = { ...run, status: 'completed' as const, progress: 100, result: done, finished_at: iso(0), expires_at: iso(7 * DAY) }
  runs.set(uuid, finished)
  started.delete(uuid)
  return finished
}
let seq = 0
function start(): ReportRun {
  const uuid = `run-${++seq}`
  runs.set(uuid, sample(uuid, 'pending', { created_at: iso(0) }))
  started.set(uuid, Date.now())
  return runs.get(uuid)!
}
const wait = <T,>(v: T) => new Promise<T>((r) => setTimeout(() => r(v), 250))

const client: RunPageClient = {
  showRun: (uuid) => (runs.has(uuid) ? wait(live(uuid)) : Promise.reject(new Error('Not found'))),
  rerun: () => wait(start()),
  cancelRun: (uuid) => {
    const run = { ...live(uuid), status: 'canceled' as const, finished_at: iso(0) }
    runs.set(uuid, run)
    return wait(run)
  },
  download: async (run) => void toast('Downloaded (demo)', run.result?.file ?? '', 'Download'),
}

// A router in memory for the page alone: its uuid and its Run again move here, the app's address stays.
const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/:org/reports/runs/:uuid', component: { render: () => null } }, { path: '/:pathMatch(.*)*', component: { render: () => null } }] })
// the breadcrumb's Reports and the report stay on this page
router.beforeEach((to) => {
  if (to.params.uuid) return true
  toast('Opens the report (demo)', to.fullPath, 'ChartColumn')
  return false
})
const route = shallowReactive({}) as RouteLocationNormalizedLoaded
for (const key of Object.keys(router.currentRoute.value)) Object.defineProperty(route, key, { enumerable: true, get: () => router.currentRoute.value[key as keyof RouteLocationNormalizedLoaded] })
provide(routerKey, router)
provide(routeLocationKey, route)

const ready = ref(false)
const shown = computed(() => String(router.currentRoute.value.params.uuid ?? ''))
const show = (uuid: string) => router.push(orgPath(slug, `/reports/runs/${uuid}`))
void show('done').then(() => (ready.value = true))

async function startExport() {
  const run = start()
  toast('Export started', "We'll let you know when it is ready. You can keep working.", 'Clock')
  await show(run.uuid)
}
</script>

<template>
  <div class="grid gap-3">
    <div class="flex flex-wrap items-center gap-1.5">
      <Button v-for="[id, label] in STATES" :key="id" size="sm" :variant="shown === id ? 'secondary' : 'outline'" @click="show(id)">{{ label }}</Button>
      <Button size="sm" class="ml-auto" @click="startExport"><Icon name="Download" :size="14" />Start an export</Button>
    </div>
    <div class="rounded-xl border bg-background p-3 sm:p-4">
      <ReportRunPage v-if="ready" :client="client" />
    </div>
  </div>
</template>
