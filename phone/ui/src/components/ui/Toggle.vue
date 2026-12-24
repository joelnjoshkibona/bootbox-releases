<script setup lang="ts">
/** The switch (phone kit Toggle): h-5 w-9 as the website's. */
defineProps<{ modelValue: boolean; label: string; locked?: boolean }>()
defineEmits<{ 'update:modelValue': [v: boolean] }>()
</script>

<template>
  <button type="button" role="switch" :aria-checked="modelValue" :aria-label="label" :disabled="locked" :class="['relative inline-flex h-5 w-9 shrink-0 items-center rounded-full border-2 border-transparent transition-colors', modelValue ? 'bg-primary' : 'bg-input', locked ? 'opacity-50' : '']" @click.stop="$emit('update:modelValue', !modelValue)">
    <span :class="['block h-4 w-4 rounded-full bg-background shadow transition-transform', modelValue ? 'translate-x-4' : 'translate-x-0']"></span>
  </button>
</template>
