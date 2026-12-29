<script setup lang="ts">
import { ApiSelect } from '@/components/app/api-select'
import { Num, motionInvalid } from '@/components/app/motion'
import { formatQuantity } from '@/app/lib/numbers'
import { toast } from '@/components/app/toast'
import { Field } from '@/components/ui/field'
import { Button } from '@/components/ui/button'
import { DropdownMenu } from '@/components/ui/dropdown-menu'
import { AppDialog } from '@/components/ui/dialog'
import { Icon } from '@/components/ui/icon'
import { Input } from '@/components/ui/input'
import { NumberInput } from '@/components/ui/number-input'
import { Label } from '@/components/ui/label'
import { Select } from '@/components/ui/select'
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { DEFAULT_VAT, fifoLots, lineCalc, linesTotals, lotsPicked, lotState, money, type DocKind, type DocLine, type LineFields, type LineItem, type LineLimit, type LinePrice, type LineWords, type Lot, type VatMode } from './lines'

/*
 * DocLines: the lines of a document as a list that never holds inputs. One read-only row per line: columns when
 * the component has room, a card per line when it does not (measured on the component). The row opens View; every
 * row carries View, Edit and Delete. Every change happens in a modal: Add and Edit share one line form (item on Add,
 * quantity, unit price from the product's price source and overridable only with permission, discount, VAT, the line
 * total live); Delete asks once in a small dialog, with no YES gate, because a line is an unsaved change of the document.
 * Lot picking (`lots`) sits in the line form, filled oldest first (FIFO). Read-only shows the list with View only. The
 * component names no product record: items, prices and lots come from props, the picker is an ApiSelect module.
 *
 * What is sold is sometimes chosen by more than its name (which batch, when it expires, how many are left). `picker` then
 * shows the product's own list first and the same line form opens with that item fixed. The discount may be money
 * (`discountAmount`), the quantity counted in a unit (`units`), and a line may hold the product's own fields (`lineFields`).
 */
const props = withDefaults(
  defineProps<{
    modelValue: DocLine[]
    kind?: DocKind
    readonly?: boolean
    /** The ApiSelect module the item picker searches. */
    itemModule?: string
    itemOf?: (id: DocLine['item']) => LineItem
    /** The product's price resolution for an item (price list, location, date). */
    priceOf?: ((id: DocLine['item']) => LinePrice | null) | null
    /** false locks the unit price (sale kind) for users without the override permission. */
    canOverridePrice?: boolean
    lots?: boolean
    lotsOf?: (id: DocLine['item']) => Lot[]
    limitOf?: ((line: DocLine) => LineLimit | null) | null
    /** Field errors per line from the API (422), keyed by the line's client id. */
    errors?: Record<string, string>
    /** An error for the lines as a whole. */
    error?: string
    totals?: boolean
    /** Shown beside the total and in the price label ('TZS'); empty shows numbers only. */
    currency?: string
    /** The unit price includes VAT (sale and purchase); VAT is taken out of each line, not added. */
    pricesIncludeVat?: boolean
    /** Prices before VAT: each line shows its amount before VAT and its own VAT beside it (rounded per line); totals read total before VAT, VAT, total. */
    vatBeside?: boolean
    /** The business charges no VAT: no VAT column, row or field, and a saved line has VAT 0. */
    noVat?: boolean
    /** Add shows the product's own list instead of the item picker: it calls pick(id), and the line form opens with that item fixed. `taken`: the items already on the document. */
    picker?: ((o: { taken: DocLine['item'][]; pick: (id: DocLine['item']) => void }) => void) | null
    /** The discount is an amount of money, up to the line's own amount (the model's LINES say 'discount' => 'amount'). */
    discountAmount?: boolean
    /** Why a typed quantity cannot be right (a barcode scanned into it), or nothing: the one before stays, with these words under it. A limit is limitOf's. */
    refuseQty?: ((value: string) => string | null | undefined) | null
    /** The units a quantity may be counted in, kept as line.unit. */
    units?: { value: string; label: string; plural?: string }[] | null
    /** The product's own fields on a line, drawn in the slots line-top, line-bottom and line-view. */
    lineFields?: LineFields | null
    /** Add waits: other fields of the document come first. */
    addOff?: boolean
    /** The product's own words in the line form. */
    words?: LineWords
    addLabel?: string
    emptyText?: string
  }>(),
  {
    kind: 'sale',
    readonly: false,
    itemModule: 'items',
    itemOf: (id: DocLine['item']) => ({ name: String(id) }),
    priceOf: null,
    canOverridePrice: true,
    lots: false,
    lotsOf: () => [],
    limitOf: null,
    errors: () => ({}),
    error: '',
    totals: true,
    currency: '',
    pricesIncludeVat: false,
    vatBeside: false,
    noVat: false,
    picker: null,
    discountAmount: false,
    refuseQty: null,
    units: null,
    lineFields: null,
    addOff: false,
    words: () => ({}),
    addLabel: '',
    emptyText: '',
  },
)
const emit = defineEmits<{ 'update:modelValue': [lines: DocLine[]]; 'open-item': [id: DocLine['item']] }>()
defineSlots<{
  /** The product's own fields, above the quantity (`x`: what lineFields.from gave; `error`: this item is taken). */
  'line-top'?: (o: { x: Record<string, unknown>; error?: string }) => unknown
  /** Its own fields under the discount. */
  'line-bottom'?: (o: { x: Record<string, unknown> }) => unknown
  /** What they show in View. */
  'line-view'?: (o: { line: DocLine }) => unknown
}>()
const { t, locale } = useI18n()

/* the list measures its own width (like ListRows) */
const root = ref<HTMLElement | null>(null)
const width = ref(1024)
let ro: ResizeObserver | null = null
onMounted(() => {
  const w0 = root.value?.clientWidth
  if (w0) width.value = w0
  if (typeof ResizeObserver === 'undefined' || !root.value) return
  ro = new ResizeObserver((es) => {
    const w = Math.round(es[0].contentRect.width)
    if (w > 0) width.value = w
  })
  ro.observe(root.value)
})
onBeforeUnmount(() => ro?.disconnect())

const priced = computed(() => props.kind !== 'stock')
const inc = computed(() => props.pricesIncludeVat && priced.value && !props.noVat)
const mode = computed<VatMode>(() => (!priced.value ? '' : props.noVat ? 'none' : props.vatBeside && !inc.value ? 'beside' : ''))
const beside = computed(() => mode.value === 'beside')
const vatShown = computed(() => priced.value && mode.value !== 'none')
/** The unit as the quantity reads: 1 month, 12 months. */
const unitOf = (l: { item: DocLine['item'] | ''; qty: number | string; unit?: string }) => {
  const u = props.units?.find((x) => x.value === l.unit)
  if (u) return Number(l.qty) === 1 ? u.label : (u.plural ?? u.label)
  const it = l.item === '' ? undefined : props.itemOf(l.item)
  return (Number(l.qty) === 1 ? it?.unit : (it?.units ?? it?.unit)) ?? ''
}
/** The document says what its discount is, so a line from anywhere is worked out alike. */
const asked = <L extends Pick<DocLine, 'qty' | 'price' | 'disc' | 'discAmount' | 'vat'>>(l: L): L => (props.discountAmount ? { ...l, discAmount: true } : l)
const calc = (l: Pick<DocLine, 'qty' | 'price' | 'disc' | 'discAmount' | 'vat'>) => lineCalc(asked(l), inc.value, mode.value)
const discText = (l: Pick<DocLine, 'disc' | 'discAmount'>) => (props.discountAmount || l.discAmount ? money(Number(l.disc)) : `${l.disc}%`)
const wide = computed(() => width.value >= (beside.value ? 640 : priced.value ? 560 : 440))
// Two facts per column: item | quantity over price | amount over its VAT | ⋮ (no ⋮ when read-only: a click opens the line)
const tpl = computed(() => {
  const act = props.readonly ? '' : ' 2rem'
  if (priced.value) return `minmax(0,1fr) ${inc.value ? '10rem' : '9rem'} ${beside.value ? '7rem 6rem' : '9.5rem'}${act}`
  return `minmax(0,1fr) 6rem${props.lots ? ' 8rem' : ''}${act}`
})
/** Under a line's amount: its VAT ("incl. VAT 18% · 2,700", "+ VAT 18% · 2,700", "no VAT"). */
const vatNote = (l: DocLine) => (!Number(l.vat) ? t('docLines.noVat') : t(inc.value ? 'docLines.vatIn' : beside.value ? 'docLines.vatBeside' : 'docLines.vatOn', { rate: formatQuantity(l.vat), tax: money(calc(l).tax) }))
const lineMenu = computed(() => [
  { id: 'view', label: t('docLines.menu.view'), icon: 'Eye' },
  { id: 'edit', label: t('docLines.menu.edit'), icon: 'Pencil' },
  { separator: true },
  { id: 'delete', label: t('docLines.menu.remove'), icon: 'Trash2', destructive: true },
])
function onLineMenu(it: { id?: string }, l: DocLine) {
  if (it.id === 'view') view(l)
  else if (it.id === 'edit') edit(l)
  else if (it.id === 'delete') askDelete(l)
}
const T = computed(() => linesTotals(props.modelValue.map(asked), inc.value, mode.value))
const cur = (v: number) => (props.currency ? `${props.currency} ${money(v)}` : money(v))
const addText = computed(() => props.addLabel || t('docLines.add'))
const set = (lines: DocLine[]) => emit('update:modelValue', lines)
const nameOf = (l: DocLine) => props.itemOf(l.item).name
const limit = (l: DocLine) => (props.limitOf ? props.limitOf(l) : null)
const lineErr = (l: DocLine) => {
  if (props.errors[l.id]) return props.errors[l.id]
  const lim = limit(l)
  return lim && lim.max !== null && lim.max !== undefined && Number(l.qty) > lim.max ? t('docLines.over', { label: lim.label }) : ''
}
const overridden = (l: DocLine) => {
  if (!props.priceOf || props.kind !== 'sale') return false
  const pr = props.priceOf(l.item)
  return !!pr && Number(l.price) !== Number(pr.price)
}
/* a line is found by its id: the same line can come back as another object, depending on how the page keeps its list */
const idx = (l: DocLine | null) => (l ? props.modelValue.findIndex((x) => x.id === l.id) + 1 : 0)

/* one modal for a line: view (read), edit (change), add (new); changes are staged on the document, its Save keeps them */
type Draft = { item: DocLine['item'] | ''; qty: string | number; price: string | number; list: string; disc: string | number; vat: string | number; unit: string }
interface LotRow extends Lot {
  take: number | string
}
const M = reactive<{ open: boolean; mode: 'view' | 'edit' | 'add'; line: DocLine | null; d: Draft; x: Record<string, unknown> | null; err: Record<string, string>; lots: LotRow[] }>({
  open: false,
  mode: 'view',
  line: null,
  d: { item: '', qty: 1, price: 0, list: '', disc: 0, vat: DEFAULT_VAT, unit: '' },
  x: null,
  err: {},
  lots: [],
})
const formEl = ref<HTMLElement | null>(null)
const priceLocked = computed(() => !props.canOverridePrice && props.kind === 'sale')
const lotRows = (item: DocLine['item'], picked: DocLine['lots']): LotRow[] => {
  const m = new Map((picked ?? []).map((x) => [x.lot, x.qty]))
  return [...props.lotsOf(item)].sort((a, b) => (a.at > b.at ? 1 : a.at < b.at ? -1 : 0)).map((x) => ({ ...x, take: m.get(x.id) ?? 0 }))
}
function open(mode: 'view' | 'edit' | 'add', l?: DocLine) {
  M.mode = mode
  M.line = l ?? null
  M.err = {}
  const unit = l?.unit || props.units?.[0]?.value || ''
  M.x = l && props.lineFields ? props.lineFields.from(l.item, l) : null
  M.d = l
    ? { item: l.item, qty: l.qty, price: l.price ?? 0, list: l.list ?? '', disc: l.disc ?? 0, vat: l.vat ?? DEFAULT_VAT, unit }
    : { item: '', qty: 1, price: 0, list: '', disc: 0, vat: vatShown.value ? DEFAULT_VAT : 0, unit }
  M.lots = l && props.lots ? lotRows(l.item, l.lots) : []
  M.open = true
}
const view = (l: DocLine) => open('view', l)
const edit = (l: DocLine) => !props.readonly && open('edit', l)
function addLine() {
  if (!props.picker) return open('add')
  props.picker({
    taken: props.modelValue.map((x) => x.item),
    pick: (id) => {
      open('add')
      void nextTick(() => (M.d.item = id)) // as if picked in the form: its price, lots and own fields follow
    },
  })
}
function backToList() {
  M.open = false
  addLine()
}

function fifo() {
  const f = fifoLots(M.lots, M.d.qty)
  for (const r of M.lots) r.take = f.find((x) => x.lot === r.id)?.qty ?? 0
}
/* picking the item in Add fills its price and, for lots, the oldest-first pick */
watch(
  () => M.d.item,
  (id, old) => {
    if (M.mode !== 'add' || id === '' || id === old) return
    const pr = props.priceOf ? props.priceOf(id) : null
    if (pr) {
      M.d.price = pr.price
      M.d.list = pr.list ?? ''
    }
    if (props.lineFields) M.x = props.lineFields.from(id, null)
    if (props.lots) {
      M.lots = lotRows(id, [])
      fifo()
    }
  },
)
const same = computed(() => (M.mode === 'add' && M.d.item !== '' && !props.lots && !props.lineFields ? props.modelValue.findIndex((x) => x.item === M.d.item) : -1))
const mLimit = computed(() => (M.d.item !== '' ? limit({ id: M.line?.id ?? '', item: M.d.item, qty: M.d.qty }) : null))
const mCalc = computed(() => calc(M.d))
const mPicked = computed(() => M.lots.reduce((a, r) => a + (Number(r.take) || 0), 0))
const titleOf = computed(() => (props.words.title && M.mode !== 'view' ? props.words.title : M.mode === 'add' ? addText.value : M.d.item !== '' ? props.itemOf(M.d.item).name : ''))

/* leaving the field by Enter (as a scanner does) or by a click on Save refuses the number; that same Enter or click must not save the line with the old one */
let justRefused = false
function refused(why: string) {
  M.err = { ...M.err, qty: why }
  justRefused = true
  setTimeout(() => (justRefused = false), 400)
}
function save() {
  if (justRefused) return
  const e: Record<string, string> = {}
  if (M.d.item === '') e.item = t('docLines.errors.item')
  if (!(Number(M.d.qty) > 0)) e.qty = t('docLines.errors.qty')
  if (priced.value && !(Number(M.d.price) >= 0)) e.price = t('docLines.errors.price')
  const max = props.picker ? mLimit.value?.max : null
  const already = same.value > -1 ? Number(props.modelValue[same.value].qty) || 0 : 0
  if (!e.qty && max !== null && max !== undefined && Number(M.d.qty) + already > max) e.qty = props.words.tooMany?.(max) ?? t('docLines.errors.tooMany', { max: formatQuantity(max) })
  if (props.kind === 'sale') {
    const most = props.discountAmount ? (Number(M.d.qty) || 0) * (Number(M.d.price) || 0) : 100
    if (!(Number(M.d.disc) >= 0 && Number(M.d.disc) <= most)) e.disc = t(props.discountAmount ? 'docLines.errors.discAmount' : 'docLines.errors.disc')
  }
  let item = M.d.item as DocLine['item']
  if (props.lineFields && M.x && !e.item) {
    const own = props.lineFields
    item = own.key(item, M.x)
    if (props.modelValue.some((x) => x.id !== M.line?.id && own.same(x.item, item))) e.fields = own.taken ?? t('docLines.errors.taken')
  }
  M.err = e
  if (Object.keys(e).length) {
    motionInvalid(formEl.value)
    return
  }
  const vals: Partial<DocLine> = { qty: Number(M.d.qty), price: Number(M.d.price) || 0, list: M.d.list || '', disc: Number(M.d.disc) || 0, vat: vatShown.value ? Number(M.d.vat) || 0 : 0 }
  if (props.discountAmount) vals.discAmount = true
  if (props.units) vals.unit = M.d.unit
  if (props.lineFields && M.x) Object.assign(vals, { item }, props.lineFields.vals(M.x))
  if (props.lots) vals.lots = M.lots.filter((r) => Number(r.take) > 0).map((r) => ({ lot: r.id, qty: Math.min(Number(r.take), r.qty) }))
  if (M.mode === 'edit' && M.line) {
    const line = M.line
    set(props.modelValue.map((x) => (x.id === line.id ? { ...x, ...vals } : x)))
    toast(props.words.updated ?? t('docLines.toast.updated'), props.itemOf(line.item).name, 'Pencil')
  } else if (same.value > -1) {
    const s = props.modelValue[same.value]
    const qty = (Number(s.qty) || 0) + Number(vals.qty)
    set(props.modelValue.map((x) => (x.id === s.id ? { ...x, qty, ...(props.discountAmount ? { disc: (Number(s.disc) || 0) + Number(vals.disc) } : {}) } : x)))
    toast(t('docLines.toast.addedTo', { n: same.value + 1 }), t('docLines.toast.addedToBody', { name: props.itemOf(s.item).name, qty: formatQuantity(qty) }), 'Plus')
  } else {
    set([...props.modelValue, { id: `ln-${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 7)}`, item, lots: [], ...vals } as DocLine])
    toast(props.words.added ?? t('docLines.toast.added'), props.itemOf(item).name, 'Plus')
  }
  M.open = false
}
function cancel() {
  if (M.line && M.mode === 'edit') M.mode = 'view'
  else M.open = false
}

/* delete: a short confirm, no YES gate (the line is part of the document's unsaved changes, not a record of its own) */
const D = reactive<{ open: boolean; line: DocLine | null }>({ open: false, line: null })
function askDelete(l: DocLine | null) {
  if (props.readonly || !l) return
  D.line = l
  D.open = true
}
function doDelete() {
  const l = D.line
  if (!l) return
  set(props.modelValue.filter((x) => x.id !== l.id))
  D.open = false
  if (M.open && M.line?.id === l.id) M.open = false
  toast(t('docLines.toast.removed'), nameOf(l), 'Trash2')
}
const deleteWhat = computed(() => {
  const l = D.line
  if (!l) return ''
  const it = props.itemOf(l.item)
  return [it.name, `${formatQuantity(l.qty)}${unitOf(l) ? ` ${unitOf(l)}` : ''}`, ...(priced.value ? [cur(calc(l).total)] : [])].join(' · ')
})
const fmtDay = (at: string) => {
  const dt = new Date(at)
  return Number.isNaN(dt.getTime()) ? at : dt.toLocaleDateString(locale.value, { day: 'numeric', month: 'short', year: 'numeric' })
}
</script>

<template>
  <div ref="root" class="grid min-w-0 gap-2" data-doclines>
    <p v-if="error" class="rounded-md border border-destructive/40 bg-destructive/10 px-3 py-2 text-sm text-destructive" role="alert">{{ error }}</p>
    <div class="flex items-center justify-between gap-2">
      <p class="tnum text-xs text-muted-foreground">{{ t('docLines.count', { n: modelValue.length }, modelValue.length) }}<template v-if="!priced && modelValue.length"> · {{ t('docLines.units', { n: formatQuantity(T.qty) }) }}</template></p>
      <Button v-if="!readonly" size="sm" variant="outline" data-doclines-add :disabled="addOff" @click="addLine"><Icon name="Plus" :size="14" />{{ addText }}</Button>
    </div>
    <div class="min-w-0 overflow-hidden rounded-lg border">
      <!-- A line is one unit; each column carries two facts (item over its code, quantity
           over price, amount over its VAT). Wide: columns. Narrow: one stacked row per line, nothing cut off. A click opens the
           line (view, then edit or remove); the ⋮ menu is the shortcut. No editing in the row. -->
      <template v-if="wide && modelValue.length">
        <div class="grid h-9 items-center gap-x-4 border-b bg-muted/40 px-4 text-xs font-medium text-muted-foreground" :style="{ gridTemplateColumns: tpl }">
          <span>{{ t('docLines.cols.item') }}</span>
          <span class="text-right">{{ priced ? t('docLines.cols.qtyPrice') : t('docLines.cols.qty') }}</span>
          <span v-if="priced" class="text-right">{{ t(beside ? 'docLines.cols.beforeVat' : 'docLines.cols.amount') }}</span>
          <span v-if="beside" class="text-right">{{ t('docLines.totals.vat') }}</span>
          <span v-if="!priced && lots">{{ t('docLines.cols.lots') }}</span>
          <span v-if="!readonly" class="sr-only">{{ t('docLines.cols.actions') }}</span>
        </div>
        <div v-for="(l, i) in modelValue" :key="l.id" :class="['relative grid items-center gap-x-4 border-b px-4 py-2.5 last:border-b-0 hover:bg-muted/40', lineErr(l) && 'bg-destructive/5']" :style="{ gridTemplateColumns: tpl }" data-line>
          <button type="button" class="absolute inset-0 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-ring" :aria-label="t('docLines.aria.view', { n: i + 1, name: nameOf(l) })" @click="view(l)"></button>
          <div class="min-w-0">
            <p class="truncate text-sm font-medium">{{ nameOf(l) }}</p>
            <p class="truncate text-xs text-muted-foreground"><span class="font-mono">{{ itemOf(l.item).sku }}</span><span v-if="l.list"> · {{ l.list }}</span><span v-if="overridden(l)" class="text-warning"> · {{ t('docLines.priceChanged') }}</span><template v-if="limit(l)"> · {{ limit(l)!.label }}</template></p>
            <p v-if="lineErr(l)" class="text-xs text-destructive">{{ lineErr(l) }}</p>
          </div>
          <div class="tnum text-right">
            <p class="text-sm">{{ formatQuantity(l.qty) }}<span class="ml-1 text-xs text-muted-foreground">{{ unitOf(l) }}</span><template v-if="priced"> × {{ money(Number(l.price)) }}<span v-if="inc" class="text-xs text-muted-foreground"> {{ t('docLines.inclVat') }}</span></template></p>
            <!-- an inclusive price shows its excl. figure too; a sale's discount under it -->
            <p v-if="priced && (inc || (kind === 'sale' && Number(l.disc)))" class="text-xs text-muted-foreground"><template v-if="inc">{{ money(calc(l).unitNet) }} {{ t('docLines.exclVat') }}</template><template v-if="inc && kind === 'sale' && Number(l.disc)"> · </template><template v-if="kind === 'sale' && Number(l.disc)">− {{ discText(l) }}</template></p>
          </div>
          <div v-if="priced" class="tnum text-right">
            <p class="text-sm font-semibold">{{ money(beside ? calc(l).net : calc(l).total) }}</p>
            <p v-if="vatShown && !beside" class="text-xs text-muted-foreground">{{ vatNote(l) }}</p>
          </div>
          <div v-if="beside" class="tnum text-right text-muted-foreground">
            <p class="text-sm">{{ money(calc(l).tax) }}</p>
            <p class="text-xs">{{ formatQuantity(l.vat ?? DEFAULT_VAT) }}%</p>
          </div>
          <span v-if="!priced && lots" :class="['tnum inline-flex items-center gap-1 text-xs', lotState(l) === 'ok' ? 'text-muted-foreground' : 'text-warning']"><Icon :name="lotState(l) === 'ok' ? 'CircleCheck' : 'TriangleAlert'" :size="12" />{{ t('docLines.picked', { got: lotsPicked(l), need: l.qty }) }}</span>
          <div v-if="!readonly" class="relative z-10 flex justify-end">
            <DropdownMenu :items="lineMenu" @select="(it) => onLineMenu(it, l)"><template #trigger><Button variant="ghost" size="icon-sm" :aria-label="t('docLines.aria.menu', { n: i + 1 })"><Icon name="EllipsisVertical" :size="15" /></Button></template></DropdownMenu>
          </div>
        </div>
      </template>
      <template v-else-if="modelValue.length">
        <div v-for="(l, i) in modelValue" :key="l.id" :class="['relative grid grid-cols-[minmax(0,1fr)] gap-1 border-b px-4 py-3 last:border-b-0', lineErr(l) && 'bg-destructive/5']" data-line>
          <button type="button" class="absolute inset-0 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-ring" :aria-label="t('docLines.aria.view', { n: i + 1, name: nameOf(l) })" @click="view(l)"></button>
          <div class="flex items-start gap-3">
            <div class="min-w-0 flex-1">
              <p class="break-words text-sm font-medium">{{ nameOf(l) }}</p>
              <p class="break-words text-xs text-muted-foreground"><span class="font-mono">{{ itemOf(l.item).sku }}</span><template v-if="limit(l)"> · {{ limit(l)!.label }}</template></p>
            </div>
            <span v-if="priced" class="tnum shrink-0 text-sm font-semibold">{{ money(beside ? calc(l).net : calc(l).total) }}</span>
            <div v-if="!readonly" class="relative z-10 -mr-2 -mt-1 shrink-0">
              <DropdownMenu :items="lineMenu" @select="(it) => onLineMenu(it, l)"><template #trigger><Button variant="ghost" size="icon-sm" :aria-label="t('docLines.aria.menu', { n: i + 1 })"><Icon name="EllipsisVertical" :size="15" /></Button></template></DropdownMenu>
            </div>
          </div>
          <p class="tnum flex flex-wrap items-center gap-x-1 text-xs text-muted-foreground">
            <span class="text-sm text-foreground">{{ formatQuantity(l.qty) }} {{ unitOf(l) }}</span>
            <template v-if="priced"><span>× {{ money(Number(l.price)) }}{{ inc ? ` ${t('docLines.inclVat')}` : '' }}</span><span v-if="inc">({{ money(calc(l).unitNet) }} {{ t('docLines.exclVat') }})</span><span v-if="kind === 'sale' && Number(l.disc)">· − {{ discText(l) }}</span><span v-if="vatShown">· {{ vatNote(l) }}</span></template>
            <span v-if="overridden(l)" class="text-warning">· {{ t('docLines.priceChanged') }}</span>
            <span v-if="lots" :class="['inline-flex items-center gap-1', lotState(l) === 'ok' ? '' : 'text-warning']">· <Icon :name="lotState(l) === 'ok' ? 'CircleCheck' : 'TriangleAlert'" :size="11" />{{ t('docLines.picked', { got: lotsPicked(l), need: l.qty }) }}</span>
          </p>
          <p v-if="lineErr(l)" class="text-xs text-destructive">{{ lineErr(l) }}</p>
        </div>
      </template>
      <div v-if="!modelValue.length" class="grid justify-items-center gap-2 px-4 py-8 text-center text-sm text-muted-foreground">
        <Icon name="PackageOpen" :size="20" /><span>{{ readonly ? t('docLines.emptyReadonly') : emptyText || t('docLines.empty') }}</span>
        <Button v-if="!readonly" size="sm" :disabled="addOff" @click="addLine"><Icon name="Plus" :size="14" />{{ addText }}</Button>
      </div>
    </div>
    <!-- totals -->
    <div v-if="totals && priced && modelValue.length" class="tnum ml-auto grid w-full max-w-xs gap-1 text-sm" data-doclines-totals>
      <template v-if="inc">
        <div v-if="T.disc" class="flex justify-between gap-4 text-muted-foreground"><span>{{ t('docLines.totals.discountIncl') }}</span><span>− {{ money(T.disc) }}</span></div>
        <div class="flex justify-between gap-4 text-muted-foreground"><span>{{ t('docLines.totals.subtotalExcl') }}</span><Num :value="T.net" :format="money" /></div>
        <div class="flex justify-between gap-4 text-muted-foreground"><span>{{ t('docLines.totals.vat') }}</span><Num :value="T.tax" :format="money" /></div>
        <div class="flex justify-between gap-4 border-t pt-1.5 text-base font-semibold"><span>{{ t('docLines.totals.totalIncl') }}</span><Num :value="T.total" :format="cur" /></div>
      </template>
      <template v-else>
        <div v-if="!mode || T.disc" class="flex justify-between gap-4 text-muted-foreground"><span>{{ t(mode ? 'docLines.totals.beforeDiscount' : 'docLines.totals.subtotal') }}</span><Num :value="T.net + T.disc" :format="money" /></div>
        <div v-if="T.disc" class="flex justify-between gap-4 text-muted-foreground"><span>{{ t('docLines.totals.discount') }}</span><span>− {{ money(T.disc) }}</span></div>
        <div v-if="beside" class="flex justify-between gap-4 text-muted-foreground"><span>{{ t('docLines.totals.beforeVat') }}</span><Num :value="T.net" :format="money" /></div>
        <div v-if="vatShown" class="flex justify-between gap-4 text-muted-foreground"><span>{{ t('docLines.totals.vat') }}</span><Num :value="T.tax" :format="money" /></div>
        <div class="flex justify-between gap-4 border-t pt-1.5 text-base font-semibold"><span>{{ t('docLines.totals.total') }}</span><Num :value="T.total" :format="cur" /></div>
      </template>
    </div>

    <!-- the line: view, edit or add -->
    <AppDialog v-model:open="M.open" :title="titleOf" :description="M.mode === 'add' ? t('docLines.modal.newLine') : t('docLines.modal.line', { n: idx(M.line) })">
      <div class="grid gap-4" data-doclines-modal>
        <p v-if="M.mode !== 'add'" class="-mt-2 font-mono text-xs text-muted-foreground">{{ M.d.item !== '' ? itemOf(M.d.item).sku : '' }}</p>
        <template v-if="M.mode === 'view'">
          <dl class="grid grid-cols-[auto_minmax(0,1fr)] gap-x-6 gap-y-2 text-sm">
            <dt class="text-muted-foreground">{{ t('docLines.modal.quantity') }}</dt>
            <dd class="tnum text-right">{{ formatQuantity(M.d.qty) }} {{ unitOf(M.d) }}</dd>
            <template v-if="mLimit"><dt class="text-muted-foreground">{{ t('docLines.modal.limit') }}</dt><dd class="text-right">{{ mLimit.label }}</dd></template>
            <template v-if="priced">
              <dt class="text-muted-foreground">{{ inc ? t('docLines.modal.unitPriceIncl') : t('docLines.modal.unitPrice') }}</dt>
              <dd class="tnum text-right">{{ money(Number(M.d.price)) }}<span v-if="M.d.list" class="block text-xs text-muted-foreground">{{ M.d.list }}</span></dd>
              <template v-if="inc"><dt class="text-muted-foreground">{{ t('docLines.modal.unitPriceExcl') }}</dt><dd class="tnum text-right">{{ money(mCalc.unitNet) }}</dd></template>
              <template v-if="kind === 'sale'"><dt class="text-muted-foreground">{{ t('docLines.modal.discount') }}</dt><dd class="tnum text-right">{{ Number(M.d.disc) ? (discountAmount || M.line?.discAmount ? `− ${money(mCalc.disc)}` : `${M.d.disc}% · − ${money(mCalc.disc)}`) : t('docLines.modal.none') }}</dd></template>
              <template v-if="vatShown">
                <dt class="text-muted-foreground">{{ inc ? t('docLines.modal.netExcl') : beside ? t('docLines.totals.beforeVat') : t('docLines.modal.net') }}</dt><dd class="tnum text-right">{{ money(mCalc.net) }}</dd>
                <dt class="text-muted-foreground">{{ inc ? t('docLines.modal.vatInside', { rate: M.d.vat }) : t('docLines.modal.vat', { rate: M.d.vat }) }}</dt><dd class="tnum text-right">{{ money(mCalc.tax) }}</dd>
              </template>
            </template>
          </dl>
          <p v-if="priced" class="tnum -mt-2 flex justify-between border-t pt-2 text-sm font-semibold"><span>{{ t('docLines.modal.lineTotal') }}</span><span>{{ cur(mCalc.total) }}</span></p>
          <slot v-if="M.line" name="line-view" :line="M.line" />
          <div v-if="lots" class="grid gap-1.5">
            <p class="text-sm font-medium">{{ t('docLines.modal.lots') }}</p>
            <div v-for="r in M.lots.filter((x) => Number(x.take) > 0)" :key="r.id" class="flex justify-between rounded-md border px-3 py-2 text-sm"><span class="font-mono">{{ r.code }}</span><span class="tnum">{{ r.take }}</span></div>
            <p v-if="!M.lots.some((x) => Number(x.take) > 0)" class="text-sm text-muted-foreground">{{ t('docLines.modal.noLots') }}</p>
          </div>
        </template>
        <form v-else id="doclines-form" ref="formEl" class="grid gap-4" novalidate @submit.prevent="save">
          <!-- picked in the product's own list: what it is and what it was chosen by, no longer a field -->
          <dl v-if="picker && M.d.item !== ''" class="grid grid-cols-2 gap-x-4 gap-y-3 text-sm" data-doclines-facts>
            <div class="min-w-0"><dt class="text-xs text-muted-foreground">{{ t('docLines.modal.item') }}</dt><dd class="font-semibold [overflow-wrap:anywhere]">{{ itemOf(M.d.item).name }}</dd></div>
            <div v-for="f in itemOf(M.d.item).facts ?? []" :key="f[0]" class="min-w-0"><dt class="text-xs text-muted-foreground">{{ f[0] }}</dt><dd class="tnum [overflow-wrap:anywhere]">{{ f[1] }}</dd></div>
            <div v-if="mLimit && mLimit.max !== null && mLimit.max !== undefined" class="min-w-0"><dt class="text-xs text-muted-foreground">{{ t('docLines.modal.available') }}</dt><dd class="tnum">{{ formatQuantity(mLimit.max) }}</dd></div>
          </dl>
          <p v-if="picker && same > -1" class="-mt-2 text-xs text-muted-foreground">{{ t('docLines.modal.sameLine', { n: same + 1 }) }}</p>
          <div v-if="M.mode === 'add' && !picker" class="grid gap-1.5">
            <ApiSelect :model-value="M.d.item === '' ? null : M.d.item" :module="itemModule" :label="t('docLines.modal.item')" required :placeholder="t('docLines.modal.itemPlaceholder')" :error="M.err.item" @update:model-value="(v) => (M.d.item = v === null || v === undefined || Array.isArray(v) ? '' : v)" />
            <p v-if="!M.err.item && same > -1" class="text-xs text-muted-foreground">{{ t('docLines.modal.sameLine', { n: same + 1 }) }}</p>
          </div>
          <slot v-if="M.x" name="line-top" :x="M.x" :error="M.err.fields" />
          <p v-if="M.err.fields && !$slots['line-top']" class="text-xs text-destructive" role="alert">{{ M.err.fields }}</p>
          <div class="grid gap-1.5">
            <Label for="dl-qty" required>{{ t('docLines.modal.quantity') }}</Label>
            <NumberInput id="dl-qty" v-model="M.d.qty" :refuse="refuseQty" @refused="refused" />
            <p v-if="M.err.qty" class="text-xs text-destructive">{{ M.err.qty }}</p>
            <p v-else-if="mLimit" class="text-xs text-muted-foreground">{{ mLimit.label }}</p>
          </div>
          <template v-if="priced">
            <div class="grid gap-1.5">
              <Label for="dl-price" required>{{ words.price ? words.price : !vatShown ? (currency ? t('docLines.modal.priceLabelCurPlain', { currency }) : t('docLines.modal.unitPrice')) : inc ? (currency ? t('docLines.modal.priceLabelCurIncl', { currency }) : t('docLines.modal.priceLabelIncl')) : currency ? t('docLines.modal.priceLabelCur', { currency }) : t('docLines.modal.priceLabel') }}</Label>
              <NumberInput id="dl-price" v-model="M.d.price" :decimals="2" :disabled="priceLocked" />
              <p v-if="M.err.price" class="text-xs text-destructive">{{ M.err.price }}</p>
              <p v-else-if="priceLocked" class="text-xs text-muted-foreground">{{ t('docLines.modal.priceLocked') }}</p>
              <p v-else-if="inc" class="tnum text-xs text-muted-foreground" data-doclines-excl>{{ t('docLines.modal.exclLive', { amount: money(mCalc.unitNet) }) }}<template v-if="M.d.list"> · {{ t('docLines.modal.from', { list: M.d.list }) }}</template></p>
              <p v-else-if="M.d.list" class="text-xs text-muted-foreground">{{ t('docLines.modal.from', { list: M.d.list }) }}</p>
            </div>
            <div class="grid grid-cols-2 gap-3">
              <Field v-if="kind === 'sale'" id="dl-disc" :label="discountAmount ? (words.discount ?? t('docLines.modal.discAmountLabel')) : t('docLines.modal.discLabel')" :error="M.err.disc">
                <NumberInput v-model="M.d.disc" :decimals="2" />
              </Field>
              <Field v-if="vatShown" id="dl-vat" :label="t('docLines.modal.vatLabel')"><Input v-model="M.d.vat" inputmode="decimal" class="tnum" /></Field>
              <Field v-if="units" id="dl-unit" :label="words.unit ?? t('docLines.modal.unit')"><Select v-model="M.d.unit" :aria-label="words.unit ?? t('docLines.modal.unit')" :options="units" /></Field>
            </div>
            <slot v-if="M.x" name="line-bottom" :x="M.x" />
            <p class="tnum flex justify-between rounded-md bg-muted/50 px-3 py-2 text-sm"><span class="text-muted-foreground"><template v-if="beside">{{ t('docLines.totals.beforeVat') }} · {{ t('docLines.totals.vat') }} {{ money(mCalc.tax) }}</template><template v-else>{{ t(vatShown ? 'docLines.modal.lineTotalLive' : 'docLines.modal.lineTotal') }}<template v-if="inc"> · {{ t('docLines.modal.lineVatInside', { amount: money(mCalc.tax) }) }}</template></template></span><span class="font-semibold">{{ cur(beside ? mCalc.net : mCalc.total) }}</span></p>
          </template>
          <div v-if="lots && M.d.item !== ''" class="grid gap-1.5">
            <div class="flex items-center justify-between gap-2">
              <p class="text-sm font-medium">{{ t('docLines.modal.lots') }}</p>
              <Button type="button" variant="ghost" size="sm" @click="fifo"><Icon name="ListOrdered" :size="14" />{{ t('docLines.modal.oldestFirst') }}</Button>
            </div>
            <div class="grid max-h-56 gap-1.5 overflow-y-auto">
              <div v-for="r in M.lots" :key="r.id" class="grid grid-cols-[minmax(0,1fr)_5.5rem] items-center gap-3 rounded-md border px-3 py-2">
                <div class="min-w-0"><p class="truncate font-mono text-sm">{{ r.code }}</p><p class="tnum text-xs text-muted-foreground">{{ t('docLines.modal.received', { date: fmtDay(r.at), qty: formatQuantity(r.qty) }) }}</p></div>
                <NumberInput v-model="r.take" class="h-8 text-right" :aria-label="t('docLines.aria.takeFrom', { code: r.code })" />
              </div>
              <p v-if="!M.lots.length" class="py-4 text-center text-sm text-muted-foreground">{{ t('docLines.modal.noStock') }}</p>
            </div>
            <p :class="['tnum text-xs', mPicked === Number(M.d.qty) ? 'text-muted-foreground' : 'text-warning']">{{ t('docLines.picked', { got: formatQuantity(mPicked), need: formatQuantity(Number(M.d.qty) || 0) }) }}</p>
          </div>
        </form>
      </div>
      <template #footer>
        <template v-if="M.mode === 'view'">
          <Button variant="ghost" class="sm:mr-auto" @click="M.d.item !== '' && emit('open-item', M.d.item)"><Icon name="ExternalLink" :size="14" />{{ t('docLines.modal.openItem') }}</Button>
          <template v-if="!readonly">
            <Button variant="outline" class="text-destructive hover:text-destructive" @click="askDelete(M.line)"><Icon name="Trash2" :size="14" />{{ t('docLines.modal.delete') }}</Button>
            <Button @click="M.mode = 'edit'"><Icon name="Pencil" :size="14" />{{ t('docLines.modal.edit') }}</Button>
          </template>
        </template>
        <template v-else>
          <Button v-if="picker && M.mode === 'add'" type="button" variant="outline" class="sm:mr-auto" @click="backToList"><Icon name="ArrowLeft" :size="14" />{{ words.back ?? t('docLines.modal.backToList') }}</Button>
          <Button v-if="M.line && M.mode === 'edit'" type="button" variant="outline" @click="cancel">{{ t('docLines.modal.cancel') }}</Button>
          <Button type="submit" form="doclines-form"><Icon name="Check" :size="14" />{{ M.mode === 'add' ? (words.add ?? t('docLines.modal.addLine')) : (words.save ?? t('docLines.modal.saveLine')) }}</Button>
        </template>
      </template>
    </AppDialog>
    <!-- delete -->
    <AppDialog v-model:open="D.open" kind="confirm" :close-label="t('docLines.deleteDialog.keep')" :title="t('docLines.deleteDialog.title', { n: idx(D.line) })" :description="t('docLines.deleteDialog.body', { what: deleteWhat })">
      <template #footer>
        <Button variant="destructive" @click="doDelete"><Icon name="Trash2" :size="14" />{{ t('docLines.deleteDialog.confirm') }}</Button>
      </template>
    </AppDialog>
  </div>
</template>
