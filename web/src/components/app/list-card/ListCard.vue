<script setup lang="ts">
import { ListFooter } from '@/components/app/list-footer'
import BatchBar from '@/components/app/list-card/BatchBar.vue'
import ListViewSwitch from '@/components/app/list-card/ListViewSwitch.vue'
import { LIST_CARD } from '@/components/app/list-card/views'
import FiltersDialog from '@/components/app/list-toolbar/FiltersDialog.vue'
import { useFilterChips } from '@/components/app/list-toolbar/useFilterChips'
import { RefreshButton } from '@/components/app/refresh-button'
import { Button } from '@/components/ui/button'
import { DropdownMenu, type MenuItem } from '@/components/ui/dropdown-menu'
import { Icon } from '@/components/ui/icon'
import { Tabs } from '@/components/ui/tabs'
import { openModal } from '@/app/composables/useModal'
import { computed, provide, shallowRef } from 'vue'
import { useI18n } from 'vue-i18n'
import type { ListCardList, ListColumn, QuickTab } from '@/components/app/list-card/types'

/*
 * ListCard (prototype parts_listcard.js ListCard): one card per list, stacked the same at every width:
 *   toolbar  Refresh · Filters (n) · Clear n · Sort · #tools            Columns · view switch · #actions (ListShare, then the create button)
 *   quick tabs (own scrollable row, only when declared) · own search (own row) · filter chips · #summary
 *   default slot (ListRows, or the page's empty state), dimmed while loading · footer
 * a list with bulk actions (useBatch sets list.batch) shows Batch after Sort; while batch mode is on, the batch bar
 * takes the toolbar's place, and on a phone the card leaves room for the bar fixed at the bottom.
 * `search` given → the list's own search box (scoped lists, page-level tabs); left out → the top-bar search
 * shows as a chip. `refresh: false` inside details tabs (the page header refreshes). The footer (rows shown, per
 * page, pages) shows when the list is a server list with more than one page, or more rows than the smallest page.
 */
const props = withDefaults(
  defineProps<{
    list: ListCardList
    tabs?: QuickTab[]
    quick?: string
    search?: string
    placeholder?: string
    refresh?: boolean
    footer?: boolean
    perPageOptions?: number[]
  }>(),
  { tabs: undefined, quick: undefined, search: undefined, placeholder: undefined, refresh: true, footer: true, perPageOptions: () => [10, 25, 50, 100] },
)
const emit = defineEmits<{ 'update:quick': [value: string]; 'update:search': [value: string] }>()
const { t } = useI18n()
/** The columns of the ListRows inside, while it is drawn: the view switch is for them. */
const columns = shallowRef<(() => ListColumn[]) | null>(null)
provide(LIST_CARD, { columns })

const count = computed(() => props.list.activeCount.value)
const sortLabel = computed(() => props.list.sorts.value.find((s) => s.value === props.list.sort.value)?.label ?? '')
const asc = computed(() => props.list.order.value === 'asc')
const sortItems = computed<MenuItem[]>(() => [
  ...props.list.sorts.value.map((s) => ({ id: s.value, label: s.label, checked: props.list.sort.value === s.value })),
  { separator: true },
  { id: '__asc', label: t('listToolbar.ascending'), icon: 'ArrowUpNarrowWide', checked: asc.value },
  { id: '__desc', label: t('listToolbar.descending'), icon: 'ArrowDownWideNarrow', checked: !asc.value },
])
function onSort(it: MenuItem) {
  if (it.id === '__asc' || it.id === '__desc') props.list.setSort(props.list.sort.value, it.id === '__asc' ? 'asc' : 'desc')
  else if (it.id) props.list.setSort(it.id)
}
const openFilters = () => openModal(FiltersDialog, { list: props.list })

const own = computed(() => props.search !== undefined)
const topQ = computed(() => (own.value ? '' : props.list.search.value.trim()))
const chips = useFilterChips(() => props.list)
const ph = computed(() => props.placeholder ?? t('listCard.search'))

const loading = computed(() => props.list.loading.value)
const firstLoading = computed(() => !!props.list.firstLoad?.value && loading.value)

/* Paging footer: only for server lists (meta + paging), and only when there is something to page. */
const showFooter = computed(() => {
  const l = props.list
  if (!props.footer || !l.meta || !l.page || !l.perPage || !l.goToPage || !l.setPerPage) return false
  const m = l.meta.value
  const total = m.total ?? 0
  const per = m.per_page ?? l.perPage.value
  const pages = m.last_page ?? Math.ceil(total / Math.max(1, per))
  return pages > 1 || total > Math.min(...props.perPageOptions)
})
const B = computed(() => props.list.batch ?? null)
const footerList = computed(() => props.list as Required<Pick<ListCardList, 'meta' | 'page' | 'perPage' | 'goToPage' | 'setPerPage'>>)
</script>

<template>
  <section class="kpi min-w-0 overflow-hidden rounded-xl border bg-card shadow-sm" data-list-card>
    <div class="grid grid-cols-[minmax(0,1fr)] gap-2 border-b p-2 sm:px-3">
      <BatchBar v-if="B && B.on" :b="B" />
      <div v-else class="flex flex-wrap items-center gap-x-1 gap-y-2">
        <div class="flex items-center gap-1">
          <RefreshButton v-if="refresh" :loading="loading" :updated-at="list.updatedAt.value" @refresh="list.refresh()" />
          <Button variant="ghost" size="sm" class="gap-1.5 max-sm:px-2" data-testid="filter-trigger-btn" :aria-label="count ? t('listToolbar.filtersActive', { n: count }) : t('listToolbar.filters')" @click="openFilters"><Icon name="ListFilter" :size="15" /><span class="hidden sm:inline">{{ t('listToolbar.filters') }}</span><span v-if="count" class="tnum rounded-full bg-primary px-1.5 text-[11px] font-semibold leading-4 text-primary-foreground">{{ count }}</span></Button>
          <Button v-if="count" variant="ghost" size="sm" class="gap-1.5 text-muted-foreground max-sm:px-2" :aria-label="t('listToolbar.clearAria', { n: count })" @click="list.clearAll()"><Icon name="X" :size="15" /><span class="hidden sm:inline">{{ t('listToolbar.clear', { n: count }) }}</span></Button>
          <DropdownMenu :items="sortItems" :label="t('listToolbar.sortBy')" align="start" @select="onSort">
            <template #trigger><Button variant="ghost" size="sm" class="gap-1.5 max-sm:px-2" :aria-label="t('listToolbar.sortAria', { label: sortLabel, dir: asc ? t('listToolbar.asc') : t('listToolbar.desc') })"><Icon name="ArrowDownUp" :size="15" /><span class="hidden sm:inline">{{ t('listToolbar.sort', { label: sortLabel }) }}</span><span class="text-muted-foreground">{{ asc ? '↑' : '↓' }}</span></Button></template>
          </DropdownMenu>
          <Button v-if="B && B.usable()" variant="ghost" size="sm" class="gap-1.5 max-sm:px-2" :aria-label="t('batch.toggleAria')" data-testid="batch-toggle" @click="B.start()"><Icon name="ListChecks" :size="15" /><span class="hidden sm:inline">{{ t('batch.toggle') }}</span></Button>
          <slot name="tools" />
        </div>
        <div v-if="$slots.actions || columns" class="ml-auto flex flex-wrap items-center justify-end gap-1.5"><ListViewSwitch v-if="columns" :list="list" :columns="columns" /><slot name="actions" /></div>
      </div>
      <div v-if="tabs" class="lc-tabs -mx-2 min-w-0 px-2 sm:-mx-3 sm:px-3"><Tabs :model-value="quick" :items="tabs" @update:model-value="(v) => emit('update:quick', v)" /></div>
      <div v-if="own" class="relative min-w-0">
        <Icon name="Search" :size="14" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-muted-foreground" />
        <input :value="search" type="text" enterkeyhint="search" :placeholder="ph" :aria-label="ph" class="h-8 w-full rounded-md border border-input bg-background pl-8 pr-8 text-sm outline-none focus-visible:ring-1 focus-visible:ring-ring" @input="emit('update:search', ($event.target as HTMLInputElement).value)" />
        <button v-if="search" type="button" class="absolute right-1 top-1/2 grid h-6 w-6 -translate-y-1/2 place-items-center rounded text-muted-foreground hover:bg-accent" :aria-label="t('listToolbar.clearSearch')" @click="emit('update:search', '')"><Icon name="X" :size="13" /></button>
      </div>
      <div v-if="count || topQ" class="flex flex-wrap gap-1.5" :aria-label="t('listToolbar.activeFilters')">
        <span v-if="topQ" class="inline-flex max-w-full items-center gap-1 rounded-full border border-primary/40 bg-primary/5 py-0.5 pl-2.5 pr-1 text-xs"><Icon name="Search" :size="11" class="shrink-0 text-primary" /><span class="min-w-0 break-words">{{ t('listToolbar.searchChip', { q: topQ }) }}</span><button type="button" class="grid h-5 w-5 place-items-center rounded-full text-muted-foreground hover:bg-accent hover:text-foreground" :aria-label="t('listToolbar.clearSearch')" @click="list.clearSearch()"><Icon name="X" :size="12" /></button></span>
        <span v-for="c in chips" :key="c.key" class="inline-flex max-w-full items-center gap-1 rounded-full border bg-background py-0.5 pl-2.5 pr-1 text-xs"><span class="min-w-0 break-words">{{ c.text }}</span><button type="button" class="grid h-5 w-5 place-items-center rounded-full text-muted-foreground hover:bg-accent hover:text-foreground" :aria-label="t('listToolbar.removeFilter', { text: c.text })" @click="list.setFilter(c.key, null)"><Icon name="X" :size="12" /></button></span>
      </div>
    </div>
    <div v-if="$slots.summary" class="border-b"><slot name="summary" /></div>
    <div v-if="firstLoading" class="grid h-32 place-items-center" role="status" :aria-label="t('listCard.loading')"><Icon name="LoaderCircle" :size="20" class="animate-spin text-muted-foreground" /></div>
    <div v-else :class="['transition-opacity', loading && 'pointer-events-none opacity-60']" :aria-busy="loading || undefined"><slot /></div>
    <div v-if="B && B.on" class="h-24 sm:hidden" aria-hidden="true"></div>
    <ListFooter v-if="showFooter" :list="footerList" :per-page-options="perPageOptions" :loading="loading" variant="inline" />
  </section>
</template>
