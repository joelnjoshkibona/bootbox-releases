<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import BrandMark from './BrandMark.vue'
import { WIDE_LOGO } from './drawings'

/** The product at sign-in: its wide logo, else the mark in its square and the name. `plain`: on the page's own background. */
const props = defineProps<{ small?: boolean; plain?: boolean }>()
const { t } = useI18n()
const svg = computed(() => WIDE_LOGO?.replace('<svg', `<svg height="${props.small ? 34 : 52}" aria-hidden="true"`))
</script>

<template>
  <!-- eslint-disable-next-line vue/no-v-html -- the product's own brand/wide-logo.svg, part of the source at build time -->
  <div v-if="svg" role="img" :aria-label="t('auth.brand.name')" data-testid="wide-logo" :class="['si-logo w-fit max-w-full', plain && 'text-primary']" v-html="svg"></div>
  <div v-else :class="['flex w-fit items-center', small ? 'gap-2' : 'gap-2.5']">
    <span :class="['grid place-items-center rounded-lg', small ? 'h-8 w-8' : 'h-9 w-9', plain ? 'bg-primary text-primary-foreground' : 'si-tile']"><BrandMark :size="small ? 16 : 18" /></span>
    <span :class="small ? 'font-semibold' : 'text-lg font-semibold tracking-tight'">{{ t('auth.brand.name') }}</span>
  </div>
</template>
