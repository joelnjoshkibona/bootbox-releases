<script setup lang="ts">
import { Icon } from '@/components/ui/icon'
</script>

<template>
  <!-- Static picture of the open popover, as on the prototype's Design page; the live switcher sits at the top of the sidebar. -->
  <div class="w-64 rounded-lg border bg-popover p-1.5 shadow-md">
    <p class="px-2 pb-1 pt-1 text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">Your organizations</p>
    <div class="flex items-center gap-2.5 rounded-md bg-accent p-2"><span class="grid h-8 w-8 place-items-center rounded-md bg-primary text-sm font-semibold text-primary-foreground">K</span><span class="min-w-0 flex-1"><span class="block text-sm font-medium">Kilima Retail</span><span class="block text-xs text-muted-foreground">Owner · 8 forms</span></span><Icon name="Check" :size="15" class="text-primary" /></div>
  </div>
</template>
