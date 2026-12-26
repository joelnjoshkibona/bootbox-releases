<script setup lang="ts">
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import { Tooltip } from '@/components/ui/tooltip'
import { useSelectLabels, type SelectId, type SelectOption, type SelectQuery } from '@/app/composables/useSelectLabels'
import { cn } from '@/app/lib/utils'
import { DialogContent, DialogDescription, DialogOverlay, DialogPortal, DialogRoot, DialogTitle, PopoverContent, PopoverPortal, PopoverRoot, PopoverTrigger } from 'reka-ui'
import { computed, getCurrentInstance, nextTick, onBeforeUnmount, reactive, ref, useId, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import ApiSelectPanel from '@/components/app/api-select/ApiSelectPanel.vue'
import { createFormOf, isPickForm, mayOpenForm, openPickForm, registeredForm } from '@/app/forms'
import { moduleKeyOf, onChange } from '@/app/dialogs/changes'
import { useModalId } from '@/app/composables/modalScope'
import { useAuthStore } from '@/app/stores/auth'
import { useFieldControl } from '@/components/ui/field/context'
import { apiSelectDefaults, type ApiSelectPresentation } from '@/components/app/api-select/defaults'
import type { ApiSelectPanelState } from '@/components/app/api-select/types'

// Server-backed picker: search from 2 letters, mixed page/cursor paging, batched label
// lookups, stale values kept and flagged. Popover on desktop (portalled), bottom sheet on phones.
// Or a dialog with Clear and Save on both (`presentation`, apiSelectDefaults): several choices are then one change.
// Its foot offers to create the record that isn't there yet ("+ New location", '+ Create "Southern Highlands"'): the
// module's create form opens on top (openForm with after: 'pick'), the typed text in its name field and `createLock`
// locked, and its save picks the new record here, in this field only. Shown to whoever may open that form, never while
// viewing as someone, never for users, never inside a form opened from a picker, and, when the picker filters, only
// with `createLock` (the fields that keep a new record inside the filters: stated, never guessed from them).
// `create: false` switches it off, `create: 'suppliers.create'` names another form, and an `@create` handler wins.
const props = withDefaults(
  defineProps<{
    modelValue?: SelectId | SelectId[] | null
    module: string
    multiple?: boolean
    selectedOptions?: SelectOption[]
    exclude?: SelectId[]
    filters?: Record<string, unknown>
    perPage?: number
    label?: string
    placeholder?: string
    required?: boolean
    help?: string
    error?: string
    disabled?: boolean
    presentation?: ApiSelectPresentation
    /** The create row: true (the module's create form), false (none) or another form's name ('suppliers.create'). */
    create?: boolean | string
    /** The fields a record made from this picker is fixed to, so it is one the picker lists (its filters). */
    createLock?: Record<string, string | number> | null
    /** What a choice is kept as: the record's id, or its uuid for a form whose API takes uuids. */
    valueKey?: 'id' | 'uuid'
  }>(),
  { multiple: false, selectedOptions: () => [], exclude: () => [], filters: () => ({}), perPage: 20, create: true, createLock: null, valueKey: 'id' },
)
const emit = defineEmits<{ 'update:modelValue': [value: SelectId | SelectId[]]; create: [query: string] }>()
defineSlots<{ option?: (props: { option: SelectOption; selected: boolean; query: string }) => unknown }>()

const { t, te } = useI18n()
const store = useSelectLabels()
const uid = useId()
// Its own error, or the Field's around it, marks the button aria-invalid and describes it
const field = useFieldControl({ invalid: () => !!props.error })
const describedBy = computed(() => (props.error ? `${uid}-err` : field.describedBy.value))
const instance = getCurrentInstance()

const A = reactive<ApiSelectPanelState & { rows: SelectOption[]; page: number; cursor: string | null; cursorMode: boolean }>({ q: '', rows: [], pinned: [], page: 1, cursor: null, cursorMode: false, hasMore: false, loading: false, more: false, failed: false, hi: 0 })
const popOpen = ref(false)
const sheet = ref(false)
const asDialog = computed(() => (props.presentation ?? apiSelectDefaults.presentation) === 'dialog')
const isOpen = computed(() => popOpen.value || sheet.value)

// the module's words are named in camelCase, however the picker was given its module ("task-notes", "Locations")
const words = computed(() => props.module.replace(/-(\w)/g, (_, c: string) => c.toUpperCase()).replace(/^\w/, (c) => c.toLowerCase()))
const moduleKey = computed(() => `apiSelect.modules.${words.value}`)
/** What it lists: the picker's own word for the module, else the module's title ("No tasks yet."), else "options". */
const noun = computed(() => {
  if (te(`${moduleKey.value}.noun`)) return t(`${moduleKey.value}.noun`)
  return te(`${words.value}.title`) ? t(`${words.value}.title`).replace(/^\p{Lu}(?=\p{Ll})/u, (c) => c.toLowerCase()) : t('apiSelect.defaultNoun')
})
/* ---- the create row */
const auth = (() => {
  try {
    return useAuthStore()
  } catch {
    return null // a picker outside the app (a demo, a test): no one is viewed as
  }
})()
const changeKey = computed(() => moduleKeyOf(props.module))
const ownHandler = computed(() => !!instance?.vnode.props?.onCreate)
const createForm = computed(() => {
  if (ownHandler.value || props.create === false) return undefined
  return typeof props.create === 'string' ? registeredForm(props.create) : createFormOf(changeKey.value)
})
// inside a form opened from a picker its pickers offer none (one level deep)
const inPickForm = isPickForm(useModalId())
const canCreate = computed(() => {
  if (props.create === false || props.disabled || inPickForm || auth?.viewAs) return false
  if (changeKey.value === 'Users' && !ownHandler.value) return false // inviting needs an email, a role and a location
  if (Object.keys(props.filters).length && !props.createLock && !ownHandler.value) return false
  if (ownHandler.value) return true // the form's own handler, bound when its user may create
  return !!createForm.value && mayOpenForm(createForm.value.id, true)
})
const createLabel = computed(() => {
  const q = A.q.trim()
  if (q) return t('apiSelect.createNamed', { text: q })
  if (te(`${moduleKey.value}.create`)) return t(`${moduleKey.value}.create`)
  return createForm.value ? t(createForm.value.title) : t('apiSelect.createNew', { noun: noun.value })
})
const placeholderText = computed(() => props.placeholder ?? t('apiSelect.placeholder'))

const vals = computed<SelectId[]>(() => {
  const v = props.modelValue
  if (props.multiple) return Array.isArray(v) ? v : []
  return v === undefined || v === null || v === '' || Array.isArray(v) ? [] : [v]
})

/* layer a: labels that came with the record; layer b: batched ids[] lookup for the rest */
watch(() => props.selectedOptions, (o) => store.remember(props.module, o), { immediate: true })
watch(vals, (v) => store.resolve(props.module, v), { immediate: true })

const STALE = ['archived', 'restricted', 'missing']
const labeled = (list: SelectId[]) => list.map((v) => ({ value: v, ...(store.get(props.module, v) ?? { label: '', status: 'loading' as const }) }))
const selected = computed(() => labeled(vals.value))
const stale = computed(() => selected.value.filter((s) => STALE.includes(s.status)))
const display = (s: { value: SelectId; label: string; status: string }) => s.label || (s.status === 'restricted' ? t('apiSelect.restricted') : s.status === 'missing' ? t('apiSelect.deleted') : String(s.value))
const staleText = computed(() =>
  stale.value
    .map((s) => (s.status === 'archived' ? t('apiSelect.staleArchived', { label: display(s) }) : s.status === 'restricted' ? t('apiSelect.staleRestricted') : t('apiSelect.staleDeleted')))
    .join('. ') + t('apiSelect.staleSuffix'),
)

/* In the dialog, choosing several changes only this copy until Save; closing it any other way changes nothing. */
const draft = ref<SelectId[]>([])
const same = (a: SelectId, b: SelectId) => String(a) === String(b)
const toggled = (list: SelectId[], value: SelectId) => (list.some((x) => same(x, value)) ? list.filter((x) => !same(x, value)) : [...list, value])
const current = computed(() => (asDialog.value && props.multiple ? draft.value : vals.value))
/* Show selected: the options become the choices as they were when it was pressed, so one unticked there can be ticked again. */
const only = ref<SelectId[] | null>(null)
function showOnly() {
  only.value = only.value ? null : [...draft.value]
  A.hi = 0
  if (only.value && A.q) setQuery('')
  nextTick(() => listEl?.scrollTo?.({ top: 0 }))
}

let searchEl: HTMLInputElement | null = null
let listEl: HTMLElement | null = null
let sentinelEl: HTMLElement | null = null
const setSearch = (el: HTMLInputElement | null) => (searchEl = el)
const setList = (el: HTMLElement | null) => (listEl = el)
const setSentinel = (el: HTMLElement | null) => (sentinelEl = el)

let timer: ReturnType<typeof setTimeout> | null = null
let io: IntersectionObserver | null = null
let ctrl: AbortController | null = null

/** The server's options, each valued by what this picker keeps. */
const keyed = (list: SelectOption[]) => (props.valueKey === 'uuid' ? list.map((o) => ({ ...o, value: o.uuid ?? o.value })) : list)

const cacheKey = () => `${props.module}|${props.valueKey}|${JSON.stringify(props.filters)}|${props.exclude.join(',')}|${A.q.trim().toLowerCase()}`

function query(next: boolean): SelectQuery {
  const s = A.q.trim()
  const q: SelectQuery = { search: s.length >= 2 ? s : undefined, per_page: props.perPage, exclude: [...props.exclude, ...(next || !s ? vals.value : [])], filter: props.filters }
  if (next) {
    if (A.cursorMode) q.after = A.cursor
    else q.page = A.page + 1
  } else {
    q.ids = vals.value
  }
  return q
}

function load(next: boolean) {
  ctrl?.abort() // a new request cancels the previous one
  const mine = (ctrl = new AbortController())
  A.failed = false
  if (next) A.more = true
  else A.loading = true
  store
    .fetch(props.module, query(next), mine.signal)
    .then((r) => {
      if (mine !== ctrl) return
      store.remember(props.module, r.data)
      store.remember(props.module, r.selected)
      if (next) {
        A.rows.push(...keyed(r.data))
        A.page++
      } else {
        A.rows = keyed(r.data)
        A.page = 1
        A.pinned = A.q.trim() ? [] : keyed(r.selected)
        A.hi = 0
      }
      A.cursorMode = r.meta.next_cursor !== undefined
      A.cursor = r.meta.next_cursor ?? null
      A.hasMore = r.meta.has_more
      A.loading = false
      A.more = false
      if (!next) store.cacheSet(cacheKey(), { rows: [...A.rows], pinned: [...A.pinned], hasMore: A.hasMore, cursor: A.cursor, cursorMode: A.cursorMode })
      nextTick(observe)
    })
    .catch(() => {
      if (mine !== ctrl) return
      A.loading = false
      A.more = false
      A.failed = true
    })
}

function fromCache(): boolean {
  const c = store.cacheGet(cacheKey())
  if (!c) return false
  Object.assign(A, { rows: [...c.rows], pinned: [...c.pinned], hasMore: c.hasMore, cursor: c.cursor, cursorMode: c.cursorMode, page: 1 })
  return true
}

function observe() {
  io?.disconnect()
  if (!sentinelEl || !listEl || typeof IntersectionObserver === 'undefined') return
  io = new IntersectionObserver(
    (es) => {
      if (es[0]?.isIntersecting && !only.value && A.hasMore && !A.loading && !A.more && !A.failed) load(true)
    },
    { root: listEl, rootMargin: '0px 0px 120px 0px' },
  )
  io.observe(sentinelEl)
}

const isPhone = () => typeof window !== 'undefined' && !!window.matchMedia?.('(max-width: 639px)').matches

function openIt() {
  if (props.disabled) return
  A.q = ''
  const hit = fromCache() // reopen instantly, refresh in the background
  if (!hit) A.rows = []
  load(false)
  draft.value = [...vals.value]
  only.value = null
  if (asDialog.value || isPhone()) sheet.value = true
  else popOpen.value = true
}

function close() {
  popOpen.value = false
  sheet.value = false
  io?.disconnect()
}

function onPopOpen(v: boolean) {
  if (v) openIt()
  else close()
}

function focusSearch(e?: Event) {
  e?.preventDefault()
  nextTick(() => {
    searchEl?.focus()
    observe()
  })
}

function setQuery(v: string) {
  A.q = v
  if (v.trim()) only.value = null
  if (timer) clearTimeout(timer)
  if (v.trim().length === 1) return
  A.loading = true
  timer = setTimeout(() => {
    if (!fromCache()) A.rows = []
    load(false)
  }, 300)
}

onBeforeUnmount(() => {
  io?.disconnect()
  if (timer) clearTimeout(timer)
  ctrl?.abort()
})

function choose(r: SelectOption) {
  store.remember(props.module, [r])
  if (props.multiple && asDialog.value) {
    draft.value = toggled(draft.value, r.value)
  } else if (props.multiple) {
    emit('update:modelValue', toggled(vals.value, r.value))
  } else {
    emit('update:modelValue', r.value)
    close()
  }
}

function removeValue(value: SelectId) {
  emit('update:modelValue', vals.value.filter((x) => x !== value))
}

function clear() {
  emit('update:modelValue', props.multiple ? [] : '')
}

/* The dialog's footer. Save: the choices as one change (none when nothing changed). Clear: several are emptied and wait for Save; one is emptied at once. */
function saveDraft() {
  if (draft.value.length !== vals.value.length || draft.value.some((v) => !vals.value.some((x) => same(x, v)))) emit('update:modelValue', [...draft.value])
  close()
}
function clearDraft() {
  if (props.multiple) {
    draft.value = []
    only.value = null
    return
  }
  clear()
  close()
}

const options = computed(() => (only.value ? labeled(only.value) : [...A.pinned, ...A.rows]))

/** The create row is the last stop in the arrow order, after the results. */
const createIdx = computed(() => options.value.length)

function onKey(e: KeyboardEvent) {
  const n = options.value.length + (canCreate.value ? 1 : 0)
  if (e.key === 'Enter' && canCreate.value && A.hi === createIdx.value) {
    e.preventDefault()
    void startCreate()
    return
  }
  if (e.key === 'ArrowDown') {
    e.preventDefault()
    A.hi = Math.min(n - 1, A.hi + 1)
    nextTick(() => listEl?.querySelectorAll('[role=option]')[A.hi]?.scrollIntoView({ block: 'nearest' }))
  }
  if (e.key === 'ArrowUp') {
    e.preventDefault()
    A.hi = Math.max(0, A.hi - 1)
  }
  if (e.key === 'Enter' && options.value[A.hi]) {
    e.preventDefault()
    choose(options.value[A.hi])
  }
  // Escape is the open layer's own (reka): closing here first left the form behind on top, and it closed too
}

const trigger = ref<HTMLElement | null>(null)
const focusField = () => nextTick(() => trigger.value?.focus())

/**
 * Opens the module's create form on top. Its save is announced `by` that form (app/dialogs/changes.ts): this picker
 * alone picks the new record, added to the choices when there are several (ticks not yet saved kept). Closed without
 * saving, or a create that waits for approval, leaves the field as it was.
 */
async function startCreate() {
  const q = A.q.trim()
  const base = props.multiple ? [...current.value] : []
  close()
  if (ownHandler.value) {
    emit('create', q)
    return
  }
  const f = createForm.value
  if (!f) return
  const opened = await openPickForm(f.id, { prefill: q ? { [f.nameField]: q } : {}, lock: { ...(props.createLock ?? {}) } })
  if (!opened) return focusField()
  const stop = onChange(f.module, (c) => {
    if (c.change !== 'created' || c.by !== opened.by || c.id === null) return
    stop()
    void pick(c.id, base)
  })
  void opened.closed.then(() => {
    // the save is told before the form closes; anything later is not this field's
    setTimeout(stop, 0)
    focusField()
  })
}

/** The new record as this picker lists it (its value and label), then chosen. */
async function pick(id: string | number, base: SelectId[]) {
  const r = await store.fetch(props.module, { ids: [id], per_page: 0 }).catch(() => null)
  const o = keyed(r?.selected ?? [])[0]
  if (!o) return
  store.remember(props.module, [o])
  emit('update:modelValue', props.multiple ? [...base.filter((x) => !same(x, o.value)), o.value] : o.value)
}

/* a change to the module refreshes the picker quietly: its short cache goes, the chosen records' names are asked again
   (one may have been renamed or archived), and an open picker loads again */
onChange(changeKey.value, (c) => {
  if (c.repeat) return
  store.forget(props.module)
  if (c.change !== 'created' && vals.value.length)
    void store
      .fetch(props.module, { ids: vals.value, per_page: 0 })
      .then((r) => store.remember(props.module, r.selected))
      .catch(() => undefined)
  if (isOpen.value) load(false)
})

const panelProps = computed(() => ({ state: only.value ? { ...A, pinned: [], hasMore: false } : A, options: options.value, values: current.value, multiple: props.multiple, noun: noun.value, canCreate: canCreate.value, createLabel: createLabel.value, createActive: canCreate.value && A.hi === createIdx.value, setSearch, setList, setSentinel }))
</script>

<template>
  <div class="grid grid-cols-[minmax(0,1fr)] gap-1.5">
    <span v-if="label" :id="uid" :class="cn('text-sm font-medium', required && 'after:ml-0.5 after:text-destructive after:content-[\'*\']')">{{ label }}</span>
    <PopoverRoot :open="popOpen" @update:open="onPopOpen">
      <PopoverTrigger as-child>
        <button :id="field.id.value" ref="trigger" type="button" :disabled="disabled" role="combobox" :aria-expanded="isOpen" :aria-labelledby="label ? uid : undefined" :aria-invalid="field.invalid.value" :aria-describedby="describedBy" :class="cn('flex min-h-9 w-full items-center gap-1.5 rounded-md border bg-transparent py-1 pl-3 pr-2 text-left text-sm shadow-sm focus:outline-none focus-visible:ring-1 focus-visible:ring-ring disabled:opacity-50', stale.length ? 'border-warning/60' : 'border-input')">
          <span v-if="!selected.length" class="flex-1 truncate text-muted-foreground">{{ placeholderText }}</span>
          <span v-else-if="!multiple" class="flex min-w-0 flex-1 items-center gap-1.5">
            <span v-if="selected[0].status === 'loading'" class="h-3.5 w-28 animate-pulse rounded bg-muted" :aria-label="t('apiSelect.loading')"></span>
            <template v-else>
              <Icon v-if="selected[0].status === 'restricted'" name="Lock" :size="13" class="shrink-0 text-muted-foreground" />
              <span :class="cn('min-w-0 break-words', STALE.includes(selected[0].status) && 'text-muted-foreground')">{{ display(selected[0]) }}</span>
              <span v-if="selected[0].status === 'archived'" class="shrink-0 text-xs text-warning">{{ t('apiSelect.archived') }}</span>
            </template>
          </span>
          <span v-else class="flex min-w-0 flex-1 flex-wrap gap-1">
            <span v-for="s in selected.slice(0, 3)" :key="s.value" :class="cn('inline-flex max-w-[min(10rem,100%)] items-center gap-1 rounded-md py-0.5 pl-1.5 pr-0.5 text-xs', STALE.includes(s.status) ? 'border border-warning/50 bg-warning/10 text-muted-foreground' : 'bg-secondary')">
              <span v-if="s.status === 'loading'" class="h-3 w-14 animate-pulse rounded bg-muted-foreground/20"></span>
              <template v-else>
                <Icon v-if="s.status === 'restricted'" name="Lock" :size="10" class="shrink-0" />
                <Icon v-else-if="s.status === 'archived'" name="Archive" :size="10" class="shrink-0 text-warning" />
                <span class="truncate" :title="s.status === 'archived' ? `${display(s)} ${t('apiSelect.archived')}` : display(s)">{{ display(s) }}</span>
              </template>
              <span role="button" tabindex="0" :aria-label="t('apiSelect.remove', { label: display(s) })" class="grid h-4 w-4 place-items-center rounded text-muted-foreground hover:bg-background hover:text-foreground" @click.stop="removeValue(s.value)" @keydown.enter.stop.prevent="removeValue(s.value)"><Icon name="X" :size="11" /></span>
            </span>
            <Tooltip v-if="selected.length > 3" wrap :content="selected.slice(3).map(display).join(', ')" side="bottom"><span class="rounded-md bg-secondary px-1.5 py-0.5 text-xs tnum">+{{ selected.length - 3 }}</span></Tooltip>
          </span>
          <span v-if="selected.length && !disabled" role="button" tabindex="0" :aria-label="t('apiSelect.clear')" class="grid h-6 w-6 shrink-0 place-items-center rounded text-muted-foreground hover:text-foreground" @click.stop="clear" @keydown.enter.stop.prevent="clear"><Icon name="X" :size="14" /></span>
          <Icon name="ChevronsUpDown" :size="15" class="shrink-0 opacity-50" />
        </button>
      </PopoverTrigger>
      <PopoverPortal>
        <PopoverContent align="start" :side-offset="4" :collision-padding="8" role="dialog" :aria-label="t('apiSelect.choose', { noun })" class="pop z-[95] flex max-h-80 min-w-[18rem] flex-col overflow-hidden rounded-md border bg-popover text-popover-foreground shadow-md" style="min-width: max(18rem, var(--reka-popover-trigger-width)); max-width: calc(100vw - 16px)" @open-auto-focus="focusSearch">
          <ApiSelectPanel v-bind="panelProps" :sheet="false" @query="setQuery" @key="onKey" @choose="choose" @hover="(i) => (A.hi = i)" @load="load" @create="startCreate" @hover-create="A.hi = createIdx">
            <template v-if="$slots.option" #option="slotProps"><slot name="option" v-bind="slotProps" /></template>
          </ApiSelectPanel>
        </PopoverContent>
      </PopoverPortal>
    </PopoverRoot>
    <DialogRoot :open="sheet" @update:open="(v) => !v && close()">
      <DialogPortal>
        <DialogOverlay class="fade-in fixed inset-0 z-[95] bg-black/60" />
        <DialogContent :class="cn('pop fixed inset-x-0 bottom-[var(--kb,0px)] z-[96] flex h-[min(34rem,calc(85dvh-var(--kb,0px)))] flex-col overflow-hidden rounded-t-xl border bg-popover text-popover-foreground shadow-xl', asDialog && 'sm:inset-auto sm:left-1/2 sm:top-1/2 sm:h-[min(34rem,85dvh)] sm:w-full sm:max-w-md sm:-translate-x-1/2 sm:-translate-y-1/2 sm:rounded-xl')" style="padding-bottom: env(safe-area-inset-bottom, 0px)" data-testid="api-select-dialog" @open-auto-focus="focusSearch">
          <div class="flex items-center justify-between gap-3 border-b px-4 py-3">
            <DialogTitle as="p" class="min-w-0 truncate font-semibold">{{ label || t('apiSelect.choose', { noun }) }}</DialogTitle>
            <Button v-if="!asDialog" variant="ghost" size="sm" @click="close">{{ t('apiSelect.done') }}</Button>
            <button v-else type="button" class="grid h-8 w-8 shrink-0 place-items-center rounded-md text-muted-foreground hover:bg-accent hover:text-foreground" :aria-label="t('common.close')" @click="close"><Icon name="X" :size="16" /></button>
          </div>
          <DialogDescription class="sr-only">{{ t('apiSelect.choose', { noun }) }}</DialogDescription>
          <ApiSelectPanel v-bind="panelProps" :sheet="true" @query="setQuery" @key="onKey" @choose="choose" @hover="(i) => (A.hi = i)" @load="load" @create="startCreate" @hover-create="A.hi = createIdx">
            <template v-if="$slots.option" #option="slotProps"><slot name="option" v-bind="slotProps" /></template>
          </ApiSelectPanel>
          <div v-if="asDialog" class="border-t">
            <!-- one line however many are chosen: the count, and Show selected to list them alone -->
            <div class="flex items-center gap-2 px-4 py-3">
              <Button variant="outline" :disabled="!current.length" data-testid="api-select-clear" @click="clearDraft">{{ t('apiSelect.clear') }}</Button>
              <template v-if="multiple">
                <div class="flex min-w-0 flex-1 flex-wrap items-center justify-center gap-x-2 text-sm">
                  <span class="tnum text-muted-foreground" aria-live="polite">{{ t('apiSelect.selectedCount', { n: draft.length }) }}</span>
                  <button v-if="only || draft.length" type="button" class="font-medium text-primary hover:underline" :aria-pressed="!!only" data-testid="api-select-only" @click="showOnly">{{ only ? t('apiSelect.showAll') : t('apiSelect.showSelected') }}</button>
                </div>
                <Button data-testid="api-select-save" @click="saveDraft">{{ t('apiSelect.save') }}</Button>
              </template>
            </div>
          </div>
        </DialogContent>
      </DialogPortal>
    </DialogRoot>
    <p v-if="error" :id="`${uid}-err`" class="text-xs text-destructive">{{ error }}</p>
    <p v-else-if="stale.length" class="flex items-start gap-1.5 text-xs text-warning"><Icon name="TriangleAlert" :size="13" class="mt-px shrink-0" /><span>{{ staleText }}</span></p>
    <p v-else-if="help" class="text-xs text-muted-foreground">{{ help }}</p>
  </div>
</template>
