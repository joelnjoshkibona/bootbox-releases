<script setup lang="ts">
import { MARK_SVG } from '@brand/mark'

/**
 * The product's mark (brand/mark.svg, drawn into mark.ts by npm run brand) in the ink of the surrounding text,
 * so a tile only sets its background and `text-primary-foreground`. Decorative: the name is always written beside it.
 */
withDefaults(defineProps<{ size?: number }>(), { size: 20 })
</script>

<template>
  <!-- eslint-disable-next-line vue/no-v-html -- MARK_SVG is brand/mark.svg, written into the source at build time -->
  <span class="inline-flex shrink-0" :style="{ width: `${size}px`, height: `${size}px` }" aria-hidden="true" v-html="MARK_SVG" />
</template>
