<script setup lang="ts">
import { CodeBlock } from '@/components/app/code-block'
import { Skeleton } from '@/components/app/states'
import { StatusPill } from '@/components/app/status-pill'
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import { absoluteTime, formatDuration, getTimeline, offsetLabel, statusClass, TIMELINE_ICON, TIMELINE_TONE, timelineOffsets, timelineTarget, type Timeline, type TimelineEntry } from '@/app/lib/logs'
import { cn } from '@/app/lib/utils'
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'

/*
 * The Timeline tab of a request (GET /logs/timeline/{request_id}): what happened under one request id, in the order the
 * server ran it: request in, activity, errors, queued jobs, response out. Each entry shows its offset from the first
 * event and keeps its data in a collapsed block; errors, activity and queue runs link to their own page.
 */
const props = defineProps<{ requestId: string | null }>()
const { t, locale } = useI18n()
const route = useRoute()
const router = useRouter()
const slug = computed(() => String(route.params.org))

const data = ref<Timeline | null>(null)
const loading = ref(false)
const failed = ref(false)
let ctrl: AbortController | null = null

async function load() {
  ctrl?.abort()
  data.value = null
  failed.value = false
  if (!props.requestId) return
  const c = (ctrl = new AbortController())
  loading.value = true
  try {
    const res = await getTimeline(props.requestId, { signal: c.signal })
    if (!c.signal.aborted) data.value = res
  } catch {
    if (!c.signal.aborted) failed.value = true
  } finally {
    if (ctrl === c) loading.value = false
  }
}
watch(() => props.requestId, load, { immediate: true })
onBeforeUnmount(() => ctrl?.abort())

const entries = computed(() => data.value?.timeline ?? [])
const offsets = computed(() => timelineOffsets(entries.value))
const counts = computed(() => {
  const s = data.value?.summary
  return s
    ? [
        { key: 'total_events', icon: 'ListTree', n: s.total_events },
        { key: 'activity_count', icon: 'Activity', n: s.activity_count },
        { key: 'error_count', icon: 'TriangleAlert', n: s.error_count },
        { key: 'queue_count', icon: 'ListOrdered', n: s.queue_count },
      ]
    : []
})

const str = (v: unknown) => (typeof v === 'string' ? v : v == null ? '' : String(v))
function heading(e: TimelineEntry): string {
  const d = e.data
  switch (e.type) {
    case 'request_in':
      return `${str(d.method)} ${str(d.url)}`.trim()
    case 'response_out':
      return t('logs.timeline.responseOut')
    case 'queue':
      return str(d.job_type) || t('logs.details.unknownJob')
    case 'error':
      return str(d.message) || t('logs.timeline.error')
    default:
      return str(d.message) || [str(d.module).replace(/Model$/, ''), str(d.action)].filter(Boolean).join(' · ') || t('logs.timeline.activity')
  }
}
function sub(e: TimelineEntry): string {
  const d = e.data
  const who = (d.user as { name?: string } | null | undefined)?.name
  if (e.type === 'request_in') return [who, str(d.ip_address)].filter(Boolean).join(' · ') || t('logs.noUser')
  if (e.type === 'activity') return [str(d.module).replace(/Model$/, ''), str(d.action), who].filter(Boolean).join(' · ')
  if (e.type === 'error') return [str(d.module).replace(/Model$/, ''), str(d.action)].filter(Boolean).join(' · ')
  if (e.type === 'queue') return [str(d.channel), d.attempts != null ? t('logs.timeline.attempts', { n: Number(d.attempts) }, Number(d.attempts)) : ''].filter(Boolean).join(' · ')
  return ''
}
const label = (e: TimelineEntry) => t(`logs.timeline.type.${e.type}`)
const target = (e: TimelineEntry) => timelineTarget(e, slug.value)
const open = (path: string) => router.push({ path, query: { back: route.fullPath } })
</script>

<template>
  <div v-if="!requestId" class="grid h-32 place-items-center rounded-xl border border-dashed text-sm text-muted-foreground" data-testid="timeline-none">{{ t('logs.timeline.noRequestId') }}</div>
  <div v-else-if="failed" class="grid h-32 place-items-center gap-2 rounded-xl border border-dashed text-sm text-muted-foreground" role="alert">
    <p>{{ t('logs.timeline.loadFailed') }}</p>
    <Button variant="outline" size="sm" @click="load">{{ t('logs.retry') }}</Button>
  </div>
  <div v-else-if="!data" class="grid gap-3" role="status" :aria-label="t('logs.timeline.loading')"><Skeleton class="h-12 w-full" /><Skeleton class="h-20 w-full" /><Skeleton class="h-20 w-full" /></div>
  <div v-else class="grid grid-cols-[minmax(0,1fr)] gap-4" data-testid="timeline">
    <ul class="flex flex-wrap gap-2" :aria-label="t('logs.timeline.summary')" data-testid="timeline-summary">
      <li v-for="c in counts" :key="c.key" class="inline-flex items-center gap-1.5 rounded-full border bg-card px-3 py-1 text-xs"><Icon :name="c.icon" :size="13" class="text-muted-foreground" /><span class="tnum font-semibold">{{ c.n }}</span> <span class="text-muted-foreground">{{ t(`logs.timeline.counts.${c.key}`, {}, c.n) }}</span></li>
    </ul>
    <p v-if="!entries.length" class="grid h-24 place-items-center rounded-xl border border-dashed text-sm text-muted-foreground">{{ t('logs.timeline.empty') }}</p>
    <ol v-else class="relative grid gap-4">
      <li v-for="(e, i) in entries" :key="`${e.type}-${e.uuid}-${i}`" class="relative flex gap-3" :data-testid="`timeline-${e.type}`">
        <div class="relative flex w-9 shrink-0 justify-center">
          <span v-if="i < entries.length - 1" class="absolute top-9 -bottom-4 w-px bg-border" aria-hidden="true"></span>
          <span :class="cn('relative grid h-9 w-9 place-items-center rounded-full', TIMELINE_TONE[e.type])"><Icon :name="TIMELINE_ICON[e.type]" :size="16" /></span>
        </div>
        <div class="min-w-0 flex-1 rounded-xl border bg-card p-3 shadow-sm sm:p-4">
          <div class="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-muted-foreground">
            <span class="font-medium uppercase tracking-wide">{{ label(e) }}</span>
            <span class="tnum font-mono" :title="absoluteTime(e.created_at, locale)">{{ offsetLabel(offsets[i]) }}</span>
            <StatusPill v-if="e.type === 'response_out'" :status="statusClass(e.data.response_status as number)" map="httpStatus">{{ e.data.response_status ?? '–' }}</StatusPill>
            <span v-if="e.type === 'response_out'">{{ formatDuration(e.data.duration as number) }}</span>
            <StatusPill v-if="e.type === 'queue' && e.data.status" :status="str(e.data.status)" map="logJobStatus" />
            <span v-if="e.type === 'queue' && e.data.duration_ms != null">{{ formatDuration(e.data.duration_ms as number) }}</span>
            <Button v-if="target(e)" variant="ghost" size="sm" class="ml-auto h-8 gap-1 px-2" :aria-label="t('logs.timeline.open', { what: heading(e) })" @click="open(target(e)!)">{{ t('logs.timeline.openEntry') }}<Icon name="ArrowRight" :size="13" /></Button>
          </div>
          <p :class="cn('mt-1 break-all text-sm font-medium', e.type === 'request_in' && 'font-mono text-xs')">{{ heading(e) }}</p>
          <p v-if="sub(e)" class="break-words text-xs text-muted-foreground">{{ sub(e) }}</p>
          <details class="group mt-2">
            <summary class="flex min-h-8 cursor-pointer list-none items-center gap-1 text-xs font-medium text-muted-foreground hover:text-foreground [&::-webkit-details-marker]:hidden"><Icon name="ChevronRight" :size="13" class="transition-transform group-open:rotate-90" />{{ t('logs.timeline.data') }}</summary>
            <CodeBlock class="mt-2" :value="e.data" :label="t('logs.timeline.dataOf', { what: label(e) })" :max-height="280" />
          </details>
        </div>
      </li>
    </ol>
  </div>
</template>
