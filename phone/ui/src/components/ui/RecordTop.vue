<script setup lang="ts">
import { Icon } from '@/components/ui/icon'

/**
 * A record's top (phone kit RecordTop): what it is, in one dark card. Its icon or picture (slot `lead`), its name, or its
 * amount large when the record is about money, its status (slot `status`, on a plain chip so any status color reads), up to
 * three short facts and up to three quick buttons (call, message). The name wraps; it is never cut short.
 */
export interface TopFact { icon: string; text: string }
export interface TopAction { key: string; icon: string; label: string; run: () => void }
withDefaults(defineProps<{ title: string; icon?: string; sub?: string; label?: string; amount?: string; facts?: TopFact[]; actions?: TopAction[] }>(), { icon: 'FileText', sub: undefined, label: undefined, amount: undefined, facts: () => [], actions: () => [] })
</script>

<template>
  <section class="top rise rounded-xl p-4" data-testid="record-top">
    <div class="flex items-start gap-3">
      <slot name="lead"><span class="grid h-11 w-11 shrink-0 place-items-center rounded-lg bg-white/15"><Icon :name="icon" :size="20" /></span></slot>
      <div class="min-w-0 flex-1">
        <h2 :class="['break-words font-semibold leading-snug', amount ? 'text-sm' : 'text-lg']">{{ title }}</h2>
        <p v-if="sub" class="mt-0.5 break-words text-xs text-white/75">{{ sub }}</p>
        <div class="mt-1.5 flex flex-wrap items-center gap-1.5 text-xs text-foreground empty:hidden [&>*]:rounded-full [&>*]:bg-background"><slot name="status" /></div>
      </div>
    </div>
    <div v-if="amount" class="mt-3"><p v-if="label" class="text-xs text-white/75">{{ label }}</p><p class="text-[26px] font-bold leading-tight tracking-tight tnum">{{ amount }}</p></div>
    <div v-if="facts.length" class="mt-3 flex flex-wrap gap-1.5"><span v-for="f in facts.slice(0, 3)" :key="f.text" class="top-chip"><Icon :name="f.icon" :size="12" class="shrink-0" />{{ f.text }}</span></div>
    <div v-if="actions.length" class="mt-4 grid gap-2" :style="{ gridTemplateColumns: `repeat(${Math.min(3, actions.length)}, minmax(0, 1fr))` }">
      <button v-for="a in actions.slice(0, 3)" :key="a.key" type="button" class="press flex min-h-[52px] flex-col items-center justify-center gap-1 rounded-lg bg-white/15 text-xs font-semibold" :data-top-action="a.key" @click="a.run()"><Icon :name="a.icon" :size="18" />{{ a.label }}</button>
    </div>
  </section>
</template>
