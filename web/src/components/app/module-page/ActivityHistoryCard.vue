<script setup lang="ts">
import { intl } from '@/app/i18n'
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import { api } from '@/app/lib/api'
import { onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import type { ActivityEntry } from '@/components/app/module-page/types'

/*
 * History tab: the shared activity card fed by GET {endpoint} (/{module}/{uuid}/activity),
 * paginated with "Load older" and its own loading state (prototype LocationPage history).
 * Rows are normalized from BaseActivityListService's shape (action, user, changed_fields_labels, created_at; paging in
 * `pagination`), from the older (description, causer, properties) shape, or the already-shaped { icon, who, what, detail, when }.
 */
export interface ActivityPage {
  entries: ActivityEntry[]
  hasMore: boolean
}
export type ActivityFetcher = (endpoint: string, page: number, perPage: number, signal: AbortSignal) => Promise<ActivityPage>

const props = withDefaults(defineProps<{ endpoint: string; perPage?: number; fetcher?: ActivityFetcher }>(), { perPage: 6 })
const { t, locale } = useI18n()

type Raw = Record<string, unknown>
const str = (v: unknown) => (typeof v === 'string' ? v : v == null ? '' : String(v))
/** The account the platform itself acts as (its name in the database is SYSTEM). */
const SYSTEM_USER = '1'
const ACTION_ICON: Record<string, string> = { create: 'CirclePlus', update: 'Pencil', delete: 'Trash2', restore: 'RotateCcw' }
const humanise = (key: string) => key.replace(/_id$/, '').replace(/_/g, ' ')
/** The changed fields by the names the module's form gives them, in the reader's language (the API's `changed_fields_labels`); the columns in words from an older API. */
function changedFields(r: Raw): string[] {
  if (Array.isArray(r.changed_fields_labels)) return (r.changed_fields_labels as unknown[]).map(str)
  return Array.isArray(r.changed_fields_summary) ? (r.changed_fields_summary as unknown[]).map((k) => humanise(str(k))) : []
}
/** What happened, from BaseActivityListService's `action` and the fields it changed. */
function actionText(r: Raw): string {
  const action = str(r.action)
  if (!action) return ''
  const fields = changedFields(r)
  if (action === 'update' && fields.length) return t('modulePage.activity.changed', { fields: fields.join(', ') })
  return ['create', 'update', 'delete', 'restore'].includes(action) ? t(`modulePage.activity.${action}`) : action
}
function normalize(r: Raw): ActivityEntry {
  const causer = r.causer as Raw | undefined
  const user = r.user as Raw | undefined
  const when = str(r.when) || (r.created_at ? new Date(str(r.created_at)).toLocaleString(intl(locale.value), { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' }) : '')
  return {
    icon: str(r.icon) || ACTION_ICON[str(r.action)] || undefined,
    who: str(r.who) || (str(user?.id) === SYSTEM_USER ? t('modulePage.system') : str(user?.name)) || str(causer?.name) || str(r.causer_name) || t('modulePage.system'),
    what: str(r.what) || str(r.description) || actionText(r),
    detail: str(r.detail) || undefined,
    when,
  }
}
async function defaultFetcher(endpoint: string, page: number, perPage: number, signal: AbortSignal): Promise<ActivityPage> {
  const res = await api<{ data?: Raw[]; meta?: Raw; pagination?: Raw }>(endpoint, { query: { page, per_page: perPage }, signal })
  const rows = (res.data ?? []).map(normalize)
  const meta = res.pagination ?? res.meta ?? {}
  const hasMore = typeof meta.has_more === 'boolean' ? meta.has_more : Number(meta.current_page ?? page) < Number(meta.last_page ?? page)
  return { entries: rows, hasMore }
}

const entries = ref<ActivityEntry[]>([])
const page = ref(0)
const hasMore = ref(false)
const loading = ref(false)
const failed = ref(false)
let ctrl: AbortController | null = null

async function load(reset = false) {
  ctrl?.abort()
  const c = (ctrl = new AbortController())
  const next = reset ? 1 : page.value + 1
  loading.value = true
  failed.value = false
  try {
    const res = await (props.fetcher ?? defaultFetcher)(props.endpoint, next, props.perPage, c.signal)
    if (c.signal.aborted) return
    entries.value = reset ? res.entries : [...entries.value, ...res.entries]
    page.value = next
    hasMore.value = res.hasMore
  } catch {
    if (!c.signal.aborted) failed.value = true
  } finally {
    if (ctrl === c) loading.value = false
  }
}
watch(
  () => props.endpoint,
  () => load(true),
  { immediate: true },
)
onBeforeUnmount(() => ctrl?.abort())
defineExpose({ reload: () => load(true) })
</script>

<template>
  <div class="kpi rounded-xl border bg-card text-card-foreground shadow-sm">
    <div class="p-4">
      <div v-if="loading && !entries.length" class="flex items-center justify-center gap-2 py-8 text-sm text-muted-foreground"><Icon name="LoaderCircle" :size="16" class="animate-spin" />{{ t('modulePage.loadingHistory') }}</div>
      <p v-else-if="!entries.length && !failed" class="py-8 text-center text-sm text-muted-foreground">{{ t('modulePage.noHistory') }}</p>
      <ol v-if="entries.length" class="relative grid gap-4 before:absolute before:bottom-2 before:left-[13px] before:top-2 before:w-px before:bg-border">
        <li v-for="(h, i) in entries" :key="i" class="relative flex gap-3">
          <span class="relative z-[1] grid h-7 w-7 shrink-0 place-items-center rounded-full border bg-card text-muted-foreground"><Icon :name="h.icon ?? 'History'" :size="13" /></span>
          <div class="min-w-0 text-sm"><p><span class="font-medium">{{ h.who }}</span> {{ h.what }}</p><p v-if="h.detail" class="text-xs text-muted-foreground">{{ h.detail }}</p><p class="text-xs text-muted-foreground tnum">{{ h.when }}</p></div>
        </li>
      </ol>
      <div v-if="failed" class="mt-4 flex items-center justify-center gap-2 text-sm text-destructive"><Icon name="CircleAlert" :size="15" />{{ t('modulePage.historyFailed') }}<Button variant="outline" size="sm" @click="load(!entries.length)">{{ t('modulePage.retry') }}</Button></div>
      <div v-else-if="entries.length" class="mt-4 flex justify-center"><Button v-if="hasMore" variant="outline" size="sm" :disabled="loading" @click="load()"><Icon :name="loading ? 'LoaderCircle' : 'ChevronDown'" :size="14" :class="loading && 'animate-spin'" />{{ t('modulePage.loadOlder') }}</Button><p v-else class="text-xs text-muted-foreground">{{ t('modulePage.everything') }}</p></div>
    </div>
  </div>
</template>
