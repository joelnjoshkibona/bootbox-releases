<script setup lang="ts">
import { Icon } from '@/components/ui/icon'
import { iconNames } from '@/components/ui/icon/icons'
import { cn } from '@/app/lib/utils'
import { PopoverContent, PopoverPortal, PopoverRoot, PopoverTrigger } from 'reka-ui'
import { computed, nextTick, ref, useId, watch } from 'vue'
import { useI18n } from 'vue-i18n'

/*
 * picks an icon from every Lucide icon by searching its name, each drawn as it is shown (ApiSelect's look: a
 * trigger with the icon and its name, a portalled popover with a search box). Shows at most 60 at a time, so a search
 * never loads hundreds of icons; with nothing typed, the current one and common choices.
 */
const props = withDefaults(defineProps<{ modelValue?: string | null; label?: string; required?: boolean; disabled?: boolean; names?: readonly string[] }>(), { modelValue: null, names: () => iconNames })
const emit = defineEmits<{ 'update:modelValue': [name: string] }>()
const { t } = useI18n()
const uid = useId()
const open = ref(false)
const query = ref('')
const hi = ref(0)
const search = ref<HTMLInputElement | null>(null)

const COMMON = ['Package', 'Receipt', 'Banknote', 'Wallet', 'Truck', 'Users', 'UserRound', 'Store', 'Tags', 'Tag', 'ListChecks', 'FileText', 'CalendarClock', 'MapPin', 'Layers', 'Image', 'Percent', 'Ruler', 'Boxes', 'ShoppingCart', 'Briefcase', 'ClipboardList', 'Building2', 'Folder']
const words = (name: string) => name.replace(/([a-z0-9])([A-Z])/g, '$1 $2').toLowerCase()
const shown = computed(() => {
  const q = query.value.trim().toLowerCase().replace(/[\s_-]+/g, ' ')
  if (!q) return [...new Set([...(props.modelValue ? [props.modelValue] : []), ...COMMON.filter((n) => props.names.includes(n))])]
  const starts = props.names.filter((n) => words(n).startsWith(q))
  const has = props.names.filter((n) => !words(n).startsWith(q) && (words(n).includes(q) || n.toLowerCase().includes(q.replace(/ /g, ''))))
  return [...starts, ...has].slice(0, 60)
})
watch(shown, () => (hi.value = 0))
watch(open, async (o) => {
  if (!o) return
  query.value = ''
  await nextTick()
  search.value?.focus()
})
function choose(name: string) {
  emit('update:modelValue', name)
  open.value = false
}
function onKey(e: KeyboardEvent) {
  const n = shown.value.length
  if (!n) return
  const step = { ArrowRight: 1, ArrowLeft: -1, ArrowDown: 6, ArrowUp: -6 }[e.key]
  if (step) {
    e.preventDefault()
    hi.value = Math.min(n - 1, Math.max(0, hi.value + step))
  } else if (e.key === 'Enter') {
    e.preventDefault()
    choose(shown.value[hi.value])
  }
}
</script>

<template>
  <div class="grid grid-cols-[minmax(0,1fr)] gap-1.5">
    <span v-if="label" :id="uid" :class="cn('text-sm font-medium', required && 'after:ml-0.5 after:text-destructive after:content-[\'*\']')">{{ label }}</span>
    <PopoverRoot v-model:open="open">
      <PopoverTrigger as-child>
        <button type="button" :disabled="disabled" role="combobox" :aria-expanded="open" :aria-labelledby="label ? uid : undefined" :aria-label="label ? undefined : t('iconPicker.choose')" data-testid="icon-picker" class="flex h-9 w-full items-center gap-2 rounded-md border bg-transparent pl-2 pr-2 text-left text-sm shadow-sm transition-colors focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring disabled:cursor-not-allowed disabled:opacity-50">
          <span class="grid h-6 w-6 shrink-0 place-items-center rounded bg-muted"><Icon v-if="modelValue" :name="modelValue" :size="15" /></span>
          <span :class="cn('flex-1 truncate', !modelValue && 'text-muted-foreground')">{{ modelValue ? words(modelValue) : t('iconPicker.placeholder') }}</span>
          <Icon name="ChevronsUpDown" :size="15" class="shrink-0 opacity-50" />
        </button>
      </PopoverTrigger>
      <PopoverPortal>
        <PopoverContent align="start" :side-offset="4" :collision-padding="8" :aria-label="t('iconPicker.choose')" class="pop z-[95] w-[20rem] overflow-hidden rounded-md border bg-popover p-2 text-popover-foreground shadow-md">
          <div class="flex items-center gap-2 rounded-md border px-2">
            <Icon name="Search" :size="14" class="shrink-0 text-muted-foreground" />
            <input ref="search" v-model="query" type="text" :placeholder="t('iconPicker.search')" :aria-label="t('iconPicker.search')" class="h-8 w-full bg-transparent text-sm outline-none" data-testid="icon-picker-search" @keydown="onKey" />
          </div>
          <p v-if="!query" class="mt-2 px-1 text-xs text-muted-foreground">{{ t('iconPicker.common') }}</p>
          <div v-if="shown.length" role="listbox" :aria-label="t('iconPicker.choose')" class="mt-2 grid max-h-64 grid-cols-6 gap-1 overflow-y-auto">
            <button v-for="(n, i) in shown" :key="n" type="button" role="option" :aria-selected="n === modelValue" :title="words(n)" :aria-label="words(n)" :data-icon="n" :class="cn('grid aspect-square place-items-center rounded-md border border-transparent hover:bg-accent', i === hi && 'border-ring bg-accent', n === modelValue && 'bg-primary/10 text-primary')" @click="choose(n)" @mouseenter="hi = i"><Icon :name="n" :size="18" /></button>
          </div>
          <p v-else class="px-1 py-6 text-center text-sm text-muted-foreground">{{ t('iconPicker.none', { q: query }) }}</p>
          <p v-if="shown.length" class="mt-2 truncate px-1 text-xs text-muted-foreground" aria-live="polite">{{ words(shown[hi] ?? '') }}</p>
        </PopoverContent>
      </PopoverPortal>
    </PopoverRoot>
  </div>
</template>
