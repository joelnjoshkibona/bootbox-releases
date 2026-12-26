<script setup lang="ts">
/** Tabs inside a page (phone kit Seg): a muted track, h-7 buttons. */
export interface SegTab {
  id: string
  label: string
  count?: number
}
defineProps<{ modelValue: string; tabs: SegTab[] }>()
defineEmits<{ 'update:modelValue': [id: string] }>()
</script>

<template>
  <div class="grid gap-1 rounded-lg bg-muted p-1" :style="{ gridTemplateColumns: `repeat(${tabs.length}, minmax(0, 1fr))` }" role="tablist">
    <button v-for="t in tabs" :key="t.id" type="button" role="tab" :aria-selected="modelValue === t.id" :class="['press flex min-h-7 items-center justify-center gap-1.5 rounded-md px-2 text-sm font-medium', modelValue === t.id ? 'bg-background shadow' : 'text-muted-foreground']" @click="$emit('update:modelValue', t.id)">
      <span class="min-w-0 break-words">{{ t.label }}</span>
      <span v-if="t.count" :class="['grid h-4 min-w-4 place-items-center rounded-full px-1 text-[10px] font-semibold', modelValue === t.id ? 'bg-primary text-primary-foreground' : 'bg-background text-muted-foreground']">{{ t.count }}</span>
    </button>
  </div>
</template>
