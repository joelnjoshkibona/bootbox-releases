<script setup lang="ts">
import { ApiSelect } from '@/components/app/api-select'
import { DatePicker } from '@/components/app/date-picker'
import { Button } from '@/components/ui/button'
import { AppDialog } from '@/components/ui/dialog'
import { Icon } from '@/components/ui/icon'
import { Input } from '@/components/ui/input'
import { Select } from '@/components/ui/select'
import { Switch } from '@/components/ui/switch'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { canApply, cleanFilters, defaultOp, emptyFor, noValue, opKey, OPS, optionsOf } from '@/components/app/list-toolbar/operators'
import type { ActiveFilter, FilterField, FilterOperator, FilterScalar, Filters, ListController } from '@/components/app/list-toolbar/types'

/*
 * Filters dialog (prototype FiltersDialog): Simple mode uses each field's
 * natural operator; Advanced adds an operator per field. Fields come from the endpoint's
 * filterFields. One request on Apply, back to page 1. A bottom sheet on phones (AppDialog).
 * Field control by type: select = pills (≤ 10 fixed values), select_paginated = multi API
 * select for its module, with "Include locations under them" for locations.
 */
const props = defineProps<{ list: ListController; open?: boolean }>()
const emit = defineEmits<{ 'update:open': [value: boolean] }>()
const { t } = useI18n()

interface Draft extends ActiveFilter {
  below: boolean
}
const draft = ref<Record<string, Draft>>({})
const mode = ref<'simple' | 'advanced'>('simple')

function seed() {
  const d: Record<string, Draft> = {}
  let adv = false
  for (const f of props.list.fields.value) {
    const ex = props.list.filters.value[f.key]
    const def = defaultOp(f.type)
    if (ex) {
      d[f.key] = { operator: ex.operator, value: JSON.parse(JSON.stringify(ex.value)), below: ex.below !== false }
      if (ex.operator !== def) adv = true
    } else d[f.key] = { operator: def, value: emptyFor(def), below: true }
  }
  draft.value = d
  mode.value = adv ? 'advanced' : 'simple'
}
watch(
  () => props.open,
  (v) => v && seed(),
  { immediate: true },
)

function setMode(adv: boolean) {
  if (!adv) {
    for (const f of props.list.fields.value) {
      const def = defaultOp(f.type)
      if (draft.value[f.key]?.operator !== def) draft.value[f.key] = { operator: def, value: emptyFor(def), below: true }
    }
  }
  mode.value = adv ? 'advanced' : 'simple'
}
function setOp(key: string, op: string | number) {
  draft.value[key] = { operator: op as FilterOperator, value: emptyFor(op as FilterOperator), below: draft.value[key]?.below ?? true }
}

const ready = computed(() => canApply(draft.value))
function apply() {
  const out: Filters = {}
  for (const f of props.list.fields.value) {
    const d = draft.value[f.key]
    if (!d) continue
    out[f.key] = f.type === 'select_paginated' && f.module?.toLowerCase() === 'locations' ? d : { operator: d.operator, value: d.value }
  }
  props.list.applyFilters(cleanFilters(out))
  emit('update:open', false)
}
function clearAll() {
  props.list.clearAll()
  emit('update:open', false)
}

const opOptions = (f: FilterField) => OPS[f.type].map((op) => ({ value: op, label: t(opKey(f.type, op)) }))
const isOn = (d: Draft, v: FilterScalar) => (Array.isArray(d.value) ? d.value.includes(v) : d.value === v)
function togglePill(d: Draft, v: FilterScalar) {
  if (Array.isArray(d.value)) d.value = d.value.includes(v) ? d.value.filter((x) => x !== v) : [...d.value, v]
  else d.value = d.value === v ? '' : v
}
const pair = (d: Draft) => d.value as FilterScalar[]
const asText = (v: unknown) => (v == null ? '' : String(v))
</script>

<template>
  <AppDialog :open="open" :title="t('listToolbar.filters')" :description="t('listToolbar.filtersText', { noun: list.noun })" @update:open="emit('update:open', $event)">
    <div class="flex items-start justify-between gap-4 rounded-lg border bg-muted/40 p-3"><div><p class="text-sm font-medium">{{ t('listToolbar.advanced') }}</p><p class="text-xs text-muted-foreground">{{ t('listToolbar.advancedText') }}</p></div><Switch :model-value="mode === 'advanced'" data-testid="filter-advanced-toggle" :aria-label="t('listToolbar.advanced')" @update:model-value="setMode" /></div>
    <div class="grid gap-4">
      <div v-for="f in list.fields.value" :key="f.key" class="grid gap-1.5">
        <template v-if="draft[f.key]">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <span class="text-sm font-medium">{{ f.label }}</span>
            <div v-if="mode === 'advanced' && OPS[f.type].length > 1" class="w-40"><Select size="sm" :aria-label="t('listToolbar.operatorFor', { field: f.label })" :model-value="draft[f.key].operator" :options="opOptions(f)" align="end" @update:model-value="setOp(f.key, $event)" /></div>
            <span v-else class="text-xs text-muted-foreground">{{ t(opKey(f.type, draft[f.key].operator)) }}</span>
          </div>
          <template v-if="!noValue(draft[f.key].operator)">
            <Input v-if="f.type === 'text'" :model-value="asText(draft[f.key].value)" :placeholder="t('listToolbar.any', { field: f.label.toLowerCase() })" :aria-label="f.label" @update:model-value="draft[f.key].value = $event" />
            <div v-else-if="f.type === 'number' && draft[f.key].operator === 'between'" class="grid grid-cols-2 gap-2"><Input type="number" :model-value="pair(draft[f.key])[0]" :placeholder="t('listToolbar.from')" :aria-label="`${f.label} ${t('listToolbar.from')}`" @update:model-value="pair(draft[f.key])[0] = $event" /><Input type="number" :model-value="pair(draft[f.key])[1]" :placeholder="t('listToolbar.to')" :aria-label="`${f.label} ${t('listToolbar.to')}`" @update:model-value="pair(draft[f.key])[1] = $event" /></div>
            <Input v-else-if="f.type === 'number'" type="number" :model-value="asText(draft[f.key].value)" :placeholder="t('listToolbar.anyShort')" :aria-label="f.label" @update:model-value="draft[f.key].value = $event" />
            <template v-else-if="f.type === 'date'">
              <div v-if="draft[f.key].operator === 'between'" class="grid grid-cols-2 gap-2">
                <DatePicker :model-value="asText(pair(draft[f.key])[0])" :label="`${f.label} ${t('listToolbar.from')}`" :placeholder="t('listToolbar.from')" @update:model-value="pair(draft[f.key])[0] = $event" />
                <DatePicker :model-value="asText(pair(draft[f.key])[1])" :label="`${f.label} ${t('listToolbar.to')}`" :placeholder="t('listToolbar.to')" align="end" @update:model-value="pair(draft[f.key])[1] = $event" />
              </div>
              <DatePicker v-else :model-value="asText(draft[f.key].value)" :label="f.label" :placeholder="t('listToolbar.anyDate')" @update:model-value="draft[f.key].value = $event" />
            </template>
            <template v-else-if="f.type === 'select_paginated'">
              <ApiSelect :model-value="pair(draft[f.key])" :module="f.module ?? ''" multiple :create="false" :placeholder="t('listToolbar.any', { field: f.label.toLowerCase() })" @update:model-value="draft[f.key].value = Array.isArray($event) ? $event : [$event]" />
              <label v-if="f.module?.toLowerCase() === 'locations'" class="flex items-center gap-2 text-xs text-muted-foreground"><Switch v-model="draft[f.key].below" />{{ t('listToolbar.includeBelow') }}</label>
            </template>
            <div v-else-if="f.type === 'select'" class="flex flex-wrap gap-1.5" role="group" :aria-label="f.label">
              <button v-for="o in optionsOf(f)" :key="o.value" type="button" :aria-pressed="isOn(draft[f.key], o.value)" :class="['inline-flex h-8 items-center gap-1.5 rounded-full border px-3 text-xs font-medium transition-colors', isOn(draft[f.key], o.value) ? 'border-primary bg-primary/10 text-foreground' : 'text-muted-foreground hover:bg-accent hover:text-foreground']" @click="togglePill(draft[f.key], o.value)">
                <Icon v-if="isOn(draft[f.key], o.value)" name="Check" :size="12" />{{ o.label }}
              </button>
            </div>
            <div v-else-if="f.type === 'boolean'" class="inline-flex w-fit rounded-md border bg-muted/40 p-0.5" role="radiogroup" :aria-label="f.label">
              <button v-for="o in [['', t('listToolbar.anyBool')], ['yes', t('listToolbar.yes')], ['no', t('listToolbar.no')]]" :key="o[0]" type="button" role="radio" :aria-checked="draft[f.key].value === o[0]" :class="['h-7 rounded px-3 text-xs font-medium', draft[f.key].value === o[0] ? 'bg-background shadow' : 'text-muted-foreground']" @click="draft[f.key].value = o[0]">{{ o[1] }}</button>
            </div>
          </template>
        </template>
      </div>
    </div>
    <template #footer><Button variant="ghost" @click="clearAll">{{ t('listToolbar.clearAll') }}</Button><Button :disabled="!ready" @click="apply"><Icon name="Check" :size="14" />{{ t('listToolbar.apply') }}</Button></template>
  </AppDialog>
</template>
