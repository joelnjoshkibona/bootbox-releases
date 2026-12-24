<script setup lang="ts">
withDefaults(defineProps<{ modelValue?: boolean; disabled?: boolean; id?: string }>(), { modelValue: false })
defineEmits<{ 'update:modelValue': [value: boolean] }>()
</script>

<template>
  <button :id="id" type="button" role="switch" :aria-checked="modelValue" :disabled="disabled" class="peer relative inline-flex h-5 w-9 shrink-0 cursor-pointer items-center rounded-full border-2 border-transparent shadow-sm before:absolute before:-inset-x-1 before:-inset-y-2.5 before:content-[''] transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background disabled:cursor-not-allowed disabled:opacity-50" :class="modelValue ? 'bg-primary' : 'bg-input'" @click="$emit('update:modelValue', !modelValue)">
    <span class="pointer-events-none block h-4 w-4 rounded-full bg-background shadow-lg ring-0 transition-transform" :class="modelValue ? 'translate-x-4' : 'translate-x-0'"></span>
  </button>
</template>
