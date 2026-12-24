<script setup lang="ts">
import { computed } from 'vue'
import { LOADER } from '@brand/loader'

/**
 * the product's own curtain loader (brand/loader-page.svg, brand/loader-boot.svg, written into loader.ts by
 * npm run brand). `page` takes the ring's place on a page change, square at `size`; `boot` the first load, up
 * to 150px wide, falling back to `page`. One color (the curtain's text) with cut-outs in var(--cut); its motion is CSS
 * inside the SVG and stops under reduced motion. Renders nothing when the product has no loader: the curtain then keeps
 * the ring and the mark.
 */
const props = withDefaults(defineProps<{ kind?: 'page' | 'boot'; size?: number }>(), { kind: 'page', size: 56 })

const svg = computed(() => {
  const own = props.kind === 'boot' ? LOADER.boot : null
  const s = own ?? LOADER.page
  if (!s) return ''
  return s.replace('<svg', `<svg width="${props.size}"${own ? '' : ` height="${props.size}"`} aria-hidden="true"`)
})
</script>

<template>
  <!-- eslint-disable-next-line vue/no-v-html -- the product's loader SVG, written into the source at build time -->
  <span v-if="svg" class="p-loader" data-product-loader v-html="svg" />
</template>
