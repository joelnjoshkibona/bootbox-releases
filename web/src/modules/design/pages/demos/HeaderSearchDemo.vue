<script setup lang="ts">
import { Icon } from '@/components/ui/icon'
</script>

<template>
  <!-- Static picture of the list mode, as on the prototype's Design page; the live box sits in the app header. -->
  <div class="grid max-w-md gap-2 text-sm">
    <div class="relative"><Icon name="Search" :size="14" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-muted-foreground" /><div class="flex h-9 items-center rounded-md border border-input pl-8 pr-2 text-muted-foreground shadow-sm">Search forms<span class="ml-auto rounded border bg-muted px-1.5 text-[10px]">Forms</span></div></div>
    <div class="rounded-lg border p-1.5 shadow-sm">
      <p class="px-2 py-1 text-xs text-muted-foreground">3 forms match "staff" · shown below</p>
      <div class="-mx-1.5 my-1 h-px bg-border"></div>
      <p class="flex items-center gap-2 rounded-md bg-accent px-2 py-2"><Icon name="Globe" :size="15" class="text-muted-foreground" />Search everywhere for "staff"</p>
    </div>
  </div>
</template>
