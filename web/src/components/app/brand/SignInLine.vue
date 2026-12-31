<script setup lang="ts">
import { computed } from 'vue'
import { signInLook } from '@/app/product'
import { LINE } from './drawings'

/** The product's own line drawing at sign-in: thin at the foot, in the flow so it never crosses a word, or large behind everything. */
const props = defineProps<{ at: 'foot' | 'fill' }>()
const svg = computed(() => (signInLook.line === props.at ? LINE[props.at] : null))
</script>

<template>
  <!-- eslint-disable-next-line vue/no-v-html -- the product's own brand/line-*.svg, part of the source at build time -->
  <div v-if="svg" aria-hidden="true" data-testid="signin-line" :class="['pointer-events-none overflow-hidden', at === 'fill' ? 'si-fill absolute inset-0' : 'si-foot relative']" v-html="svg"></div>
</template>
