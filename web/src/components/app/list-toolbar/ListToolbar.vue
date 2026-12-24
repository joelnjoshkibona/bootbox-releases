<script setup lang="ts">
import { RefreshButton } from '@/components/app/refresh-button'
import { Button } from '@/components/ui/button'
import { DropdownMenu, type MenuItem } from '@/components/ui/dropdown-menu'
import { Icon } from '@/components/ui/icon'
import { openModal } from '@/app/composables/useModal'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import FiltersDialog from '@/components/app/list-toolbar/FiltersDialog.vue'
import type { ListController } from '@/components/app/list-toolbar/types'
import { useFilterChips } from '@/components/app/list-toolbar/useFilterChips'

/*
 * List toolbar (prototype ListToolbar): Refresh · Filters (n) · Clear n · Sort …  [slot:
 * layout toggle, Export/Import when routes exist, New]. Below it, one removable chip per active
 * filter plus the top-bar search. On phones: icons with counts.
 */
const props = defineProps<{ list: ListController }>()
const { t } = useI18n()
const openFilters = () => openModal(FiltersDialog, { list: props.list })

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

const search = computed(() => props.list.search.value.trim())
const chips = useFilterChips(() => props.list)
</script>

<template>
  <div class="flex flex-wrap items-center gap-1 rounded-xl border bg-card p-1.5 shadow-sm">
    <RefreshButton :loading="list.loading.value" :updated-at="list.updatedAt.value" @refresh="list.refresh()" />
    <Button variant="ghost" size="sm" class="gap-1.5 max-sm:px-2" data-testid="filter-trigger-btn" :aria-label="count ? t('listToolbar.filtersActive', { n: count }) : t('listToolbar.filters')" @click="openFilters"><Icon name="ListFilter" :size="15" /><span class="hidden sm:inline">{{ t('listToolbar.filters') }}</span><span v-if="count" class="tnum rounded-full bg-primary px-1.5 text-[11px] font-semibold leading-4 text-primary-foreground">{{ count }}</span></Button>
    <Button v-if="count" variant="ghost" size="sm" class="gap-1.5 text-muted-foreground max-sm:px-2" :aria-label="t('listToolbar.clearAria', { n: count })" @click="list.clearAll()"><Icon name="X" :size="15" /><span class="hidden sm:inline">{{ t('listToolbar.clear', { n: count }) }}</span></Button>
    <DropdownMenu :items="sortItems" :label="t('listToolbar.sortBy')" align="start" @select="onSort">
      <template #trigger><Button variant="ghost" size="sm" class="gap-1.5 max-sm:px-2" :aria-label="t('listToolbar.sortAria', { label: sortLabel, dir: asc ? t('listToolbar.asc') : t('listToolbar.desc') })"><Icon name="ArrowDownUp" :size="15" /><span class="hidden sm:inline">{{ t('listToolbar.sort', { label: sortLabel }) }}</span><span class="text-muted-foreground">{{ asc ? '↑' : '↓' }}</span></Button></template>
    </DropdownMenu>
    <span class="flex-1"></span>
    <slot />
  </div>
  <div v-if="count || search" class="-mt-2 flex flex-wrap gap-1.5" :aria-label="t('listToolbar.activeFilters')">
    <span v-if="search" class="inline-flex max-w-full items-center gap-1 rounded-full border border-primary/40 bg-primary/5 py-0.5 pl-2.5 pr-1 text-xs"><Icon name="Search" :size="11" class="text-primary" /><span class="truncate">{{ t('listToolbar.searchChip', { q: search }) }}</span><button type="button" class="grid h-5 w-5 place-items-center rounded-full text-muted-foreground hover:bg-accent hover:text-foreground" :aria-label="t('listToolbar.clearSearch')" @click="list.clearSearch()"><Icon name="X" :size="12" /></button></span>
    <span v-for="c in chips" :key="c.key" class="inline-flex max-w-full items-center gap-1 rounded-full border bg-card py-0.5 pl-2.5 pr-1 text-xs"><span class="truncate">{{ c.text }}</span><button type="button" class="grid h-5 w-5 place-items-center rounded-full text-muted-foreground hover:bg-accent hover:text-foreground" :aria-label="t('listToolbar.removeFilter', { text: c.text })" @click="list.setFilter(c.key, null)"><Icon name="X" :size="12" /></button></span>
  </div>
</template>
