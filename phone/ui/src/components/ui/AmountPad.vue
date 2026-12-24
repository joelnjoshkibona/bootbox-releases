<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted } from 'vue'
import { useI18n } from 'vue-i18n'
import { Icon } from '@/components/ui/icon'
import { confirmState } from '@/app/lib/confirm'
import { formatAmount, nextAmount } from '@/app/lib/numbers'

/**
 * The amount pad: keys 1 to 9, 000, 0 and delete, the figure grouped as it is typed, whole amounts. It takes the
 * place of the system keyboard for money; a keyboard's digits and Backspace type on it too, unless a text field has the
 * focus. Above `max` it says "At most …" (the sheet keeps its main button off).
 */
const props = defineProps<{ modelValue: number | null | undefined; max?: number; currency?: string }>()
const emit = defineEmits<{ 'update:modelValue': [value: number] }>()
const { t } = useI18n()
const KEYS = ['1', '2', '3', '4', '5', '6', '7', '8', '9', '000', '0', 'del'] as const

const tap = (key: string) => emit('update:modelValue', nextAmount(props.modelValue, key))
const over = computed(() => props.max != null && (props.modelValue ?? 0) > props.max)

function typed(e: KeyboardEvent) {
  if (confirmState.open) return // a dialog over the pad: its amount must not change behind it
  if (e.target instanceof HTMLElement && /^(INPUT|TEXTAREA)$/.test(e.target.tagName)) return
  if (/^[0-9]$/.test(e.key)) tap(e.key)
  else if (e.key === 'Backspace') tap('del')
}
onMounted(() => window.addEventListener('keydown', typed))
onBeforeUnmount(() => window.removeEventListener('keydown', typed))
</script>

<template>
  <div data-testid="amount-pad">
    <p class="py-2 text-center text-[32px] font-bold tracking-tight tabular-nums" aria-live="polite" data-testid="amount-pad-figure">
      <span v-if="currency" class="mr-1 text-base font-semibold text-muted-foreground">{{ currency }}</span>{{ formatAmount(modelValue ?? 0) }}
    </p>
    <p v-if="over" class="-mt-1 mb-2 text-center text-xs font-medium text-destructive" data-testid="amount-pad-over">{{ t('pickers.atMost', { amount: formatAmount(max) }) }}</p>
    <div class="grid grid-cols-3 gap-2">
      <button v-for="k in KEYS" :key="k" type="button" class="press grid h-12 place-items-center rounded-lg bg-muted text-xl font-semibold tabular-nums" :aria-label="k === 'del' ? t('pickers.deleteDigit') : k" @click="tap(k)">
        <Icon v-if="k === 'del'" name="Delete" :size="22" />
        <template v-else>{{ k }}</template>
      </button>
    </div>
  </div>
</template>
