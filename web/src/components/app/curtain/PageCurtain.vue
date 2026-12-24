<script setup lang="ts">
import { BrandMark, LOADER, ProductLoader } from '@/components/app/brand'
import { curtain } from '@/app/composables/useCurtain'
import { computed, onMounted } from 'vue'
import { useI18n } from 'vue-i18n'

/**
 * Page transition curtain (prototype Curtain): two halves in the accent's curtain color close over the page, a loader shows if the next
 * page takes over 300ms, then they open. Mounted once in App.vue and driven by useCurtain (the router closes it
 * before a page change and opens it after; sign-in steps and tab changes do not play it). The first-load curtain
 * is also in index.html so nothing flashes; this one takes over from it. Hidden under prefers-reduced-motion.
 */
const { t, te } = useI18n()
/* the product's loader, when it has one, takes the ring's place (boot on the first load, page after) */
const kind = computed(() => (curtain.booting ? 'boot' : 'page'))
const own = computed(() => !!(LOADER.page || LOADER.boot))
const size = computed(() => (curtain.booting && LOADER.boot ? 150 : 56))
const text = computed(() => (curtain.booting ? t('curtain.loading') : t('curtain.opening', { page: curtain.label && te(curtain.label) ? t(curtain.label) : t('curtain.pages.default') })))

onMounted(() => document.getElementById('boot-curtain')?.remove())
</script>

<template>
  <div class="curtain pointer-events-none fixed inset-0 z-[120]" :data-state="curtain.state" aria-hidden="true" :class="curtain.state !== 'idle' && 'pointer-events-auto'">
    <div class="half half-l"></div><div class="half half-r"></div>
    <div class="curtain-loader" role="status" :aria-hidden="curtain.state !== 'closed'">
      <ProductLoader v-if="own" :kind="kind" :size="size" />
      <div v-else class="relative grid h-16 w-16 place-items-center">
        <span class="absolute inset-0 animate-spin rounded-full border-2" style="animation-duration: 0.8s; border-color: hsl(var(--curtain-fg) / 0.25); border-top-color: hsl(var(--curtain-fg))"></span>
        <span class="grid h-11 w-11 place-items-center rounded-xl" style="background: hsl(var(--curtain-fg) / 0.15); color: hsl(var(--curtain-fg))"><BrandMark :size="20" /></span>
      </div>
      <p class="mt-4 text-sm font-medium" style="color: hsl(var(--curtain-fg))">{{ text }}</p>
    </div>
  </div>
</template>
