<script setup lang="ts" generic="T extends object">
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import { computed, nextTick, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'

/*
 * EntryRows: many new records in one save, when every field is typed for every one of them (goods received from
 * one paper). Each is a numbered box of fields on the page. The form around it is an ordinary form: one draft, one save,
 * all rows or none, each error with its row. The lines of a document are never this: they are DocLines.
 */
type Row = T & { id: string }
const props = withDefaults(
  defineProps<{
    modelValue: Row[]
    /** A new row's fields. */
    blank: () => T
    /** Names the rows: Item 1, Add another item. */
    noun?: string
    /** Rows that can't be removed. */
    min?: number
    /** Add stops here. */
    max?: number
    /** By row id: a text shows under the row; anything else goes to the slot, for the fields. */
    errors?: Record<string, unknown>
  }>(),
  { noun: '', min: 1, max: 100, errors: () => ({}) },
)
const emit = defineEmits<{ 'update:modelValue': [rows: Row[]] }>()
defineSlots<{ default?(o: { row: Row; index: number; error: unknown }): unknown }>()
const { t } = useI18n()

const root = ref<HTMLElement | null>(null)
const name = computed(() => props.noun || t('entryRows.noun'))
const title = (i: number) => {
  const text = t('entryRows.title', { noun: name.value, n: i + 1 })
  return text.charAt(0).toUpperCase() + text.slice(1)
}
const made = (): Row => ({ ...props.blank(), id: `er-${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 9)}` })

/** The user goes on typing: the new row's first field takes the focus. */
async function add() {
  const at = props.modelValue.length
  emit('update:modelValue', [...props.modelValue, made()])
  await nextTick()
  const box = root.value?.querySelectorAll('[data-entry-row]')[at]
  box?.querySelector<HTMLElement>('[data-entry-fields] :is(input, button, textarea):not([disabled])')?.focus()
}
const drop = (row: Row) => emit('update:modelValue', props.modelValue.filter((x) => x.id !== row.id))
onMounted(() => {
  const missing = props.min - props.modelValue.length
  if (missing > 0) emit('update:modelValue', [...props.modelValue, ...Array.from({ length: missing }, made)])
})
</script>

<template>
  <div ref="root" class="grid gap-3" data-testid="entry-rows">
    <div v-for="(row, i) in modelValue" :key="row.id" role="group" :aria-label="title(i)" data-entry-row :class="['grid gap-3 rounded-lg border p-4', !!errors[row.id] && 'border-destructive']">
      <div class="flex items-center justify-between gap-2">
        <h4 class="text-sm font-medium">{{ title(i) }}</h4>
        <Button v-if="modelValue.length > min" type="button" variant="ghost" size="icon-sm" :aria-label="t('entryRows.remove', { noun: name, n: i + 1 })" @click="drop(row)"><Icon name="Trash2" :size="15" class="text-destructive" /></Button>
      </div>
      <div data-entry-fields class="grid gap-3 sm:grid-cols-2 [&>*]:min-w-0"><slot :row="row" :index="i" :error="errors[row.id]" /></div>
      <p v-if="typeof errors[row.id] === 'string'" class="text-xs text-destructive" role="alert">{{ errors[row.id] }}</p>
    </div>
    <Button type="button" variant="outline" class="justify-self-start" :disabled="modelValue.length >= max" data-entry-add @click="add"><Icon name="Plus" :size="14" />{{ t('entryRows.add', { noun: name }) }}</Button>
  </div>
</template>
