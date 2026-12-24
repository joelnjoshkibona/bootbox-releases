<script setup lang="ts">
import { ACCENTS, ACCENT_KEYS, DEFAULT_ACCENT } from '@/components/app/accent-swatches'
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import { applyAccent } from '@/app/composables/useAccent'
import { onBeforeUnmount, ref } from 'vue'

// each accent recolors primary, ring and the curtain. The curtain pairs are shown in both
// themes at once; "Try" applies an accent to this page (back to blue when you leave).
const tried = ref(DEFAULT_ACCENT)
const tryIt = (k: string) => (tried.value = applyAccent(k))
onBeforeUnmount(() => applyAccent(null))
const hsl = (v: string) => `hsl(${v})`
</script>

<template>
  <div class="grid gap-3">
    <div class="grid grid-cols-[repeat(auto-fill,minmax(15rem,1fr))] gap-2">
      <div v-for="k in ACCENT_KEYS" :key="k" class="grid gap-2 rounded-lg border bg-card p-2.5 text-xs">
        <div class="flex items-center gap-2">
          <span class="h-5 w-5 rounded-full border" :style="{ background: hsl(ACCENTS[k].l) }" :title="`Primary light ${ACCENTS[k].l}`"></span>
          <span class="h-5 w-5 rounded-full border" :style="{ background: hsl(ACCENTS[k].d) }" :title="`Primary dark ${ACCENTS[k].d}`"></span>
          <span class="font-medium">{{ ACCENTS[k].label }}</span>
          <span v-if="k === DEFAULT_ACCENT" class="text-muted-foreground">default</span>
          <Button size="sm" variant="ghost" class="ml-auto h-7" :aria-pressed="tried === k" @click="tryIt(k)"><Icon v-if="tried === k" name="Check" :size="13" />Try</Button>
        </div>
        <div class="grid grid-cols-2 gap-1.5">
          <div v-for="(pair, theme) in ACCENTS[k].curtain" :key="theme" class="grid h-14 place-items-center rounded-md text-[11px] font-medium" :style="{ background: hsl(pair[0]), color: hsl(pair[1]) }">
            <span class="flex items-center gap-1"><Icon name="Store" :size="13" />Curtain {{ theme }}</span>
          </div>
        </div>
      </div>
    </div>
    <p class="text-xs text-muted-foreground">Primary light / dark, then the curtain pair for each theme (contrast at least 6:1). Nothing else follows the accent.</p>
  </div>
</template>
