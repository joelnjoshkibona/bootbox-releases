<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { Icon } from '@/components/ui/icon'
import { INPUT } from '@/app/lib/systemInput'
import Sheet from '@/components/ui/Sheet.vue'

/**
 * A choice from a short fixed list: an enum, a workflow status. A field-styled button showing the choice, and a
 * sheet listing the options (the chosen one ticked; Clear when it may be empty). Never a native select.
 */
export interface PickOption {
  value: string | number
  label: string
}
const props = withDefaults(defineProps<{ modelValue: string | number | null | undefined; options: PickOption[]; label: string; placeholder?: string; nullable?: boolean; testid?: string }>(), { placeholder: '', nullable: false, testid: undefined })
const emit = defineEmits<{ 'update:modelValue': [value: string | number | null] }>()
const { t } = useI18n()
const open = ref(false)
const chosen = computed(() => props.options.find((o) => String(o.value) === String(props.modelValue ?? '')))
function pick(value: string | number | null) {
  emit('update:modelValue', value)
  open.value = false
}
</script>

<template>
  <button type="button" :class="[INPUT, 'press flex !h-auto min-h-9 items-center justify-between gap-2 py-1.5 text-left']" :aria-label="label" :data-testid="testid" @click="open = true">
    <span :class="['min-w-0 break-words', !chosen && 'text-muted-foreground']">{{ chosen?.label ?? (placeholder || t('pickers.choose')) }}</span>
    <Icon name="ChevronDown" :size="16" class="shrink-0 text-muted-foreground" />
  </button>
  <Sheet :open="open" :title="label" @close="open = false">
    <div class="divide-y px-4 pb-4" role="listbox" :aria-label="label">
      <button v-for="o in options" :key="String(o.value)" type="button" role="option" :aria-selected="chosen?.value === o.value" class="press flex w-full items-center justify-between py-3 text-left text-sm" @click="pick(o.value)">
        <span>{{ o.label }}</span>
        <Icon v-if="chosen?.value === o.value" name="Check" :size="16" class="text-primary" />
      </button>
      <button v-if="nullable && chosen" type="button" class="press w-full py-3 text-left text-sm text-muted-foreground" @click="pick(null)">{{ t('pickers.clear') }}</button>
    </div>
  </Sheet>
</template>
