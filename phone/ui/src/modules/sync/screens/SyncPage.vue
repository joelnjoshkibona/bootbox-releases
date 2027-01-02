<script setup lang="ts">
import { toast } from '@/components/app/toast'
import { Icon } from '@/components/ui/icon'
import { ApiError } from '@/app/lib/api'
import { IS_APP } from '@/app/lib/native'
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { DATA_MODE } from '@/app/data'
import { local } from '@/app/data/local'
import { sendPieces } from '@/app/data/pieces'
import { ask } from '@/app/lib/confirm'
import { connection } from '@/app/lib/connection'
import { go } from '@/app/lib/nav'
import { moduleTitle } from '@/app/modules'
import { decide, freshCopy, refreshState, runSync, syncState, unsentCount, waitingByModule, type QueueItem } from '@/app/sync/sync'
import { ago } from '@/app/sync/when'
import Btn from '@/components/ui/Btn.vue'
import Header from '@/components/ui/Header.vue'

/**
 * Sync (prototype SyncPage): how this app keeps its data, Sync now, what waits, what changed in two places, what
 * couldn't be sent and why (Send again, Throw it away), and what is kept on this phone. In on-the-phone mode it is
 * Data and backups: Back up now (to a file, shared to where the user keeps it), Restore from a file, the last backup.
 * what waits is grouped per module with its count, and Download a fresh copy starts again from the server.
 */
const { t } = useI18n()
const p = computed(() => syncState.phone)
const onPhone = DATA_MODE === 'phone'
const busy = ref(false)
const picker = ref<HTMLInputElement | null>(null)
const opLabel = (q: QueueItem) => t(`phone.sync.op.${q.op}`, { what: q.title, module: moduleTitle(q.module, t) })
const timeOf = (iso: string) => new Date(iso.replace(' ', 'T') + (iso.includes('Z') || iso.includes('+') ? '' : 'Z')).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })

async function syncNow() {
  await runSync()
  const did = syncState.last
  if (!did) return
  if (did.offline) toast(t('phone.sync.noSignalToast'), '', 'WifiOff')
  // nothing went either way: say it is up to date, not "0 sent, 0 came in" (it may have sent by itself just before)
  else if (!did.sent && !did.came && !(did.conflicts + did.refused)) toast(t('phone.sync.upToDate'), '', 'Check')
  else toast(t('phone.sync.doneToast', { sent: did.sent, came: did.came }), did.conflicts + did.refused ? t('phone.sync.troubleN', { n: did.conflicts + did.refused }, did.conflicts + did.refused) : '', 'Check')
}
/* one group per module, each with its count; a group opens to its changes (all open at first). */
const groups = computed(() => waitingByModule(p.value.waiting))
const closed = ref(new Set<string>())
function toggle(module: string) {
  const next = new Set(closed.value)
  if (next.has(module)) next.delete(module)
  else next.add(module)
  closed.value = next
}

/* Download a fresh copy. With changes not yet sent the page asks: send them first, throw them away, or cancel. */
const choosing = ref(false)
const refreshing = ref(false)
async function fresh(discard = false) {
  if (!discard && unsentCount() > 0 && !choosing.value) {
    choosing.value = true
    return
  }
  if (discard) {
    const n = unsentCount()
    const yes = await ask({ title: t('phone.sync.fresh.throwTitle', { n }, n), text: t('phone.sync.fresh.throwText'), action: t('phone.sync.fresh.throw'), tone: 'destructive', cancel: t('phone.sync.keepIt') })
    if (!yes) return
  }
  choosing.value = false
  refreshing.value = true
  try {
    const result = await freshCopy(discard)
    if (result === 'done') toast(t('phone.sync.fresh.done'), t('phone.sync.fresh.doneN', { n: syncState.last?.came ?? 0 }, syncState.last?.came ?? 0), 'RefreshCw')
    else if (result === 'unsent') toast(t('phone.sync.fresh.unsent'), '', 'CircleAlert')
    else toast(t('phone.sync.noSignalToast'), '', 'WifiOff')
  } finally {
    refreshing.value = false
  }
}

async function retry(q: QueueItem) {
  await decide(q.ulid, 'retry')
  if (syncState.phone.refused.some((r) => r.ulid === q.ulid)) toast(t('phone.sync.stillRefused'), '', 'CircleAlert')
}
async function drop(q: QueueItem) {
  const yes = await ask({ title: t('phone.sync.dropTitle'), text: t('phone.sync.dropText', { what: opLabel(q) }), action: t('phone.sync.drop'), tone: 'destructive', cancel: t('phone.sync.keepIt') })
  if (!yes) return
  await decide(q.ulid, 'discard')
  toast(t('phone.sync.dropped'), '', 'Trash2')
}

async function backup() {
  busy.value = true
  try {
    const made = await local<{ name: string; url: string }>('/backup', { method: 'POST', body: { share: IS_APP } })
    if (!IS_APP) {
      const a = Object.assign(document.createElement('a'), { href: made.url, download: made.name })
      a.click()
    }
    await refreshState()
    toast(t('phone.sync.backedUp'), made.name, 'HardDriveDownload')
  } finally {
    busy.value = false
  }
}
async function restore(e: Event) {
  const file = (e.target as HTMLInputElement).files?.[0]
  ;(e.target as HTMLInputElement).value = ''
  if (!file) return
  const yes = await ask({ title: t('phone.sync.restoreTitle'), text: t('phone.sync.restoreText', { name: file.name }), action: t('phone.sync.restore'), tone: 'destructive', cancel: t('phone.sync.keepIt') })
  if (!yes) return
  busy.value = true
  try {
    const done = await local<{ records: number }>('/restore', { method: 'POST', body: { key: await sendPieces(file), size: file.size } })
    await refreshState()
    toast(t('phone.sync.restored', { n: done.records }, done.records), '', 'Check')
  } catch (err) {
    toast(err instanceof ApiError ? (Object.values(err.errors)[0]?.[0] ?? err.message) : t('phone.common.loadFailed'), '', 'CircleAlert')
  } finally {
    busy.value = false
  }
}
onMounted(() => void refreshState().catch(() => undefined))
</script>

<template>
  <div class="flex min-h-0 flex-1 flex-col">
    <Header :title="onPhone ? t('phone.sync.backupsTitle') : t('phone.sync.title')" pushed hide-search />
    <div class="scroll min-h-0 flex-1 overflow-y-auto px-4 pt-4" :style="{ paddingBottom: 'calc(32px + var(--sa-bottom))' }" data-testid="sync-page">
      <div class="rounded-xl border bg-card p-4">
        <p class="text-xs text-muted-foreground">{{ t('phone.sync.howKept') }}</p>
        <p class="mt-0.5 text-sm font-semibold">{{ t(`phone.sync.mode.${DATA_MODE}`) }}</p>
        <template v-if="!onPhone">
          <!-- what is true now: changes waiting say so first (not "Synced just now" with two waiting); when it last synced under it -->
          <p class="mt-3 text-2xl font-bold tracking-tight tnum" data-testid="sync-heading">{{ syncState.running ? t('phone.sync.syncing') : p.waiting.length ? t('phone.sync.waitingN', { n: p.waiting.length }, p.waiting.length) : p.last_synced_at ? t('phone.sync.synced', { when: ago(p.last_synced_at, t) }) : t('phone.sync.notSyncedYet') }}</p>
          <p v-if="p.waiting.length && !syncState.running" class="text-xs text-muted-foreground">{{ p.last_synced_at ? t('phone.sync.synced', { when: ago(p.last_synced_at, t) }) : t('phone.sync.notSyncedYet') }}</p>
          <p class="text-xs text-muted-foreground">{{ connection.lost ? t('phone.sync.noSignalNow') : t('phone.sync.byItself') }}</p>
          <div class="mt-3"><Btn full :disabled="syncState.running" @click="syncNow">{{ syncState.running ? t('phone.sync.syncing') : t('phone.sync.now') }}</Btn></div>
        </template>
        <template v-else>
          <p class="mt-2 text-sm text-muted-foreground">{{ t('phone.sync.onlyCopy') }}</p>
          <p class="mt-3 text-sm">{{ t('phone.sync.lastBackupLabel') }} <b data-testid="last-backup">{{ ago(p.last_backup_at, t) }}</b></p>
          <div class="mt-3 grid gap-2">
            <Btn full :disabled="busy" @click="backup">{{ t('phone.sync.backUpNow') }}</Btn>
            <Btn full v="outline" :disabled="busy" @click="picker?.click()">{{ t('phone.sync.restoreFromFile') }}</Btn>
            <input ref="picker" type="file" accept="application/json,.json" class="hidden" data-testid="restore-file" @change="restore" />
          </div>
        </template>
      </div>

      <template v-if="!onPhone">
        <template v-if="p.conflicts.length">
          <h2 class="mb-2 mt-6 px-1 text-base font-semibold text-warning">{{ t('phone.sync.conflictsTitle', { n: p.conflicts.length }) }}</h2>
          <ul class="divide-y rounded-xl border border-warning/40 bg-card" data-testid="sync-conflicts">
            <li v-for="q in p.conflicts" :key="q.ulid"><button type="button" class="press flex w-full items-center gap-3 px-4 py-3 text-left" @click="go(`/sync/conflict/${q.ulid}`)"><Icon name="GitCompare" :size="17" class="shrink-0 text-warning" /><span class="min-w-0 flex-1 break-words text-sm font-medium">{{ opLabel(q) }}</span><Icon name="ChevronRight" :size="18" class="text-muted-foreground" /></button></li>
          </ul>
        </template>

        <h2 class="mb-2 mt-6 px-1 text-base font-semibold">{{ t('phone.sync.waitingTitle', { n: p.waiting.length }) }}</h2>
        <p v-if="!p.waiting.length && !p.conflicts.length && !p.refused.length" class="rounded-xl border border-dashed p-4 text-center text-sm text-muted-foreground">{{ t('phone.sync.nothingWaitingLong') }}</p>
        <div v-else class="divide-y rounded-xl border bg-card" data-testid="sync-waiting">
          <section v-for="g in groups" :key="g.module" :data-testid="`waiting-${g.module}`">
            <button type="button" class="press flex w-full items-center gap-3 px-4 py-3 text-left" :aria-expanded="!closed.has(g.module)" @click="toggle(g.module)">
              <span class="min-w-0 flex-1 break-words text-sm font-semibold">{{ moduleTitle(g.module, t) }}</span>
              <span class="rounded-full bg-muted px-2 py-0.5 text-xs font-semibold tnum" data-testid="waiting-count">{{ g.items.length }}</span>
              <Icon :name="closed.has(g.module) ? 'ChevronDown' : 'ChevronUp'" :size="17" class="text-muted-foreground" />
            </button>
            <ul v-if="!closed.has(g.module)" class="border-t">
              <li v-for="q in g.items" :key="q.ulid" class="flex items-center gap-3 px-4 py-2.5 pl-8"><Icon :name="{ delete: 'Trash2', create: 'Plus', edit: 'Pencil', action: 'Zap', attach: 'Paperclip' }[q.op]" :size="16" class="shrink-0 text-muted-foreground" /><span class="min-w-0 flex-1 break-words text-sm">{{ opLabel(q) }}</span><span class="text-xs text-muted-foreground tnum">{{ timeOf(q.created_at) }}</span></li>
            </ul>
          </section>
        </div>

        <template v-if="p.refused.length">
          <h2 class="mb-2 mt-6 px-1 text-base font-semibold text-destructive">{{ t('phone.sync.refusedTitle', { n: p.refused.length }) }}</h2>
          <ul class="divide-y rounded-xl border border-destructive/30 bg-card" data-testid="sync-failed">
            <li v-for="q in p.refused" :key="q.ulid" class="px-4 py-3">
              <div class="flex items-center gap-3"><Icon name="CircleAlert" :size="17" class="shrink-0 text-destructive" /><span class="min-w-0 flex-1 break-words text-sm font-medium">{{ opLabel(q) }}</span></div>
              <p class="mt-1 pl-8 text-xs text-muted-foreground">{{ q.reason }}</p>
              <div class="mt-2 flex gap-2 pl-8"><Btn size="md" v="outline" @click="retry(q)">{{ t('phone.sync.sendAgain') }}</Btn><Btn size="md" v="ghost" @click="drop(q)">{{ t('phone.sync.drop') }}</Btn></div>
            </li>
          </ul>
        </template>
      </template>

      <h2 class="mb-2 mt-6 px-1 text-base font-semibold">{{ t('phone.sync.keptTitle') }}</h2>
      <p v-if="!p.kept.length" class="rounded-xl border border-dashed p-4 text-center text-sm text-muted-foreground">{{ t('phone.sync.keptNothing') }}</p>
      <ul v-else class="divide-y rounded-xl border bg-card" data-testid="sync-kept">
        <li v-for="k in p.kept" :key="k.module" class="flex items-center justify-between gap-3 px-4 py-3 text-sm"><span>{{ moduleTitle(k.module, t) }}</span><span class="text-right text-xs text-muted-foreground">{{ t('phone.sync.recordsN', { n: k.records }, k.records) }}</span></li>
      </ul>
      <p v-if="!onPhone" class="mt-3 px-1 text-xs text-muted-foreground">{{ t('phone.sync.serverChecks') }}</p>

      <template v-if="!onPhone">
        <h2 class="mb-2 mt-6 px-1 text-base font-semibold">{{ t('phone.sync.fresh.title') }}</h2>
        <div class="rounded-xl border bg-card p-4" data-testid="fresh-copy">
          <p class="text-sm text-muted-foreground">{{ t('phone.sync.fresh.help') }}</p>
          <template v-if="choosing">
            <p class="mt-3 text-sm font-semibold" data-testid="fresh-unsent">{{ t('phone.sync.fresh.unsentN', { n: unsentCount() }, unsentCount()) }}</p>
            <div class="mt-3 grid gap-2">
              <Btn full :disabled="refreshing" @click="fresh()">{{ t('phone.sync.fresh.sendFirst') }}</Btn>
              <Btn full v="outline" :disabled="refreshing" @click="fresh(true)">{{ t('phone.sync.fresh.throw') }}</Btn>
              <Btn full v="ghost" :disabled="refreshing" @click="choosing = false">{{ t('phone.sync.keepIt') }}</Btn>
            </div>
          </template>
          <div v-else class="mt-3"><Btn full v="outline" :disabled="refreshing || syncState.running || connection.lost" @click="fresh()">{{ refreshing ? t('phone.sync.syncing') : t('phone.sync.fresh.button') }}</Btn></div>
          <p v-if="connection.lost" class="mt-2 text-xs text-muted-foreground">{{ t('phone.sync.fresh.needsSignal') }}</p>
        </div>
      </template>
    </div>
  </div>
</template>
