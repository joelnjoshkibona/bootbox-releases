<script setup lang="ts">
import { Button } from '@/components/ui/button'
import { closeCurtain, curtain, openCurtain } from '@/app/composables/useCurtain'
import { ref } from 'vue'

// Plays the real page curtain once: close (440ms), hold, open (600ms). The router does this where the whole screen changes.
const reduced = typeof window !== 'undefined' && !!window.matchMedia?.('(prefers-reduced-motion: reduce)').matches
const busy = ref(false)
async function play() {
  busy.value = true
  await closeCurtain('curtain.pages.dashboard')
  await new Promise((r) => setTimeout(r, 900))
  await openCurtain(0)
  busy.value = false
}
</script>

<template>
  <div class="grid gap-2">
    <div class="flex flex-wrap items-center gap-2"><Button variant="outline" :disabled="busy || reduced" @click="play">Play the curtain</Button><span class="text-xs text-muted-foreground">State: <code class="font-mono">{{ curtain.state }}</code></span></div>
    <p class="text-xs text-muted-foreground">{{ reduced ? 'Reduced motion is on, so the curtain never plays.' : 'The loader text shows when the next page takes longer than 300ms.' }}</p>
  </div>
</template>
