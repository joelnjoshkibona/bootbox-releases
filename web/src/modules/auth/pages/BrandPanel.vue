<script setup lang="ts">
import { Icon } from '@/components/ui/icon'
import { useI18n } from 'vue-i18n'

/**
 * The middle of the sign-in page's brand panel: a still picture of the product, a headline and three points. This file
 * and its brandPanel.json (one per language, in locales/) are the product's own (docs/guide/9-starting-a-product.md): a product draws its
 * picture, writes its words and a later Bootbox leaves them alone. Bootbox's own is neutral.
 */
const { t } = useI18n()
const POINTS = [
  { icon: 'Users', key: 'users' },
  { icon: 'MapPin', key: 'places' },
  { icon: 'ChartColumn', key: 'reports' },
]
</script>

<template>
  <div class="relative">
    <!-- the picture: two cards, one behind the other, on the headline's left edge (on a wide panel a centered picture floated away from it) -->
    <div class="pointer-events-none relative h-64 max-w-sm select-none" aria-hidden="true">
      <div class="absolute left-8 right-0 top-0 rotate-[4deg] rounded-xl bg-primary-foreground/10 p-4 ring-1 ring-primary-foreground/15">
        <div class="h-2 w-24 rounded bg-primary-foreground/30"></div>
        <div class="mt-3 grid h-20 grid-cols-5 items-end gap-1.5">
          <span class="rounded-t bg-primary-foreground/40" style="height: 30%"></span><span class="rounded-t bg-primary-foreground/40" style="height: 55%"></span><span class="rounded-t bg-primary-foreground/40" style="height: 40%"></span><span class="rounded-t bg-primary-foreground/80" style="height: 95%"></span><span class="rounded-t bg-primary-foreground/40" style="height: 62%"></span>
        </div>
      </div>
      <div class="absolute left-0 right-10 top-24 -rotate-[2deg] rounded-xl bg-background p-4 text-foreground shadow-2xl">
        <div class="h-2 w-32 rounded bg-foreground/20"></div>
        <div class="mt-3 grid gap-2">
          <div v-for="(w, i) in ['w-40', 'w-32', 'w-36']" :key="i" class="flex items-center gap-2"><span :class="['h-3.5 w-3.5 rounded-full border-2', i === 0 ? 'border-primary bg-primary/20' : 'border-muted-foreground/40']"></span><span :class="['h-2 rounded bg-foreground/15', w]"></span></div>
        </div>
      </div>
    </div>
    <h2 class="mt-6 max-w-md text-3xl font-semibold leading-tight tracking-tight" style="text-wrap: balance">{{ t('brandPanel.headline') }}</h2>
    <ul class="mt-5 grid gap-2.5 text-sm text-primary-foreground/85">
      <li v-for="p in POINTS" :key="p.key" class="flex items-center gap-2.5"><Icon :name="p.icon" :size="16" />{{ t(`brandPanel.points.${p.key}`) }}</li>
    </ul>
  </div>
</template>
