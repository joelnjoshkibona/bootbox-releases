<script setup lang="ts">
import { computed } from 'vue'
import brand from '@brand/brand.json'
import { MARK_SVG } from '@brand/mark'

/**
 * The product's mark (brand/mark.svg, drawn into mark.ts by npm run brand) in the ink of the surrounding text,
 * so a tile only sets its background and `text-primary-foreground`. brand/brand.json's `mark_scale` (1 to 1.5) draws it
 * larger in every tile, for a mark wider than it is high. Decorative: the name is always written beside it.
 */
const props = withDefaults(defineProps<{ size?: number }>(), { size: 20 })
const px = computed(() => Math.round(props.size * Math.min(1.5, Math.max(1, (brand as { mark_scale?: number }).mark_scale ?? 1))))
</script>

<template>
  <!-- eslint-disable-next-line vue/no-v-html -- MARK_SVG is brand/mark.svg, written into the source at build time -->
  <span class="inline-flex shrink-0" :style="{ width: `${px}px`, height: `${px}px` }" aria-hidden="true" v-html="MARK_SVG" />
</template>
