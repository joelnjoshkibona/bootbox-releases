<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { Button } from '@/components/ui/button'
import { DropdownMenu, type MenuItem } from '@/components/ui/dropdown-menu'
import { Icon } from '@/components/ui/icon'
import { Num } from '@/components/app/motion'

/*
 * Tabs (prototype Tabs). Keyboard is the WAI-ARIA tabs pattern: ← → move and open, Home and End go to the ends,
 * and only the open tab is in the Tab order, so Tab moves into the content. Too many to fit: the strip shows
 * the tabs that fit whole, in order, and always the open one; a More menu lists every tab with its count. No tab is ever
 * cut in half at the edge (a half label under a fade read as broken on a phone). Should even that not fit (one very long
 * label), the strip scrolls sideways with faded edges, as before. The active pill slides to the chosen tab (180ms) instead of jumping,
 * and counts move to their new value. The pill is placed without motion on first render, on resize and once the web
 * fonts are in. With `wrap`, a strip on a screen 640px or wider wraps onto a second row instead (every tab in view, no
 * More): Settings, whose tabs are few and read as one set.
 */
const props = defineProps<{ modelValue?: string; items: { value: string; label: string; count?: number | null }[]; full?: boolean; wrap?: boolean }>()
const emit = defineEmits<{ 'update:modelValue': [value: string] }>()
const { t } = useI18n()

const list = ref<HTMLElement | null>(null)
const pill = reactive({ left: 0, top: 0, width: 0, height: 0, shown: false, anim: false })
const fade = reactive({ l: false, r: false })
const overflow = ref(false)
const root = ref<HTMLElement | null>(null)
/** The tabs left out of the strip (they are in More): by value. */
const hidden = ref<Set<string>>(new Set())
/** Each tab's own width, measured while it was in the strip. */
const widths = new Map<string, number>()
const MORE_W = 44 // the More button (an icon below sm) and the gap before it
/** A screen 640px or wider, where a `wrap` strip wraps instead of scrolling. */
const wide = ref(typeof window !== 'undefined' && !!window.matchMedia?.('(min-width: 640px)').matches)
const wrapping = computed(() => !!props.wrap && wide.value)

function place(animate: boolean) {
  const el = list.value?.querySelector<HTMLElement>('[role=tab][aria-selected=true]')
  if (!el) {
    pill.shown = false
    return
  }
  pill.anim = animate && pill.shown
  Object.assign(pill, { left: el.offsetLeft, top: el.offsetTop, width: el.offsetWidth, height: el.offsetHeight, shown: true })
}
/** The room the strip has: its container's content width. */
function room(): number {
  const box = root.value?.parentElement
  if (!box) return Infinity
  const cs = getComputedStyle(box)
  return box.clientWidth - parseFloat(cs.paddingLeft || '0') - parseFloat(cs.paddingRight || '0')
}
/** Which tabs fit whole: in order while they fit, and the open one always (in place of the last that fitted). */
function fit() {
  const s = list.value
  if (!s || props.full) return
  if (wrapping.value) {
    if (hidden.value.size) hidden.value = new Set()
    return
  }
  for (const b of s.querySelectorAll<HTMLElement>('[role=tab]')) if (b.offsetWidth) widths.set(b.dataset.value ?? '', b.offsetWidth)
  const all = props.items.map((x) => x.value)
  const total = all.reduce((a, v) => a + (widths.get(v) ?? 0), 8) // the strip's padding
  const space = room()
  if (total <= space || all.some((v) => !widths.has(v))) {
    if (hidden.value.size) hidden.value = new Set()
    return
  }
  const budget = space - MORE_W
  const open = props.modelValue ?? all[0]
  const shown: string[] = []
  let used = 8
  for (const v of all) {
    const w = widths.get(v) ?? 0
    if (used + w > budget) break
    shown.push(v)
    used += w
  }
  if (!shown.includes(open)) {
    while (shown.length && used + (widths.get(open) ?? 0) > budget) used -= widths.get(shown.pop()!) ?? 0
    shown.push(open)
  }
  const next = new Set(all.filter((v) => !shown.includes(v)))
  if ([...next].join() !== [...hidden.value].join()) hidden.value = next
}
function measure() {
  const s = list.value
  if (!s) return
  fade.l = !wrapping.value && s.scrollLeft > 2
  fade.r = !wrapping.value && s.scrollLeft + s.clientWidth < s.scrollWidth - 2
  overflow.value = !props.full && !wrapping.value && (hidden.value.size > 0 || s.scrollWidth > s.clientWidth + 2)
}
/** Fit the tabs, then measure and place the pill once the strip has its new tabs. */
function settle(animate: boolean) {
  fit()
  void nextTick(() => {
    reveal()
    measure()
    place(animate)
  })
}
/** The open tab always scrolls into view (24px clear of the faded edge). */
function reveal() {
  const s = list.value
  const b = s?.querySelector<HTMLElement>('[role=tab][aria-selected=true]')
  if (!s || !b || props.full) return
  const l = b.offsetLeft
  const r = l + b.offsetWidth
  if (l < s.scrollLeft + 24) s.scrollLeft = Math.max(0, l - 24)
  else if (r > s.scrollLeft + s.clientWidth - 24) s.scrollLeft = r - s.clientWidth + 24
}
watch(
  () => props.modelValue,
  () => void nextTick(() => settle(true)),
)
watch(
  () => props.items.map((x) => `${x.value}:${x.label}:${x.count ?? ''}`).join(),
  () => {
    // new labels or counts: every tab in the strip once, to measure them again
    widths.clear()
    hidden.value = new Set()
    void nextTick(() => settle(false))
  },
)
let ro: ResizeObserver | null = null
let mq: MediaQueryList | null = null
const onWide = (e: MediaQueryListEvent) => {
  wide.value = e.matches
  void nextTick(() => settle(false))
}
onMounted(() => {
  mq = typeof window !== 'undefined' && window.matchMedia ? window.matchMedia('(min-width: 640px)') : null
  mq?.addEventListener?.('change', onWide)
  settle(false)
  void document.fonts?.ready.then(() => {
    widths.clear()
    hidden.value = new Set()
    void nextTick(() => settle(false))
  })
  if (typeof ResizeObserver !== 'undefined' && list.value) {
    ro = new ResizeObserver(() => settle(false))
    ro.observe(list.value)
    if (root.value?.parentElement) ro.observe(root.value.parentElement)
  }
})
onBeforeUnmount(() => {
  ro?.disconnect()
  mq?.removeEventListener?.('change', onWide)
})

function onKey(e: KeyboardEvent) {
  const n = props.items.length
  if (!n) return
  const i = Math.max(0, props.items.findIndex((x) => x.value === props.modelValue))
  const j = e.key === 'ArrowRight' ? (i + 1) % n : e.key === 'ArrowLeft' ? (i - 1 + n) % n : e.key === 'Home' ? 0 : e.key === 'End' ? n - 1 : null
  if (j === null) return
  e.preventDefault()
  emit('update:modelValue', props.items[j].value)
  void nextTick(() => list.value?.querySelectorAll<HTMLElement>('[role=tab]')[j]?.focus())
}

const moreItems = computed<MenuItem[]>(() => props.items.map((x) => ({ id: x.value, label: x.count != null ? `${x.label} · ${x.count}` : x.label, checked: x.value === props.modelValue })))
</script>

<template>
  <div ref="root" :class="full ? 'w-full' : 'flex min-w-0 max-w-full items-center gap-1'">
    <div :class="full ? '' : 'relative min-w-0'">
      <div
        ref="list"
        role="tablist"
        :class="['relative items-center rounded-lg bg-muted p-1 text-muted-foreground', full ? 'grid h-9 w-full' : wrapping ? 'flex max-w-full flex-wrap gap-y-1' : 'tabs-scroll inline-flex h-9 max-w-full overflow-x-auto']"
        :style="full ? `grid-template-columns:repeat(${items.length},minmax(0,1fr))` : ''"
        @scroll="measure"
        @keydown="onKey"
      >
        <span v-if="pill.shown" :class="['tab-ind', pill.anim && 'tab-ind-anim']" :style="{ left: `${pill.left}px`, top: `${pill.top}px`, width: `${pill.width}px`, height: `${pill.height}px` }" aria-hidden="true" data-tab-ind></span>
        <button
          v-for="x in items"
          v-show="!hidden.has(x.value)"
          :key="x.value"
          type="button"
          role="tab"
          :data-value="x.value"
          :aria-selected="modelValue === x.value"
          :tabindex="modelValue === x.value || (!modelValue && x === items[0]) ? 0 : -1"
          :class="['relative z-[1] inline-flex items-center justify-center gap-1.5 whitespace-nowrap rounded-md px-3 py-1 text-sm font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring', modelValue === x.value ? 'text-foreground' : 'hover:text-foreground', modelValue === x.value && !pill.shown && 'bg-background shadow']"
          @click="emit('update:modelValue', x.value)"
        >
          {{ x.label }}<span v-if="x.count != null" class="tnum rounded-full bg-muted-foreground/15 px-1.5 text-[11px] leading-4"><Num :value="x.count" /></span>
        </button>
      </div>
      <span v-if="fade.l && !full" class="pointer-events-none absolute inset-y-0 left-0 z-[2] w-8 rounded-l-lg bg-gradient-to-r from-muted to-transparent" aria-hidden="true" data-tabs-fade="left"></span>
      <span v-if="fade.r && !full" class="pointer-events-none absolute inset-y-0 right-0 z-[2] w-8 rounded-r-lg bg-gradient-to-l from-muted to-transparent" aria-hidden="true" data-tabs-fade="right"></span>
    </div>
    <DropdownMenu v-if="overflow" :items="moreItems" :label="t('tabs.all')" @select="(it) => it.id && emit('update:modelValue', it.id)">
      <template #trigger>
        <Button variant="ghost" size="sm" class="h-9 shrink-0 px-2" :aria-label="t('tabs.moreAria')" data-tabs-more><span class="hidden sm:inline">{{ t('tabs.more') }}</span><Icon name="ChevronDown" :size="15" /></Button>
      </template>
    </DropdownMenu>
  </div>
</template>
