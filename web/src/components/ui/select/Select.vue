<script setup lang="ts">
import { Icon } from '@/components/ui/icon'
import { cn } from '@/app/lib/utils'
import { useFieldControl } from '@/components/ui/field/context'
import { SelectContent, SelectItem, SelectItemIndicator, SelectItemText, SelectLabel, SelectPortal, SelectRoot, SelectTrigger, SelectViewport } from 'reka-ui'
import { computed, useAttrs, type StyleValue } from 'vue'

export interface SelectOption {
  value?: string | number
  label?: string
  icon?: string
  disabled?: boolean
  group?: string
}

// Static options only; server data uses ApiSelect. Portalled with collisionPadding 8.
// As in the prototype, a wrapper div is the root: `class` and `style` size it (class="w-28"); other attributes
// (aria-label, id…) go on the trigger, the control users focus.
defineOptions({ inheritAttrs: false })
const props = withDefaults(defineProps<{ modelValue?: string | number; options?: SelectOption[]; placeholder?: string; size?: 'default' | 'sm'; align?: 'start' | 'end'; disabled?: boolean; triggerClass?: string }>(), {
  options: () => [],
  placeholder: 'Select',
  size: 'default',
  align: 'start',
})
const emit = defineEmits<{ 'update:modelValue': [value: string | number] }>()
const attrs = useAttrs()
const rootStyle = computed(() => attrs.style as StyleValue)
const field = useFieldControl()
// The Field's id, aria-invalid and aria-describedby, unless the page passes its own
const triggerAttrs = computed(() => ({ id: field.id.value, 'aria-invalid': field.invalid.value, 'aria-describedby': field.describedBy.value, ...Object.fromEntries(Object.entries(attrs).filter(([k]) => k !== 'class' && k !== 'style')) }))

const current = computed(() => props.options.find((o) => !o.group && o.value === props.modelValue))
const model = computed({
  get: () => (props.modelValue === undefined || props.modelValue === null ? undefined : String(props.modelValue)),
  set: (v) => {
    const option = props.options.find((o) => !o.group && String(o.value) === v)
    if (option && option.value !== undefined) emit('update:modelValue', option.value)
  },
})
</script>

<template>
  <div :class="['relative', attrs.class]" :style="rootStyle">
    <SelectRoot v-model="model" :disabled="disabled">
      <SelectTrigger v-bind="triggerAttrs" :class="cn('flex w-full items-center justify-between gap-2 whitespace-nowrap rounded-md border border-input bg-transparent px-3 text-sm shadow-sm focus:outline-none focus-visible:ring-1 focus-visible:ring-ring disabled:cursor-not-allowed disabled:opacity-50', size === 'sm' ? 'h-8 text-xs' : 'h-9', triggerClass)">
        <span class="flex min-w-0 items-center gap-2">
          <Icon v-if="current?.icon" :name="current.icon" class="text-muted-foreground" />
          <span class="truncate" :class="!current && 'text-muted-foreground'">{{ current ? current.label : placeholder }}</span>
        </span>
        <Icon name="ChevronDown" :size="16" class="opacity-50" />
      </SelectTrigger>
      <SelectPortal>
        <SelectContent position="popper" :align="align" :side-offset="4" :collision-padding="8" class="pop z-[95] max-h-72 min-w-[12rem] overflow-auto rounded-md border bg-popover p-1 text-popover-foreground shadow-md" style="min-width: var(--reka-select-trigger-width)">
          <SelectViewport>
            <template v-for="(o, i) in options" :key="o.group ? `g${i}` : String(o.value)">
              <SelectLabel v-if="o.group" class="px-2 py-1.5 text-xs font-medium text-muted-foreground">{{ o.group }}</SelectLabel>
              <SelectItem v-else :value="String(o.value)" :disabled="o.disabled" class="relative flex w-full cursor-default select-none items-center gap-2 rounded-sm py-1.5 pl-2 pr-8 text-left text-sm outline-none data-[disabled]:pointer-events-none data-[highlighted]:bg-accent data-[highlighted]:text-accent-foreground data-[disabled]:opacity-50">
                <Icon v-if="o.icon" :name="o.icon" class="text-muted-foreground" />
                <SelectItemText class="truncate">{{ o.label }}</SelectItemText>
                <SelectItemIndicator class="absolute right-2 flex h-3.5 w-3.5 items-center justify-center"><Icon name="Check" :size="14" /></SelectItemIndicator>
              </SelectItem>
            </template>
          </SelectViewport>
        </SelectContent>
      </SelectPortal>
    </SelectRoot>
  </div>
</template>
