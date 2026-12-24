<script setup lang="ts">
import { intl } from '@/app/i18n'
import 'leaflet/dist/leaflet.css'
import L from 'leaflet'
import { IS_APP } from '@/app/lib/native'
import { computed, nextTick, onBeforeUnmount, onMounted, ref, shallowRef, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import Btn from '@/components/ui/Btn.vue'
import Header from '@/components/ui/Header.vue'
import Pill from '@/components/ui/Pill.vue'
import { Icon } from '@/components/ui/icon'
import { toast } from '@/components/app/toast'
import { ask } from '@/app/lib/confirm'
import { skipNextLock } from '@/app/lock/lock'
import { appLog } from '@/app/device/log'
import { dayLabel } from '@/app/lib/day'
import { dayRange, daysBack, distance, trail, type TrailDay, type TrailStatus } from '../trail'

/*
 * Where this phone was (kit prototype-phone TrailMap): recording on or off, then one day at a time on a map,
 * with the path, the stops, the start and the last point, in the phone's time zone. The map is Leaflet with
 * OpenStreetMap pictures: only the pictures come from the internet, the positions never leave the phone. Says so when the
 * pictures cannot load and when there is no trail yet. Delete the trail asks first. Coming back from Android's settings
 * or its permission dialog reads the state again.
 */
const { t, locale } = useI18n()
const status = ref<TrailStatus | null>(null)
const day = ref<TrailDay | null>(null)
const back = ref(0)
const busy = ref(false)
const failed = ref(false)
const tilesDown = ref(false)
const el = ref<HTMLElement | null>(null)
const map = shallowRef<L.Map | null>(null)
let layer: L.LayerGroup | null = null

const range = computed(() => dayRange(back.value))
const label = computed(() => dayLabel(range.value.start.toISOString(), t, locale.value))
const oldest = computed(() => daysBack(day.value?.first ?? status.value?.kept.first ?? null))
const empty = computed(() => !!day.value && day.value.path.length === 0)
const sub = computed(() => (!day.value ? '' : empty.value ? t('trail.day.none') : t('trail.day.summary', { distance: distance(day.value.meters, locale.value), n: day.value.stops.length }, day.value.stops.length)))
const time = (ms: number) => new Date(ms).toLocaleTimeString(intl(locale.value), { hour: '2-digit', minute: '2-digit' })
const minutes = (s: { arrived_at: number; left_at: number }) => Math.max(1, Math.round((s.left_at - s.arrived_at) / 60_000))

async function readStatus() {
  try {
    status.value = await trail.status()
  } catch {
    failed.value = true
  }
}
async function readDay() {
  try {
    day.value = await trail.day(range.value.from, range.value.to)
    failed.value = false
  } catch {
    failed.value = true
  }
  await nextTick()
  draw()
}

/* ---------- recording */
const state = computed<'browser' | 'missing' | 'ask' | 'off' | 'on'>(() => {
  const s = status.value
  if (!IS_APP) return 'browser'
  if (!s || !s.installed) return 'missing'
  if (!s.permissions?.location) return 'ask'
  return s.recording ? 'on' : 'off'
})
const needsAllTheTime = computed(() => state.value === 'on' && !status.value?.permissions?.all_the_time)

async function allowLocation() {
  // the prominent disclosure Google Play asks for, before Android's own question
  if (!(await ask({ title: t('trail.ask.title'), text: t('trail.ask.text', { product: t('shell.brand') }), action: t('trail.ask.action'), cancel: t('trail.ask.cancel') }))) return
  skipNextLock(300_000)
  status.value = await trail.permission(false)
}
async function allowAllTheTime() {
  const settings = (status.value?.permissions?.sdk ?? 0) >= 30
  if (!(await ask({ title: t('trail.allTime.title'), text: t(settings ? 'trail.allTime.textSettings' : 'trail.allTime.textDialog', { product: t('shell.brand') }), action: t('trail.allTime.action'), cancel: t('trail.ask.cancel') }))) return
  skipNextLock(300_000)
  status.value = await trail.permission(true)
}
async function start() {
  busy.value = true
  try {
    status.value = await trail.start(t)
    if (!status.value.recording) toast(t('trail.notStarted'), status.value.last_error ?? '', 'TriangleAlert')
  } finally {
    busy.value = false
  }
}
async function stop() {
  if (!(await ask({ title: t('trail.stopAsk.title'), text: t('trail.stopAsk.text'), action: t('trail.stopAsk.action'), cancel: t('trail.stopAsk.cancel') }))) return
  busy.value = true
  try {
    status.value = await trail.stop()
    await readDay()
  } finally {
    busy.value = false
  }
}
async function remove() {
  if (!(await ask({ title: t('trail.delete.title'), text: t('trail.delete.text'), action: t('trail.delete.action'), tone: 'destructive', cancel: t('trail.delete.cancel') }))) return
  status.value = await trail.remove()
  back.value = 0
  await readDay()
  toast(t('trail.delete.done'), '', 'Trash2')
}

/* ---------- the map */
const STYLE = { path: 'trail-path', stop: 'trail-stop', start: 'trail-start', last: 'trail-last', halo: 'trail-halo' }

function makeMap() {
  if (!el.value || map.value) return
  const m = L.map(el.value, { zoomControl: false, attributionControl: true, center: [0, 0], zoom: 2 })
  m.attributionControl.setPrefix(false)
  const tiles = L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '© <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors' })
  let loaded = 0
  tiles.on('tileload', () => {
    loaded++
    tilesDown.value = false
  })
  tiles.on('tileerror', () => {
    if (!loaded) tilesDown.value = true
  })
  tiles.addTo(m)
  layer = L.layerGroup().addTo(m)
  map.value = m
}

function draw() {
  makeMap()
  const m = map.value
  if (!m || !layer) return
  layer.clearLayers()
  const path = day.value?.path ?? []
  if (!path.length) return
  const pts = path.map((f) => L.latLng(f.lat, f.lng))
  L.polyline(pts, { className: STYLE.path, weight: 4, lineJoin: 'round', lineCap: 'round', interactive: false }).addTo(layer)
  for (const s of day.value?.stops ?? []) L.circleMarker([s.lat, s.lng], { className: STYLE.stop, radius: 8, weight: 3 }).bindTooltip(`${time(s.arrived_at)}–${time(s.left_at)}`).addTo(layer)
  L.circleMarker(pts[0], { className: STYLE.start, radius: 6, weight: 2.5 }).addTo(layer)
  const last = pts[pts.length - 1]
  L.circleMarker(last, { className: STYLE.halo, radius: 16, weight: 0, interactive: false }).addTo(layer)
  L.circleMarker(last, { className: STYLE.last, radius: 6, weight: 2.5 }).addTo(layer)
  m.invalidateSize()
  if (pts.length === 1) m.setView(last, 16)
  else m.fitBounds(L.latLngBounds(pts), { padding: [28, 28], maxZoom: 17 })
}
function center() {
  const path = day.value?.path ?? []
  if (map.value && path.length) map.value.setView([path[path.length - 1].lat, path[path.length - 1].lng], Math.max(map.value.getZoom(), 16))
}

watch(back, () => void readDay())

// back from Android's settings or its permission dialog (only the focus came back)
const onShow = () => !document.hidden && void readStatus()
onMounted(async () => {
  appLog.info('location', 'map opened')
  await readStatus()
  await readDay()
  document.addEventListener('visibilitychange', onShow)
  window.addEventListener('focus', onShow)
})
onBeforeUnmount(() => {
  document.removeEventListener('visibilitychange', onShow)
  window.removeEventListener('focus', onShow)
  map.value?.remove()
  map.value = null
})

const SECTION = 'mb-1.5 px-1 text-[11px] font-semibold uppercase tracking-wider text-muted-foreground'
</script>

<template>
  <div class="flex min-h-0 flex-1 flex-col">
    <Header :title="t('trail.title')" hide-search />
    <div class="scroll min-h-0 flex-1 overflow-y-auto">
      <div class="space-y-3 p-3" :style="{ paddingBottom: 'calc(32px + var(--sa-bottom))' }" data-testid="trail">
        <section class="rounded-xl border bg-card p-4" data-testid="trail-recording">
          <div class="flex items-start gap-3">
            <span :class="['grid h-10 w-10 shrink-0 place-items-center rounded-lg', state === 'on' ? 'bg-success/15 text-success' : 'bg-muted text-muted-foreground']"><Icon name="MapPin" :size="20" /></span>
            <div class="min-w-0 flex-1">
              <div class="flex items-start justify-between gap-2">
                <p class="font-semibold">{{ t('trail.recording') }}</p>
                <Pill v-if="state === 'on'" tone="success">{{ t('trail.on') }}</Pill>
                <Pill v-else-if="state === 'off' || state === 'ask'">{{ t('trail.off') }}</Pill>
              </div>
              <p class="mt-0.5 text-sm text-muted-foreground" data-testid="trail-state">{{ t(`trail.state.${state}`, { product: t('shell.brand') }) }}</p>
              <p v-if="state === 'on' && status?.last_fix_at" class="mt-1 text-sm">{{ t('trail.lastFix', { time: time(status.last_fix_at) }) }}</p>
            </div>
          </div>
          <div v-if="state === 'ask' || state === 'off' || state === 'on'" class="mt-3 flex justify-end">
            <Btn v-if="state === 'ask'" data-testid="trail-allow" @click="allowLocation">{{ t('trail.allow') }}</Btn>
            <Btn v-else-if="state === 'off'" :disabled="busy" data-testid="trail-start" @click="start">{{ t('trail.start') }}</Btn>
            <Btn v-else v="outline" :disabled="busy" data-testid="trail-stop" @click="stop">{{ t('trail.stop') }}</Btn>
          </div>
          <div v-if="needsAllTheTime" class="mt-3 rounded-lg border border-warning/40 bg-warning/10 p-3 text-sm" role="status" data-testid="trail-all-the-time">
            <p>{{ t('trail.allTime.needed', { product: t('shell.brand') }) }}</p>
            <div class="mt-2 flex justify-end"><Btn size="md" v="outline" @click="allowAllTheTime">{{ t('trail.allTime.action') }}</Btn></div>
          </div>
        </section>

        <div class="flex items-center justify-between rounded-xl border bg-card px-1.5 py-1">
          <button type="button" class="press grid h-9 w-9 place-items-center rounded-full disabled:opacity-30" :aria-label="t('trail.day.previous')" :disabled="back >= oldest" data-testid="trail-prev" @click="back++"><Icon name="ChevronLeft" :size="20" /></button>
          <div class="text-center">
            <p class="text-sm font-semibold" data-testid="trail-day">{{ label }}</p>
            <p class="text-xs text-muted-foreground" data-testid="trail-summary">{{ sub }}</p>
          </div>
          <button type="button" class="press grid h-9 w-9 place-items-center rounded-full disabled:opacity-30" :aria-label="t('trail.day.next')" :disabled="back === 0" data-testid="trail-next" @click="back--"><Icon name="ChevronRight" :size="20" /></button>
        </div>

        <div class="trail-map relative isolate overflow-hidden rounded-xl border bg-muted" style="height: 300px">
          <div ref="el" class="absolute inset-0" role="img" :aria-label="t('trail.mapLabel', { day: label })" data-testid="trail-map"></div>
          <div v-if="empty" class="absolute inset-0 z-[500] grid place-items-center bg-background/70 px-8 text-center" data-testid="trail-empty">
            <div>
              <span class="mx-auto grid h-12 w-12 place-items-center rounded-full bg-muted"><Icon name="Route" :size="22" class="text-muted-foreground" /></span>
              <p class="mt-3 text-sm font-semibold">{{ status?.kept.fixes ? t('trail.emptyDay.title') : t('trail.empty.title') }}</p>
              <p class="mt-1 text-xs text-muted-foreground">{{ status?.kept.fixes ? t('trail.emptyDay.text') : t('trail.empty.text') }}</p>
            </div>
          </div>
          <div v-if="tilesDown" class="absolute inset-x-2 top-2 z-[600] flex items-center gap-2 rounded-md bg-warning/15 px-2.5 py-1.5 text-xs text-warning backdrop-blur" role="status" data-testid="trail-tiles-down"><Icon name="WifiOff" :size="14" />{{ t('trail.noTiles') }}</div>
          <button v-if="!empty && day?.path.length" type="button" class="press absolute bottom-8 right-2 z-[600] grid h-9 w-9 place-items-center rounded-full border bg-background shadow" :aria-label="t('trail.center')" @click="center"><Icon name="LocateFixed" :size="18" /></button>
        </div>
        <p v-if="failed" class="px-1 text-sm text-destructive" role="alert">{{ t('trail.failed') }}</p>

        <div v-if="day?.stops.length">
          <p :class="SECTION">{{ t('trail.stops') }}</p>
          <div class="overflow-hidden rounded-xl border bg-card" data-testid="trail-stops">
            <div v-for="(s, i) in day.stops" :key="s.arrived_at" :class="['flex items-center gap-3 px-3.5 py-2.5', i ? 'border-t' : '']">
              <span class="grid h-8 w-8 place-items-center rounded-full bg-primary/10 text-primary"><Icon name="MapPin" :size="16" /></span>
              <span class="min-w-0 flex-1">
                <span class="block text-sm font-medium">{{ t('trail.stopN', { n: i + 1 }) }}</span>
                <span class="block text-xs text-muted-foreground tabular-nums">{{ t('trail.stopTimes', { from: time(s.arrived_at), to: time(s.left_at), n: minutes(s) }, minutes(s)) }}</span>
              </span>
            </div>
          </div>
        </div>

        <p class="px-1 text-xs text-muted-foreground">{{ t('trail.private') }}</p>
        <p v-if="status?.kept.fixes" class="px-1 text-xs text-muted-foreground" data-testid="trail-kept">{{ t('trail.kept', { n: status.kept.fixes, since: new Date(status.kept.first ?? Date.now()).toLocaleDateString(intl(locale), { day: 'numeric', month: 'long' }) }, status.kept.fixes) }}</p>
        <Btn full v="destructive-outline" :disabled="!status?.kept.fixes" data-testid="trail-delete" @click="remove">{{ t('trail.delete.button') }}</Btn>
      </div>
    </div>
  </div>
</template>

<style>
/* colors from the theme (a token holding an HSL triplet needs hsl(var(--x))); Leaflet draws SVG paths, so classes */
.trail-map .trail-path { stroke: hsl(var(--primary)); fill: none; }
.trail-map .trail-stop { stroke: hsl(var(--primary)); fill: hsl(var(--background)); fill-opacity: 1; }
.trail-map .trail-start { stroke: hsl(var(--background)); fill: hsl(var(--muted-foreground)); fill-opacity: 1; }
.trail-map .trail-last { stroke: hsl(var(--background)); fill: hsl(var(--primary)); fill-opacity: 1; }
.trail-map .trail-halo { fill: hsl(var(--primary)); fill-opacity: 0.2; }
.trail-map .leaflet-container { background: hsl(var(--muted)); font: inherit; }
.trail-map .leaflet-control-attribution { font-size: 10px; background: hsl(var(--background) / 0.8); color: hsl(var(--muted-foreground)); }
.trail-map .leaflet-control-attribution a { color: inherit; }
/* dark mode: the map pictures are inverted, the drawing on top keeps its colors */
:root[data-theme='dark'] .trail-map .leaflet-tile-pane { filter: invert(1) hue-rotate(180deg) brightness(0.95) contrast(0.9); }
@media (prefers-color-scheme: dark) {
  :root:not([data-theme='light']) .trail-map .leaflet-tile-pane { filter: invert(1) hue-rotate(180deg) brightness(0.95) contrast(0.9); }
}
</style>
