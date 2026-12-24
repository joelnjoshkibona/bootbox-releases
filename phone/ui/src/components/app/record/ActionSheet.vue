<script setup lang="ts">
import { inLanguage } from '@/app/lib/workflowStatuses'
import { computed, reactive } from 'vue'
import { useI18n } from 'vue-i18n'
import type { RecordActionField } from '@/app/modules'
import { INPUT, TEXTAREA } from '@/app/lib/systemInput'
import Btn from '@/components/ui/Btn.vue'
import DateField from '@/components/ui/DateField.vue'
import Label from '@/components/ui/Label.vue'
import OptionPick from '@/components/ui/OptionPick.vue'
import RecordPick from '@/components/ui/RecordPick.vue'
import Sheet from '@/components/ui/Sheet.vue'

/*
 * what an action asks for, drawn from its declaration with the phone's own fields, starting from the
 * record's values. Hands the answers to `onAnswer` (nothing on Cancel or when dismissed), then closes.
 */
const props = defineProps<{ open?: boolean; title: string; fields: RecordActionField[]; record: Record<string, unknown>; onAnswer: (result?: Record<string, unknown>) => void }>()
const emit = defineEmits<{ 'update:open': [value: boolean] }>()
const { t, locale } = useI18n()
const values = reactive<Record<string, unknown>>(Object.fromEntries(props.fields.map((f) => [f.key, props.record[f.key] ?? null])))
const word = (x: { label: string; label_sw?: string; labels?: Record<string, string> }) => inLanguage(x.label, x.labels, locale.value, x.label_sw)
const display = (f: RecordActionField) => {
  const rel = props.record[f.key.replace(/_id$/, '')] as { name?: string } | null | undefined
  return rel?.name
}
const options = (f: RecordActionField) => (f.options ?? []).map((o) => ({ value: o.value, label: word(o) }))
const ready = computed(() => props.fields.every((f) => f.nullable || (values[f.key] !== null && values[f.key] !== '')))

let answered = false
function finish(result?: Record<string, unknown>) {
  if (!answered) props.onAnswer(result)
  answered = true
  emit('update:open', false)
}
</script>

<template>
  <Sheet :open="open ?? true" :title="title" @close="finish()">
    <div class="space-y-3 px-4 pb-4" data-testid="action-sheet">
      <div v-for="f in fields" :key="f.key">
        <Label>{{ word(f) }}</Label>
        <RecordPick v-if="f.kind === 'record'" :model-value="(values[f.key] as number | null)" :module="f.module ?? ''" :label="word(f)" :display="display(f)" :nullable="f.nullable" :testid="`action-${f.key}`" @update:model-value="(v) => (values[f.key] = v)" />
        <DateField v-else-if="f.kind === 'date'" :model-value="(values[f.key] as string | null)" :label="word(f)" :nullable="f.nullable" :testid="`action-${f.key}`" @update:model-value="(v) => (values[f.key] = v)" />
        <OptionPick v-else-if="f.kind === 'option'" :model-value="(values[f.key] as string | number | null)" :options="options(f)" :label="word(f)" :testid="`action-${f.key}`" @update:model-value="(v) => (values[f.key] = v)" />
        <textarea v-else-if="f.kind === 'textarea'" v-model="(values[f.key] as string)" :class="TEXTAREA" :aria-label="word(f)" :data-testid="`action-${f.key}`" />
        <input v-else v-model="(values[f.key] as string)" :type="f.kind === 'number' ? 'number' : 'text'" :class="INPUT" :aria-label="word(f)" :data-testid="`action-${f.key}`" />
      </div>
    </div>
    <template #footer>
      <div class="grid grid-cols-2 gap-2">
        <Btn v="outline" @click="finish()">{{ t('phone.common.cancel') }}</Btn>
        <Btn :disabled="!ready" @click="finish({ ...values })">{{ title }}</Btn>
      </div>
    </template>
  </Sheet>
</template>
