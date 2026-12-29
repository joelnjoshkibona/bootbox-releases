<script setup lang="ts">
import { computed } from 'vue'

/*
 * A figure on one line in the room it has: a long one is drawn smaller, never cut, broken over two lines or rounded.
 * The class around it sets its largest size. `text` is the final figure, so it keeps its size while the slot counts up.
 */
const props = defineProps<{ text: string | number }>()
/** The text's width in em: a digit takes about 0.66, a comma, point or space half of that. */
const em = computed(() => [...String(props.text)].reduce((w, c) => w + (/[,.\s]/.test(c) ? 0.32 : 0.66), 0) || 1)
</script>

<template>
  <span class="block min-w-0 flex-1 [container-type:inline-size]"><span class="flex min-h-[1.35em] items-baseline"><span class="whitespace-nowrap" :style="{ fontSize: `min(1em, calc(100cqw / ${em.toFixed(2)}))` }" data-fit><slot>{{ text }}</slot></span></span></span>
</template>
