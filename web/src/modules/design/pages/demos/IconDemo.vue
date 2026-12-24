<script setup lang="ts">
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'

const names = ['ShoppingCart', 'PackagePlus', 'Wallet', 'ClipboardCheck', 'Users', 'Bell', 'Settings', 'Search']
</script>

<template>
  <div class="grid gap-4">
    <div class="flex flex-wrap items-center gap-4 text-muted-foreground"><Icon v-for="n in names" :key="n" :name="n" /></div>
    <div class="flex flex-wrap items-end gap-4"><div v-for="s in [13, 15, 16, 18, 20]" :key="s" class="text-center"><Icon name="Package" :size="s" class="mx-auto" /><p class="mt-1 text-[11px] tabular-nums">{{ s }}</p></div></div>
    <div class="flex flex-wrap items-center gap-2"><Button size="sm"><Icon name="Plus" :size="14" />New sale</Button><span class="inline-flex items-center gap-1 rounded-md bg-warning/15 px-1.5 py-0.5 text-[11px] font-medium text-warning"><Icon name="TriangleAlert" :size="11" />Low stock</span><Icon name="Star" :size="16" class="text-warning" fill="currentColor" /></div>
  </div>
</template>
