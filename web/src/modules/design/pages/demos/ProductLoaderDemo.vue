<script setup lang="ts">
import { LOADER, ProductLoader } from '@/components/app/brand'

/* Product loader demo: the product's two loaders on the curtain color; without a loader, the curtain keeps the ring and the mark. */
const own = !!(LOADER.page || LOADER.boot)
</script>

<template>
  <div class="flex flex-wrap items-end gap-5">
    <div v-for="k in (['page', 'boot'] as const)" :key="k" class="grid h-40 min-w-40 place-items-center rounded-2xl px-6" style="background: hsl(var(--curtain)); color: hsl(var(--curtain-fg))">
      <div class="grid justify-items-center gap-2">
        <ProductLoader v-if="own" :kind="k" :size="k === 'boot' && LOADER.boot ? 150 : 56" />
        <p v-else class="max-w-36 text-center text-xs">No loader set: the ring and the mark</p>
        <p class="text-[11px] font-medium opacity-80">{{ k === 'page' ? 'Page change' : 'First load' }}</p>
      </div>
    </div>
  </div>
</template>
