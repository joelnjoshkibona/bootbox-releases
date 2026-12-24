<script setup lang="ts">
import { TooltipContent, TooltipPortal, TooltipProvider, TooltipRoot, TooltipTrigger } from 'reka-ui'

// wrap: a long list of names, over several lines (the +N of an API select)
withDefaults(defineProps<{ content?: string; side?: 'top' | 'bottom' | 'left' | 'right'; wrap?: boolean }>(), { side: 'top' })
</script>

<template>
  <TooltipProvider :delay-duration="300">
    <TooltipRoot>
      <TooltipTrigger as-child><slot /></TooltipTrigger>
      <TooltipPortal>
        <TooltipContent :side="side" :side-offset="8" :collision-padding="8" class="z-[90] rounded-md bg-primary px-3 py-1.5 text-xs text-primary-foreground shadow" :class="wrap ? 'max-w-60 whitespace-normal' : 'whitespace-nowrap'">{{ content }}</TooltipContent>
      </TooltipPortal>
    </TooltipRoot>
  </TooltipProvider>
</template>
