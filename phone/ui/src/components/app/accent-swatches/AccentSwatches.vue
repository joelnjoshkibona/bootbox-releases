<script setup lang="ts">
import { Icon } from '@/components/ui/icon'
import { RadioGroupItem, RadioGroupRoot } from 'reka-ui'
import { useI18n } from 'vue-i18n'
import { ACCENT_KEYS, accentStyle } from '@/components/app/accent-swatches/accents'

// Radio swatches for a form's accent (prototype Presentation card). Each swatch paints itself with its own accent
// through the .form-theme variables, so it follows light and dark.
withDefaults(defineProps<{ modelValue?: string; label?: string; disabled?: boolean }>(), { modelValue: 'teal' })
defineEmits<{ 'update:modelValue': [value: string] }>()

const { t } = useI18n()
</script>

<template>
  <RadioGroupRoot :model-value="modelValue" :disabled="disabled" :aria-label="label ?? t('accentSwatches.label')" class="flex flex-wrap gap-3" @update:model-value="$emit('update:modelValue', String($event))">
    <RadioGroupItem v-for="k in ACCENT_KEYS" :key="k" :value="k" :aria-label="t(`accentSwatches.${k}`)" :title="t(`accentSwatches.${k}`)" class="form-theme grid h-9 w-9 place-items-center rounded-full bg-fa ring-offset-2 ring-offset-background focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:opacity-50 data-[state=checked]:ring-2 data-[state=checked]:ring-foreground" :style="accentStyle(k)">
      <Icon v-if="modelValue === k" name="Check" :size="16" class="text-fa-fg" />
    </RadioGroupItem>
  </RadioGroupRoot>
</template>
