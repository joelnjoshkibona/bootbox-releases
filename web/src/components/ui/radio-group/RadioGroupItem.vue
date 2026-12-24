<script setup lang="ts">
defineProps<{ checked?: boolean; disabled?: boolean; id?: string }>()
defineEmits<{ select: [] }>()
</script>

<template>
  <button :id="id" type="button" role="radio" :aria-checked="!!checked" :disabled="disabled" class="grid aspect-square h-4 w-4 shrink-0 place-items-center rounded-full border border-primary text-primary shadow focus:outline-none focus-visible:ring-1 focus-visible:ring-ring disabled:cursor-not-allowed disabled:opacity-50" @click="$emit('select')">
    <span v-if="checked" class="h-2 w-2 rounded-full bg-primary"></span>
  </button>
</template>
