<script setup lang="ts">
import { intl } from '@/app/i18n'
import { Icon } from '@/components/ui/icon'
import Btn from '@/components/ui/Btn.vue'
import Sheet from '@/components/ui/Sheet.vue'
import { toast } from '@/components/app/toast'
import { ask } from '@/app/lib/confirm'
import { clearLog, collect, exportLog, readLog, type Level, type LogLine } from '@/app/device/log'
import { reports } from '@/app/device/reports'
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

/**
 * The app's log (the phone kit's Logs sheet): what happened on this phone, kept here, sent nowhere unless the user shares it.
 * Counts of entries and errors, filter chips with counts for level, day and area, lines grouped by day (time, level, area,
 * message), Clear and Export and share. Never shows personal content: the app never writes any.
 * While it is open it refreshes itself every few seconds (new lines appear at the top), first collecting what native code
 * kept apart, so a text received or a restart shows up without closing and opening the sheet.
 */
const props = defineProps<{ open: boolean }>()
const emit = defineEmits<{ close: [] }>()
const { t } = useI18n()

const lines = ref<LogLine[]>([])
const total = ref(0)
const errors = ref(0)
const loading = ref(false)
const level = ref<Level | ''>('')
const day = ref('')
const area = ref('')

const REFRESH_MS = 3000
let timer: ReturnType<typeof setTimeout> | undefined

/** quiet: a background refresh, which keeps the lines on screen instead of showing the loading state. */
async function load(quiet = false) {
  if (!quiet) loading.value = true
  try {
    if (quiet) await collect()
    const r = await readLog({ limit: 800 })
    lines.value = r.lines
    total.value = r.total
    errors.value = r.errors
  } catch {
    // the next refresh tries again
  } finally {
    loading.value = false
  }
}

function stop() {
  clearTimeout(timer)
  timer = undefined
}

/** One refresh at a time, the next only after this one has finished, and none while the app is in the background. */
function schedule() {
  stop()
  timer = setTimeout(async () => {
    if (!props.open) return
    if (document.visibilityState === 'visible') await load(true)
    if (props.open) schedule()
  }, REFRESH_MS)
}

watch(
  () => props.open,
  (o) => {
    if (o) {
      void load().then(() => props.open && schedule())
    } else {
      stop()
    }
  },
  { immediate: true },
)
onBeforeUnmount(stop)

const LEVELS: Level[] = ['E', 'W', 'I', 'D']
const count = (pred: (l: LogLine) => boolean) => lines.value.filter(pred).length
const days = computed(() => [...new Set(lines.value.map((l) => l.day))].sort().reverse())
const areas = computed(() => [...new Set(lines.value.map((l) => l.tag))].sort())
const shown = computed(() => lines.value.filter((l) => (!level.value || l.level === level.value) && (!day.value || l.day === day.value) && (!area.value || l.tag === area.value)))
/** Newest day first; inside a day, newest line first. */
const grouped = computed(() => {
  const by = new Map<string, LogLine[]>()
  for (const l of [...shown.value].reverse()) (by.get(l.day) ?? by.set(l.day, []).get(l.day)!).push(l)
  return [...by.entries()]
})
const toggleLevel = (l: Level) => (level.value = level.value === l ? '' : l)
const toggleDay = (d: string) => (day.value = day.value === d ? '' : d)
const toggleArea = (a: string) => (area.value = area.value === a ? '' : a)
const dayName = (iso: string) => new Date(`${iso}T00:00:00`).toLocaleDateString(intl(), { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' })

async function clear() {
  if (!(await ask({ title: t('phone.log.clearTitle'), text: t('phone.log.clearBody'), action: t('phone.log.clear'), tone: 'destructive' }))) return
  await clearLog()
  await load()
  toast(t('phone.log.cleared'), '', 'CircleCheck')
}
async function share() {
  if (await exportLog()) toast(t('phone.log.exported'), t('phone.log.exportedSub'), 'CircleCheck')
  else toast(t('phone.log.exportFailed'), t('phone.log.exportFailedSub'), 'TriangleAlert')
}
const LEVEL_CLASS: Record<Level, string> = { E: 'text-destructive', W: 'text-warning', I: 'text-muted-foreground', D: 'text-muted-foreground/70' }
</script>

<template>
  <Sheet :open="open" :title="t('phone.log.title')" :sub="t(reports.mode === 'manual' ? 'phone.log.sub' : 'phone.log.rowSubReports')" tall @close="emit('close')">
    <div class="grid gap-3 px-4 pb-4" data-testid="app-log">
      <p class="text-xs text-muted-foreground" data-testid="log-counts">{{ t('phone.log.counts', { n: total, e: errors }, total) }}</p>

      <div class="grid gap-2">
        <div class="flex flex-wrap gap-1.5" role="group" :aria-label="t('phone.log.level')">
          <button v-for="l in LEVELS" :key="l" type="button" class="press rounded-full border px-2.5 py-1 text-xs" :class="level === l ? 'border-primary bg-primary/10 font-medium text-primary' : 'bg-card'" :aria-pressed="level === l" :data-testid="`log-level-${l}`" @click="toggleLevel(l)">
            {{ t(`phone.log.levels.${l}`) }} <span class="tnum text-muted-foreground">{{ count((x) => x.level === l) }}</span>
          </button>
        </div>
        <div v-if="days.length > 1" class="flex flex-wrap gap-1.5" role="group" :aria-label="t('phone.log.day')">
          <button v-for="d in days.slice(0, 7)" :key="d" type="button" class="press rounded-full border px-2.5 py-1 text-xs" :class="day === d ? 'border-primary bg-primary/10 font-medium text-primary' : 'bg-card'" :aria-pressed="day === d" @click="toggleDay(d)">
            {{ dayName(d) }} <span class="tnum text-muted-foreground">{{ count((x) => x.day === d) }}</span>
          </button>
        </div>
        <div class="flex flex-wrap gap-1.5" role="group" :aria-label="t('phone.log.area')">
          <button v-for="a in areas" :key="a" type="button" class="press rounded-full border px-2.5 py-1 text-xs" :class="area === a ? 'border-primary bg-primary/10 font-medium text-primary' : 'bg-card'" :aria-pressed="area === a" :data-testid="`log-area-${a}`" @click="toggleArea(a)">
            {{ a }} <span class="tnum text-muted-foreground">{{ count((x) => x.tag === a) }}</span>
          </button>
        </div>
      </div>

      <p v-if="loading" class="py-6 text-center text-sm text-muted-foreground">{{ t('phone.log.loading') }}</p>
      <p v-else-if="!shown.length" class="py-6 text-center text-sm text-muted-foreground" data-testid="log-empty">{{ lines.length ? t('phone.log.noMatch') : t('phone.log.empty') }}</p>
      <div v-for="[d, rows] in grouped" :key="d" class="overflow-hidden rounded-xl border bg-card" data-testid="log-day">
        <h3 class="border-b bg-muted/40 px-3 py-1.5 text-xs font-semibold text-muted-foreground">{{ dayName(d) }}</h3>
        <ul class="divide-y font-mono text-[11px] leading-snug">
          <li v-for="(l, i) in rows" :key="`${l.stamp}-${i}`" class="flex gap-2 px-3 py-1.5" data-testid="log-line">
            <span class="tnum shrink-0 text-muted-foreground">{{ l.clock }}</span>
            <span class="w-3 shrink-0 font-semibold" :class="LEVEL_CLASS[l.level]">{{ l.level }}</span>
            <span class="w-12 shrink-0 break-words text-muted-foreground">{{ l.tag }}</span>
            <span class="min-w-0 flex-1 whitespace-pre-wrap break-words">{{ l.message }}</span>
          </li>
        </ul>
      </div>
    </div>
    <template #footer>
      <div class="flex gap-2">
        <Btn v="outline" class="flex-1" data-testid="log-clear" @click="clear"><Icon name="Trash2" :size="15" />{{ t('phone.log.clear') }}</Btn>
        <Btn class="flex-1" data-testid="log-export" @click="share"><Icon name="Share2" :size="15" />{{ t('phone.log.export') }}</Btn>
      </div>
    </template>
  </Sheet>
</template>
