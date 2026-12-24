<script setup lang="ts">
import { Icon } from '@/components/ui/icon'
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'

/** Four dots and a keypad: the PIN is typed with the thumb, never with the keyboard. `complete` fires on the fourth digit; the parent clears it with reset(). */
const props = withDefaults(defineProps<{ length?: number; disabled?: boolean; error?: boolean }>(), { length: 4 })
const emit = defineEmits<{ complete: [pin: string] }>()
const { t } = useI18n()
const digits = ref('')

function press(d: string) {
  if (props.disabled || digits.value.length >= props.length) return
  digits.value += d
  if (digits.value.length === props.length) emit('complete', digits.value)
}
const back = () => (digits.value = digits.value.slice(0, -1))
const reset = () => (digits.value = '')
defineExpose({ reset })
</script>

<template>
  <div class="mx-auto w-full max-w-[280px]">
    <div :class="['mb-6 flex justify-center gap-4', error && 'shake']" data-testid="pin-dots" :aria-label="t('phone.lock.dots', { n: digits.length, of: length })" role="status">
      <span v-for="i in length" :key="i" :class="['h-3.5 w-3.5 rounded-full border-2 transition-colors', i <= digits.length ? 'border-primary bg-primary' : 'border-muted-foreground/40', error && 'border-destructive']" />
    </div>
    <div class="grid grid-cols-3 gap-3">
      <button v-for="n in ['1', '2', '3', '4', '5', '6', '7', '8', '9']" :key="n" type="button" class="press grid h-14 place-items-center rounded-full bg-muted text-xl font-semibold tnum" :data-testid="`pin-key-${n}`" :disabled="disabled" @click="press(n)">{{ n }}</button>
      <span />
      <button type="button" class="press grid h-14 place-items-center rounded-full bg-muted text-xl font-semibold tnum" data-testid="pin-key-0" :disabled="disabled" @click="press('0')">0</button>
      <button type="button" class="press grid h-14 place-items-center rounded-full text-muted-foreground" data-testid="pin-back" :aria-label="t('phone.lock.back')" :disabled="disabled" @click="back"><Icon name="Delete" :size="22" /></button>
    </div>
  </div>
</template>

<style scoped>
.shake {
  animation: shake 0.3s;
}
@keyframes shake {
  25% {
    transform: translateX(-6px);
  }
  75% {
    transform: translateX(6px);
  }
}
</style>
