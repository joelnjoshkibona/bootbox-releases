<script setup lang="ts">
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import { intl } from '@/app/i18n'
import { api } from '@/app/lib/api'
import { PopoverAnchor, PopoverContent, PopoverPortal, PopoverRoot } from 'reka-ui'
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter, type RouteLocationRaw } from 'vue-router'
import { readRecent, rememberSearch } from '@/components/app/header-search/recent'
import { searchListCount, type SearchFetcher, type SearchGroup, type SearchItem, type SearchScope } from '@/components/app/header-search/types'

/*
 * Top-bar search (prototype HeaderSearch). The box follows the page: its scope comes
 * from the route's meta.search (or the `scope` prop). The text lives in ?search= so list pages
 * filter in place and the view survives a reload. Results are portalled. Keys: ↑ ↓ Enter
 * Esc, Ctrl/⌘K. `phone` is the full-width bar the shell shows under 768px.
 */
const props = withDefaults(
  defineProps<{
    phone?: boolean
    /** Overrides route.meta.search. */
    scope?: SearchScope | null
    /** Controlled text; when omitted the text is read from and written to ?search=. */
    modelValue?: string
    /** Overrides the match count list pages report through searchListCount. */
    listCount?: number | null
    /** Injectable GET /search (tests, demos). */
    fetcher?: SearchFetcher
    /** The Dashboard route, where global search lives. */
    globalRoute?: string
  }>(),
  { modelValue: undefined, listCount: undefined, globalRoute: '/dashboard' },
)
const emit = defineEmits<{ 'update:modelValue': [value: string]; close: []; select: [item: SearchItem, group: SearchGroup]; 'open-phone': [] }>()
const { t, te } = useI18n()
const route = useRoute()
const router = useRouter()

const tx = (s?: string) => (s && te(s) ? t(s) : (s ?? ''))
const scope = computed<SearchScope | null>(() => props.scope ?? (route.meta.search as SearchScope | undefined) ?? null)
const placeholder = computed(() => (scope.value ? tx(scope.value.placeholder) : t('headerSearch.placeholder')))
const noun = computed(() => tx(scope.value?.noun) || t('headerSearch.records'))

/* text: controlled, else ?search= */
const local = ref(typeof route.query.search === 'string' ? route.query.search : '')
watch(
  () => route.query.search,
  (v) => {
    if (props.modelValue === undefined) local.value = typeof v === 'string' ? v : ''
  },
)
const hi = ref(0)
const q = computed({
  get: () => (props.modelValue !== undefined ? props.modelValue : local.value),
  set: (v: string) => {
    hi.value = 0
    emit('update:modelValue', v)
    if (props.modelValue !== undefined) return
    local.value = v
    if (scope.value?.mode === 'list') writeQuery(v)
  },
})
function writeQuery(v: string) {
  const query = { ...route.query }
  delete query.page
  if (v.trim()) query.search = v
  else delete query.search
  void router.replace({ query })
}
const term = computed(() => q.value.trim())

/* recent searches (global) */
const recent = ref<string[]>(readRecent())
function remember(s: string) {
  recent.value = rememberSearch(s, recent.value)
}

/* results (parent + global) */
const fetcher = computed<SearchFetcher>(
  () =>
    props.fetcher ??
    (async (text, module, signal) => {
      const res = await api<{ data?: SearchGroup[] } | SearchGroup[]>('/search', { query: { q: text, module }, signal })
      return Array.isArray(res) ? res : (res.data ?? [])
    }),
)
const groups = ref<SearchGroup[]>([])
const searching = ref(false)
let ctrl: AbortController | null = null
let timer: ReturnType<typeof setTimeout> | undefined
watch(
  [term, scope],
  ([text, sc]) => {
    clearTimeout(timer)
    ctrl?.abort()
    if (!sc || sc.mode === 'list' || text.length < 2) {
      groups.value = []
      searching.value = false
      return
    }
    searching.value = true
    timer = setTimeout(async () => {
      const c = (ctrl = new AbortController())
      try {
        const res = await fetcher.value(text, sc.mode === 'parent' ? sc.parent : undefined, c.signal)
        if (!c.signal.aborted) groups.value = res.filter((g) => g.total > 0)
      } catch {
        if (!c.signal.aborted) groups.value = []
      } finally {
        if (ctrl === c) searching.value = false
      }
    }, 250)
  },
  { immediate: true },
)

type Row = { g?: SearchGroup; it?: SearchItem; all?: boolean; everywhere?: boolean }
const flat = computed<Row[]>(() => {
  const out: Row[] = []
  for (const g of groups.value) {
    for (const it of g.items) out.push({ g, it })
    out.push({ g, all: true })
  }
  if (scope.value && scope.value.mode !== 'global' && term.value.length >= 2) out.push({ everywhere: true })
  return out
})
const idxItem = (g: SearchGroup, it: SearchItem) => flat.value.findIndex((x) => x.g === g && x.it === it)
const idxAll = (g: SearchGroup) => flat.value.findIndex((x) => x.g === g && x.all)

const focus = ref(false)
const showPanel = computed(() => {
  const sc = scope.value
  if (!sc) return false
  if (props.phone) return sc.mode !== 'list' || term.value.length >= 2
  return focus.value && (term.value.length >= 2 || (sc.mode === 'global' && recent.value.length > 0))
})
const count = computed(() => (props.listCount !== undefined ? props.listCount : searchListCount.value))
const countText = computed(() => {
  const n = count.value
  if (n === null) return t('headerSearch.filtering', { q: term.value })
  if (n === 0) return t('headerSearch.noneMatch', { noun: noun.value, q: term.value })
  const one = tx(scope.value?.nounOne) || noun.value.replace(/s$/, '')
  return t('headerSearch.match', { n, noun: n === 1 ? one : noun.value, q: term.value }, n)
})

const root = ref<HTMLElement | null>(null)
const input = ref<HTMLInputElement | null>(null)

function close() {
  focus.value = false
  if (props.phone) emit('close')
}
function go(to: RouteLocationRaw) {
  void router.push(to)
}
function pick(x: Row) {
  remember(q.value)
  if (x.everywhere) {
    const text = term.value
    close()
    go({ path: props.globalRoute, query: { search: text } })
    return
  }
  if (x.all && x.g) {
    const text = term.value
    close()
    go({ path: x.g.route, query: { search: text } })
    return
  }
  if (x.g && x.it) {
    close()
    emit('select', x.it, x.g)
    if (x.it.to) go(x.it.to)
  }
}
function onKey(e: KeyboardEvent) {
  if (e.key === 'Escape') {
    if (q.value) q.value = ''
    else {
      close()
      input.value?.blur()
    }
    return
  }
  if (!flat.value.length) {
    if (e.key === 'Enter') {
      remember(q.value)
      if (scope.value?.mode === 'parent' && term.value && scope.value.parentRoute) {
        close()
        go({ path: scope.value.parentRoute, query: { search: term.value } })
      }
    }
    return
  }
  if (e.key === 'ArrowDown') {
    e.preventDefault()
    hi.value = (hi.value + 1) % flat.value.length
  }
  if (e.key === 'ArrowUp') {
    e.preventDefault()
    hi.value = (hi.value - 1 + flat.value.length) % flat.value.length
  }
  if (e.key === 'Enter') {
    e.preventDefault()
    // On a details page Enter opens the filtered parent list.
    if (scope.value?.mode === 'parent' && hi.value === 0 && term.value && scope.value.parentRoute) {
      remember(q.value)
      close()
      go({ path: scope.value.parentRoute, query: { search: term.value } })
      return
    }
    const row = flat.value[hi.value]
    if (row) pick(row)
  }
}

const onKeyG = (e: KeyboardEvent) => {
  if (!(e.metaKey || e.ctrlKey) || e.key.toLowerCase() !== 'k' || !scope.value) return
  e.preventDefault()
  if (window.matchMedia('(max-width: 767px)').matches) emit('open-phone')
  else nextTick(() => input.value?.focus())
}
onMounted(() => {
  if (props.phone) nextTick(() => input.value?.focus())
  else document.addEventListener('keydown', onKeyG)
})
onBeforeUnmount(() => {
  document.removeEventListener('keydown', onKeyG)
  clearTimeout(timer)
  ctrl?.abort()
})

function onOpenChange(v: boolean) {
  if (!v) focus.value = false
}
function onOutside(e: Event) {
  const target = (e as CustomEvent<{ originalEvent: Event }>).detail?.originalEvent?.target ?? e.target
  if (target instanceof Node && root.value?.contains(target)) e.preventDefault()
}
function clear() {
  q.value = ''
  input.value?.focus()
}
function closePhone() {
  q.value = ''
  emit('close')
}

const mark = (s: string) => {
  const text = term.value
  if (text.length < 2) return [s]
  const i = s.toLowerCase().indexOf(text.toLowerCase())
  return i < 0 ? [s] : [s.slice(0, i), s.slice(i, i + text.length), s.slice(i + text.length)]
}
const panelWidth = computed(() => (scope.value?.mode === 'list' ? 'var(--reka-popper-anchor-width)' : 'max(var(--reka-popper-anchor-width), 420px)'))

/** The line under an empty search: only what this user can search ("Search users, locations and roles."). */
const searchable = ref<string[]>([])
const hint = computed(() =>
  searchable.value.length
    ? t('headerSearch.globalHint', { list: new Intl.ListFormat(intl(), { type: 'conjunction' }).format(searchable.value.map((x) => x.toLowerCase())) })
    : t('headerSearch.anyHint'),
)
const atHint = computed(() => scope.value?.mode === 'global' && term.value.length < 2 && !recent.value.length && !!props.phone) // on a computer the empty search shows no panel
watch(
  atHint,
  async (on) => {
    if (!on || props.fetcher === undefined) return
    try {
      searchable.value = (await api<{ data: { label: string }[] }>('/search/groups')).data.map((g) => g.label)
    } catch {
      searchable.value = [] // a backend without it: the general line
    }
  },
  { immediate: true },
)
</script>

<template>
  <PopoverRoot :open="showPanel && !phone" @update:open="onOpenChange">
    <div ref="root" :class="phone ? 'flex min-w-0 flex-1 items-center gap-1' : 'relative w-full'">
      <Button v-if="phone" variant="ghost" size="icon" :aria-label="t('headerSearch.close')" @click="closePhone"><Icon name="ArrowLeft" /></Button>
      <PopoverAnchor as-child>
        <div class="relative min-w-0 flex-1">
          <Icon name="Search" :size="14" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-muted-foreground" />
          <input ref="input" v-model="q" :placeholder="placeholder" role="combobox" :aria-expanded="showPanel" aria-autocomplete="list" :aria-label="placeholder" class="h-9 w-full rounded-md border border-input bg-transparent pl-8 pr-14 text-sm shadow-sm outline-none placeholder:text-muted-foreground focus-visible:ring-1 focus-visible:ring-ring" @focus="focus = true" @keydown="onKey" />
          <button v-if="q" type="button" class="absolute right-2 top-1/2 grid h-6 w-6 -translate-y-1/2 place-items-center rounded text-muted-foreground hover:text-foreground" :aria-label="t('headerSearch.clear')" @click="clear"><Icon name="X" :size="14" /></button>
          <!-- the scope's name, unless the placeholder already says it ("Search tasks" + "Tasks" read twice) -->
          <span v-else-if="scope && !phone && !placeholder.toLowerCase().includes(tx(scope.label).toLowerCase())" class="pointer-events-none absolute right-2 top-1/2 -translate-y-1/2 rounded border bg-muted px-1.5 text-[10px] font-medium text-muted-foreground">{{ tx(scope.label) }}</span>
        </div>
      </PopoverAnchor>
    </div>

    <!-- desktop: anchored popover -->
    <PopoverPortal v-if="!phone">
      <PopoverContent v-if="scope" align="end" :side-offset="6" :collision-padding="8" role="listbox" :aria-label="t('headerSearch.results', { q: term })" class="pop z-[94] max-h-[70vh] max-w-[calc(100vw-1rem)] overflow-y-auto overscroll-contain rounded-lg border bg-popover p-1.5 text-popover-foreground shadow-xl" :style="{ width: panelWidth }" @open-auto-focus.prevent @close-auto-focus.prevent @interact-outside="onOutside">
        <template v-if="scope.mode === 'list'">
          <p class="flex items-center gap-2 px-2 py-1.5 text-xs text-muted-foreground"><Icon name="ListFilter" :size="13" /><span>{{ countText }}</span></p>
        </template>
        <template v-else-if="scope.mode === 'global' && term.length < 2">
          <p class="px-2 pb-1 pt-1.5 text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">{{ t('headerSearch.recent') }}</p>
          <button v-for="r in recent" :key="r" type="button" class="flex w-full items-center gap-2.5 rounded-md px-2 py-2 text-left text-sm hover:bg-accent" @click="q = r"><Icon name="History" :size="15" class="text-muted-foreground" />{{ r }}</button>
          <p v-if="!recent.length" class="px-2 py-6 text-center text-sm text-muted-foreground">{{ hint }}</p>
        </template>
        <template v-else>
          <template v-for="g in groups" :key="g.key">
            <p class="flex items-center justify-between px-2 pb-1 pt-2 text-[11px] font-semibold uppercase tracking-wider text-muted-foreground"><span>{{ g.label }}</span><span class="tnum normal-case tracking-normal">{{ g.total }}</span></p>
            <button v-for="it in g.items" :key="`${g.key}${it.id}`" type="button" role="option" :aria-selected="hi === idxItem(g, it)" :class="['flex w-full items-center gap-2.5 rounded-md px-2 py-1.5 text-left', hi === idxItem(g, it) ? 'bg-accent' : '']" @mouseenter="hi = idxItem(g, it)" @click="pick({ g, it })">
              <span class="grid h-7 w-7 shrink-0 place-items-center rounded-md bg-muted text-muted-foreground"><Icon :name="g.icon" :size="14" /></span>
              <span class="min-w-0 flex-1"><span class="block truncate text-sm"><template v-for="(part, pi) in mark(it.title)" :key="pi"><mark v-if="pi === 1" class="rounded-sm bg-primary/15 text-foreground">{{ part }}</mark><template v-else>{{ part }}</template></template></span><span v-if="it.sub" class="block truncate text-xs text-muted-foreground">{{ it.sub }}</span></span>
            </button>
            <button type="button" :class="['flex w-full items-center gap-2 rounded-md px-2 py-1.5 text-left text-xs font-medium text-primary', hi === idxAll(g) ? 'bg-accent' : '']" @mouseenter="hi = idxAll(g)" @click="pick({ all: true, g })">{{ t('headerSearch.seeAll', { n: g.total, label: g.label }) }}<Icon name="ArrowRight" :size="13" /></button>
          </template>
          <p v-if="!groups.length" class="px-2 py-6 text-center text-sm text-muted-foreground"><Icon v-if="!searching" name="SearchX" :size="20" class="mx-auto mb-2 text-muted-foreground/60" /><Icon v-else name="LoaderCircle" :size="20" class="mx-auto mb-2 animate-spin text-muted-foreground/60" />{{ searching ? t('headerSearch.searching') : scope.mode === 'global' ? t('headerSearch.nothing', { q: term }) : t('headerSearch.nothingIn', { q: term, label: tx(scope.label) }) }}</p>
        </template>
        <template v-if="scope.mode !== 'global' && term.length >= 2">
          <div class="-mx-1.5 my-1 h-px bg-border"></div>
          <button type="button" :class="['flex w-full items-center gap-2 rounded-md px-2 py-2 text-left text-sm', hi === flat.length - 1 ? 'bg-accent' : 'hover:bg-accent']" @mouseenter="hi = flat.length - 1" @click="pick({ everywhere: true })"><Icon name="Globe" :size="15" class="text-muted-foreground" />{{ t('headerSearch.everywhere', { q: term }) }}<Icon name="CornerDownLeft" :size="13" class="ml-auto text-muted-foreground" /></button>
        </template>
      </PopoverContent>
    </PopoverPortal>
  </PopoverRoot>

  <!-- phone: full-width panel under the header (full screen for global/parent results) -->
  <Teleport v-if="phone" to="body">
    <div v-if="showPanel && scope" :class="['pop fixed z-[94] overflow-y-auto overscroll-contain bg-popover text-popover-foreground', scope.mode === 'list' ? 'inset-x-0 top-14 border-b p-1.5 shadow-lg' : 'inset-x-0 bottom-[var(--kb,0px)] top-14 border-t p-2']" role="listbox" :aria-label="t('headerSearch.results', { q: term })">
      <template v-if="scope.mode === 'list'">
        <p class="flex items-center gap-2 px-2 py-1.5 text-xs text-muted-foreground"><Icon name="ListFilter" :size="13" /><span>{{ countText }}</span></p>
      </template>
      <template v-else-if="scope.mode === 'global' && term.length < 2">
        <p class="px-2 pb-1 pt-1.5 text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">{{ t('headerSearch.recent') }}</p>
        <button v-for="r in recent" :key="r" type="button" class="flex min-h-10 w-full items-center gap-2.5 rounded-md px-2 py-2 text-left text-sm hover:bg-accent" @click="q = r"><Icon name="History" :size="15" class="text-muted-foreground" />{{ r }}</button>
        <p v-if="!recent.length" class="px-2 py-6 text-center text-sm text-muted-foreground">{{ hint }}</p>
      </template>
      <template v-else>
        <template v-for="g in groups" :key="g.key">
          <p class="flex items-center justify-between px-2 pb-1 pt-2 text-[11px] font-semibold uppercase tracking-wider text-muted-foreground"><span>{{ g.label }}</span><span class="tnum normal-case tracking-normal">{{ g.total }}</span></p>
          <button v-for="it in g.items" :key="`${g.key}${it.id}`" type="button" role="option" :aria-selected="hi === idxItem(g, it)" :class="['flex min-h-10 w-full items-center gap-2.5 rounded-md px-2 py-1.5 text-left', hi === idxItem(g, it) ? 'bg-accent' : '']" @click="pick({ g, it })">
            <span class="grid h-7 w-7 shrink-0 place-items-center rounded-md bg-muted text-muted-foreground"><Icon :name="g.icon" :size="14" /></span>
            <span class="min-w-0 flex-1"><span class="block truncate text-sm"><template v-for="(part, pi) in mark(it.title)" :key="pi"><mark v-if="pi === 1" class="rounded-sm bg-primary/15 text-foreground">{{ part }}</mark><template v-else>{{ part }}</template></template></span><span v-if="it.sub" class="block truncate text-xs text-muted-foreground">{{ it.sub }}</span></span>
          </button>
          <button type="button" class="flex min-h-10 w-full items-center gap-2 rounded-md px-2 py-1.5 text-left text-xs font-medium text-primary" @click="pick({ all: true, g })">{{ t('headerSearch.seeAll', { n: g.total, label: g.label }) }}<Icon name="ArrowRight" :size="13" /></button>
        </template>
        <p v-if="!groups.length" class="px-2 py-6 text-center text-sm text-muted-foreground"><Icon v-if="!searching" name="SearchX" :size="20" class="mx-auto mb-2 text-muted-foreground/60" /><Icon v-else name="LoaderCircle" :size="20" class="mx-auto mb-2 animate-spin text-muted-foreground/60" />{{ searching ? t('headerSearch.searching') : scope.mode === 'global' ? t('headerSearch.nothing', { q: term }) : t('headerSearch.nothingIn', { q: term, label: tx(scope.label) }) }}</p>
      </template>
      <template v-if="scope.mode !== 'global' && term.length >= 2">
        <div class="-mx-1.5 my-1 h-px bg-border"></div>
        <button type="button" class="flex min-h-10 w-full items-center gap-2 rounded-md px-2 py-2 text-left text-sm hover:bg-accent" @click="pick({ everywhere: true })"><Icon name="Globe" :size="15" class="text-muted-foreground" />{{ t('headerSearch.everywhere', { q: term }) }}<Icon name="CornerDownLeft" :size="13" class="ml-auto text-muted-foreground" /></button>
      </template>
    </div>
  </Teleport>
</template>
