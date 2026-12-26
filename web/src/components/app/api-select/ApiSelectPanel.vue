<script setup lang="ts">
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import type { SelectId, SelectOption } from '@/app/composables/useSelectLabels'
import { cn } from '@/app/lib/utils'
import { useI18n } from 'vue-i18n'

import type { ApiSelectPanelState } from '@/components/app/api-select/types'

// The search box + option list shared by ApiSelect's desktop popover and phone bottom sheet.

const props = defineProps<{
  state: ApiSelectPanelState
  options: SelectOption[]
  values: SelectId[]
  multiple: boolean
  noun: string
  sheet: boolean
  canCreate: boolean
  createLabel: string
  /** The create row is the arrow keys' stop now. */
  createActive?: boolean
  setSearch: (el: HTMLInputElement | null) => void
  setList: (el: HTMLElement | null) => void
  setSentinel: (el: HTMLElement | null) => void
}>()
const emit = defineEmits<{ query: [value: string]; key: [event: KeyboardEvent]; choose: [option: SelectOption]; hover: [index: number]; load: [next: boolean]; create: []; hoverCreate: [] }>()
defineSlots<{ option?: (props: { option: SelectOption; selected: boolean; query: string }) => unknown }>()

const { t } = useI18n()
const STALE = ['archived', 'restricted', 'missing']
/** Compared as text: a page may hold an id as '7' where the list says 7. */
const chosen = (value: SelectId) => props.values.some((v) => String(v) === String(value))

function mark(s: string, query: string): string[] {
  const q = query.trim()
  if (q.length < 2 || !s) return [s]
  const i = s.toLowerCase().indexOf(q.toLowerCase())
  return i < 0 ? [s] : [s.slice(0, i), s.slice(i, i + q.length), s.slice(i + q.length)]
}
const fallbackLabel = (r: SelectOption) => r.label || (r.status === 'restricted' ? t('apiSelect.restricted') : r.status === 'missing' ? t('apiSelect.deleted') : String(r.value))
</script>

<template>
  <div class="border-b p-1.5">
    <div class="relative">
      <Icon name="Search" :size="14" class="pointer-events-none absolute left-2.5 top-1/2 -translate-y-1/2 text-muted-foreground" />
      <input :ref="(el) => setSearch(el as HTMLInputElement | null)" :value="state.q" :placeholder="t('apiSelect.search', { noun })" class="h-9 w-full rounded-md bg-transparent pl-8 pr-8 text-sm outline-none" aria-autocomplete="list" @input="emit('query', ($event.target as HTMLInputElement).value)" @keydown="emit('key', $event)" />
      <Icon v-if="state.loading" name="LoaderCircle" :size="14" class="absolute right-2.5 top-1/2 -translate-y-1/2 animate-spin text-muted-foreground" />
    </div>
  </div>
  <div :ref="(el) => setList(el as HTMLElement | null)" class="min-h-0 flex-1 overflow-y-auto overscroll-contain p-1" role="listbox" :aria-multiselectable="multiple" :aria-busy="state.loading || state.more">
    <p v-if="state.q.trim().length === 1" class="px-2 py-1.5 text-xs text-muted-foreground">{{ t('apiSelect.oneMore') }}</p>
    <div v-if="state.failed && !options.length" class="flex flex-col items-center gap-2 px-3 py-6 text-center">
      <Icon name="WifiOff" :size="22" class="text-muted-foreground/60" />
      <p class="text-sm text-muted-foreground">{{ t('apiSelect.loadFailed', { noun }) }}</p>
      <Button size="sm" variant="outline" @click="emit('load', false)"><Icon name="RotateCw" :size="13" />{{ t('apiSelect.retry') }}</Button>
    </div>
    <template v-else>
      <p v-if="state.pinned.length" class="px-2 pb-0.5 pt-1 text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">{{ t('apiSelect.selected') }}</p>
      <button
        v-for="(r, i) in options"
        :key="r.value"
        type="button"
        role="option"
        :aria-selected="chosen(r.value)"
        :disabled="r.status === 'restricted' || r.status === 'missing'"
        :class="cn('flex w-full items-center gap-2 rounded-sm px-2 py-1.5 text-left disabled:cursor-default', sheet && 'min-h-10', state.hi === i ? 'bg-accent' : '', i === state.pinned.length && state.pinned.length ? 'mt-1 border-t pt-2' : '')"
        @mouseenter="emit('hover', i)"
        @click="emit('choose', r)"
      >
        <span v-if="multiple" :class="cn('grid h-4 w-4 shrink-0 place-items-center rounded-sm border border-primary', chosen(r.value) && 'bg-primary text-primary-foreground')"><Icon v-if="chosen(r.value)" name="Check" :size="11" :stroke-width="3" /></span>
        <slot name="option" :option="r" :selected="chosen(r.value)" :query="state.q">
          <span class="min-w-0 flex-1">
            <span :class="cn('flex items-center gap-1.5 break-words text-sm', STALE.includes(r.status ?? '') && 'text-muted-foreground')">
              <Icon v-if="r.status === 'restricted'" name="Lock" :size="12" />
              <span class="min-w-0 break-words"><template v-for="(part, pi) in mark(fallbackLabel(r), state.q)" :key="pi"><mark v-if="pi === 1" class="rounded-sm bg-primary/15 text-foreground">{{ part }}</mark><template v-else>{{ part }}</template></template></span>
              <span v-if="r.status === 'archived'" class="shrink-0 text-xs text-warning">{{ t('apiSelect.archived') }}</span>
            </span>
            <span v-if="r.sub" class="block break-words text-xs text-muted-foreground">{{ r.sub }}</span>
          </span>
        </slot>
        <Icon v-if="!multiple && chosen(r.value)" name="Check" :size="14" />
      </button>
      <div v-if="state.loading && !options.length" class="grid gap-1 p-1"><div v-for="n in 5" :key="n" class="h-9 animate-pulse rounded-sm bg-muted/70"></div></div>
      <p v-else-if="!state.loading && !options.length" class="flex flex-col items-center gap-1 px-3 py-6 text-center text-sm text-muted-foreground"><template v-if="state.q.trim()"><Icon name="SearchX" :size="22" class="text-muted-foreground/60" />{{ t('apiSelect.noMatch', { noun, query: state.q.trim() }) }}</template><template v-else><Icon name="Inbox" :size="22" class="text-muted-foreground/60" />{{ t('apiSelect.nothingYet', { noun }) }}</template></p>
      <div :ref="(el) => setSentinel(el as HTMLElement | null)" class="h-px" aria-hidden="true"></div>
      <p v-if="state.more" class="flex items-center justify-center gap-2 px-2 py-2 text-xs text-muted-foreground"><Icon name="LoaderCircle" :size="13" class="animate-spin" />{{ t('apiSelect.loadingMore') }}</p>
      <p v-else-if="state.failed && options.length" class="flex items-center justify-center gap-2 px-2 py-2 text-xs text-muted-foreground">{{ t('apiSelect.moreFailed') }}<button type="button" class="font-medium text-primary" @click="emit('load', true)">{{ t('apiSelect.retry') }}</button></p>
      <p v-else-if="options.length && !state.hasMore && !state.loading" class="px-2 py-1.5 text-center text-[11px] text-muted-foreground">{{ t('apiSelect.thatsAll', { n: options.length }) }}</p>
    </template>
  </div>
  <!-- the create row: fixed at the foot, above Clear and Save, whether or not anything matched; the last arrow stop -->
  <button v-if="canCreate" type="button" data-testid="picker-create" :data-active="createActive ? 'true' : undefined" :class="cn('flex shrink-0 items-start gap-2 border-t px-3 py-2.5 text-left text-sm font-medium text-primary hover:bg-accent', sheet && 'min-h-11', createActive && 'bg-accent')" @mouseenter="emit('hoverCreate')" @click="emit('create')"><Icon name="Plus" :size="15" class="mt-0.5 shrink-0" /><span class="min-w-0 break-words">{{ createLabel }}</span></button>
</template>
