<script setup lang="ts">
import { Icon } from '@/components/ui/icon'

// A picture of the shell's parts; the live shell is the frame around this page.
</script>

<template>
  <div class="grid gap-3">
    <div class="flex h-48 w-full max-w-md overflow-hidden rounded-lg border bg-canvas text-[11px]">
      <div class="hidden w-28 shrink-0 flex-col gap-1 border-r bg-card p-2 sm:flex">
        <div class="flex items-center gap-1.5 pb-1"><span class="grid h-5 w-5 place-items-center rounded bg-primary text-[10px] font-bold text-primary-foreground">O</span><span class="truncate font-medium">Kilima Retail</span></div>
        <span class="flex items-center gap-1.5 rounded bg-accent px-1.5 py-1 font-medium"><Icon name="House" :size="12" />Home</span>
        <span class="flex items-center gap-1.5 px-1.5 py-1 text-muted-foreground"><Icon name="ShoppingCart" :size="12" />Sales</span>
        <span class="flex items-center gap-1.5 px-1.5 py-1 text-muted-foreground"><Icon name="Package" :size="12" />Stock</span>
      </div>
      <div class="flex min-w-0 flex-1 flex-col">
        <div class="flex h-9 shrink-0 items-center gap-2 border-b bg-card px-2"><Icon name="Menu" :size="13" class="sm:hidden" /><span class="font-semibold">Home</span><span class="ml-auto h-5 w-20 rounded border bg-background"></span><Icon name="Bell" :size="13" /><span class="grid h-5 w-5 place-items-center rounded-full bg-primary/10 text-[9px] font-semibold text-primary">AJ</span></div>
        <div class="grid flex-1 content-start gap-1.5 p-2"><span class="h-3 w-24 rounded bg-muted"></span><div class="grid grid-cols-2 gap-1.5"><span class="h-8 rounded border bg-card"></span><span class="h-8 rounded border bg-card"></span></div></div>
      </div>
    </div>
    <p class="text-xs text-muted-foreground">Sidebar from lg (240px, 64px rail); below lg it opens as a left sheet from the Menu button.</p>
  </div>
</template>
