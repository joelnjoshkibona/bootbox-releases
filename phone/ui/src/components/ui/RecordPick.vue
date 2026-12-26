<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { data, linkOf } from '@/app/data'
import { moduleKeyOf, onChange } from '@/app/dialogs/changes'
import { createFormOf, isPickForm, mayOpenForm, openPickForm, registeredForm } from '@/app/forms'
import { Icon } from '@/components/ui/icon'
import { INPUT } from '@/app/lib/systemInput'
import Sheet from '@/components/ui/Sheet.vue'

/**
 * A related record: a field-styled button showing its label, and a sheet that searches the related module's
 * own list through the data client, so it works in every data mode: the API when connected, the phone's store
 * on the phone and in sync. Show more loads the next page; Clear when it may be empty. Never a native select. It links by
 * the record's id, or by its uuid when it has none (made on the phone).
 *
 * The sheet's foot offers to create the record that isn't there yet ("+ New task", '+ Create "Count the shelves"'): it
 * closes the sheet and opens the module's create form over the screen (openForm with after: 'pick'), the typed text in
 * its name field and `createLock` locked; its save picks the new record here, in this field only (by its uuid when it
 * was made on the phone). Shown to whoever may open that form, never while viewing as someone, never for users, never
 * inside a form opened from a picker, and, when the picker filters, only with `createLock` (the fields that keep a new
 * record inside the filters: stated, never guessed from them). `create: false` switches it off and
 * `create: 'suppliers.create'` names another form. A change to the module refreshes an open sheet quietly.
 */
type Rec = Record<string, unknown> & { id?: number | string | null; uuid?: string }
const props = withDefaults(
  defineProps<{
    modelValue: number | string | null | undefined
    module: string
    label: string
    labelColumn?: string
    display?: string | null
    placeholder?: string
    nullable?: boolean
    testid?: string
    /** Only records that match these (the list contract's filters: { status: { operator: 'eq', value: 'active' } }). */
    filters?: Record<string, { operator: string; value: unknown }>
    /** The create row: true (the module's create form), false (none) or another form's name ('suppliers.create'). */
    create?: boolean | string
    /** The fields a record made from this picker is fixed to, so it is one the picker lists (its filters). */
    createLock?: Record<string, string | number> | null
  }>(),
  { labelColumn: 'name', display: null, placeholder: '', nullable: false, testid: undefined, filters: () => ({}), create: true, createLock: null },
)
const emit = defineEmits<{ 'update:modelValue': [value: number | string | null] }>()
const { t } = useI18n()
const open = ref(false)
const q = ref('')
const rows = ref<Rec[]>([])
const page = ref(1)
const last = ref(1)
const loading = ref(false)
const picked = ref<string | null>(null)
const name = (r: Rec) => String(r[props.labelColumn] ?? r.name ?? r.id)
const shown = computed(() => picked.value ?? props.display ?? (props.modelValue != null && props.modelValue !== '' ? String(props.modelValue) : ''))
// the value this picker chose itself keeps its name; another value from outside shows the form's own
let chosen: string | null = null
watch(
  () => props.modelValue,
  (v) => {
    if ((v == null || v === '' ? null : String(v)) !== chosen) picked.value = null
  },
)

let timer: ReturnType<typeof setTimeout> | undefined
async function load(p = 1) {
  loading.value = true
  try {
    const res = await data.list<Rec>(props.module, {
      filters: { ...props.filters, ...(q.value.trim() ? { search: { operator: 'contains', value: q.value.trim() } } : {}) },
      params: { page: p, per_page: 20, sort: props.labelColumn, order: 'asc' },
    })
    rows.value = p === 1 ? res.data : [...rows.value, ...res.data]
    page.value = p
    last.value = res.meta?.last_page ?? p
  } finally {
    loading.value = false
  }
}
watch(open, (o) => o && void load(1))
watch(q, () => {
  clearTimeout(timer)
  timer = setTimeout(() => void load(1), 250)
})
function choose(r: Rec | null) {
  picked.value = r ? name(r) : ''
  chosen = r ? String(linkOf(r)) : null
  emit('update:modelValue', r ? linkOf(r) : null) // its id, or its uuid when it has none yet
}
function pick(r: Rec | null) {
  choose(r)
  open.value = false
}

/* ---- the create row */

const key = computed(() => moduleKeyOf(props.module))
// inside a form opened from a picker its pickers offer none (one level deep)
const inPickForm = isPickForm()
const createForm = computed(() => (props.create === false ? undefined : typeof props.create === 'string' ? registeredForm(props.create) : createFormOf(key.value)))
const canCreate = computed(() => {
  if (props.create === false || inPickForm || !createForm.value) return false
  if (key.value === 'Users') return false // inviting needs an email, a role and a location
  if (Object.keys(props.filters).length && !props.createLock) return false
  return mayOpenForm(createForm.value.id)
})
const createLabel = computed(() => (q.value.trim() ? t('pickers.createNamed', { text: q.value.trim() }) : createForm.value ? t(createForm.value.title) : ''))

/**
 * Opens the module's create form over the screen. Its save is announced `by` that form (app/dialogs/changes.ts): this
 * picker alone picks the new record. Closed without saving, or a create that waits for approval, leaves the field as it was.
 */
async function startCreate() {
  const f = createForm.value
  if (!f) return
  const text = q.value.trim()
  open.value = false
  const opened = await openPickForm(f.id, { prefill: text ? { [f.nameField ?? props.labelColumn]: text } : {}, lock: { ...(props.createLock ?? {}) } })
  if (!opened) return
  const stop = onChange(f.module, (c) => {
    if (c.change !== 'created' || c.by !== opened.by) return
    stop()
    const r = (c.record ?? { uuid: c.id }) as Rec
    choose(r.uuid || r.id != null ? r : { ...r, uuid: String(c.id) })
  })
  // the save is told before the form closes; anything later is not this field's
  void opened.closed.then(() => setTimeout(stop, 0))
}

// a change to the module (a form on top saved, the sync brought records) refreshes an open sheet quietly
onChange(key.value, (c) => {
  if (!c.repeat && open.value) void load(1)
})
</script>

<template>
  <button type="button" :class="[INPUT, 'press flex !h-auto min-h-9 items-center justify-between gap-2 py-1.5 text-left']" :aria-label="label" :data-testid="testid" @click="open = true">
    <span :class="['min-w-0 break-words', !shown && 'text-muted-foreground']">{{ shown || placeholder || t('pickers.choose') }}</span>
    <Icon name="ChevronDown" :size="16" class="shrink-0 text-muted-foreground" />
  </button>
  <Sheet :open="open" :title="label" tall @close="open = false">
    <div class="px-4 pb-4" data-testid="record-sheet">
      <input v-model="q" type="search" :class="INPUT" :placeholder="t('pickers.search')" :aria-label="t('pickers.search')" />
      <div class="mt-2 divide-y" role="listbox" :aria-label="label">
        <button v-for="r in rows" :key="String(r.uuid ?? r.id)" type="button" role="option" :aria-selected="String(linkOf(r)) === String(modelValue)" class="press flex w-full items-center justify-between py-3 text-left text-sm" @click="pick(r)">
          <span class="min-w-0 break-words">{{ name(r) }}</span>
          <Icon v-if="String(linkOf(r)) === String(modelValue)" name="Check" :size="16" class="text-primary" />
        </button>
      </div>
      <p v-if="!loading && !rows.length" class="py-6 text-center text-sm text-muted-foreground">{{ t('pickers.nothingFound') }}</p>
      <button v-if="page < last" type="button" class="press mt-2 w-full py-2 text-sm text-primary" :disabled="loading" @click="load(page + 1)">{{ t('pickers.showMore') }}</button>
      <button v-if="nullable && modelValue != null && modelValue !== ''" type="button" class="press mt-1 w-full py-2 text-sm text-muted-foreground" @click="pick(null)">{{ t('pickers.clear') }}</button>
    </div>
    <!-- the create row: fixed at the sheet's foot, shown whether or not anything matched -->
    <template v-if="canCreate" #footer>
      <button type="button" class="press -mx-4 -mt-3 flex w-[calc(100%+2rem)] items-center gap-2 px-4 py-3 text-left text-sm font-medium text-primary" data-testid="picker-create" @click="startCreate">
        <Icon name="Plus" :size="16" class="shrink-0" /><span class="min-w-0 break-words">{{ createLabel }}</span>
      </button>
    </template>
  </Sheet>
</template>
