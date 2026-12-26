<script setup lang="ts">
import { ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { Icon } from '@/components/ui/icon'
import { Button } from '@/components/ui/button'
import { INPUT } from '@/app/lib/systemInput'
import { formatAmount } from '@/app/lib/numbers'
import AmountPad from '@/components/ui/AmountPad.vue'
import Sheet from '@/components/ui/Sheet.vue'

/**
 * A form's money field: a field-styled button with the grouped amount, and a tap opens the amount pad in a sheet
 * with Use this amount. Never the system keyboard for money. A disabled field shows a lock.
 */
const props = withDefaults(defineProps<{ modelValue: number | null | undefined; label: string; max?: number; currency?: string; disabled?: boolean; testid?: string }>(), { max: undefined, currency: undefined, disabled: false, testid: undefined })
const emit = defineEmits<{ 'update:modelValue': [value: number] }>()
const { t } = useI18n()
const open = ref(false)
const typed = ref(0)
watch(open, (o) => {
  if (o) typed.value = props.modelValue ?? 0
})
function use() {
  emit('update:modelValue', typed.value)
  open.value = false
}
</script>

<template>
  <button type="button" :disabled="disabled" :class="[INPUT, 'press flex !h-auto min-h-9 items-center gap-2 py-1.5 text-left disabled:bg-muted']" :aria-label="`${label}: ${formatAmount(modelValue ?? 0)}`" :data-testid="testid" @click="open = true">
    <span :class="['min-w-0 flex-1 break-words tabular-nums', modelValue ? 'font-semibold' : 'text-muted-foreground']"><template v-if="currency">{{ currency }} </template>{{ formatAmount(modelValue ?? 0) }}</span>
    <Icon :name="disabled ? 'Lock' : 'Calculator'" :size="16" class="shrink-0 text-muted-foreground" />
  </button>
  <Sheet :open="open" :title="label" @close="open = false">
    <div class="px-4 pb-4"><AmountPad v-model="typed" :max="max" :currency="currency" /></div>
    <template #footer>
      <Button class="w-full" :disabled="max != null && typed > max" data-testid="amount-use" @click="use">{{ t('pickers.useAmount') }}</Button>
    </template>
  </Sheet>
</template>
