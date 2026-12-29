<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { openModal } from '@/app/composables/useModal'
import { Button } from '@/components/ui/button'
import { DropdownMenu, type MenuItem } from '@/components/ui/dropdown-menu'
import { Icon } from '@/components/ui/icon'
import ListColumnsDialog from '@/components/app/list-card/ListColumnsDialog.vue'
import type { ListColumn, ListView } from '@/components/app/list-card/types'
import { LIST_VIEWS, useListView, type ViewedList } from '@/components/app/list-card/views'

/* How the user looks at this list, in its toolbar: Columns, and the three views; on a phone one button with a menu. */
const props = defineProps<{ list: ViewedList; columns: () => ListColumn[] }>()
const { t } = useI18n()
const { view, setView } = useListView(() => props.list)
const COLUMNS = '__columns'
const openColumns = () => void openModal(ListColumnsDialog, { list: props.list, columns: props.columns() })
const now = computed(() => LIST_VIEWS.find((v) => v.id === view.value)!)
const items = computed<MenuItem[]>(() => [...LIST_VIEWS.map((v) => ({ id: v.id, label: t(`listCard.views.${v.id}`), icon: v.icon, checked: v.id === view.value })), { separator: true }, { id: COLUMNS, label: t('listCard.columns'), icon: 'SlidersHorizontal' }])
const pick = (it: MenuItem) => (it.id === COLUMNS ? openColumns() : void setView(it.id as ListView))
</script>

<template>
  <div class="flex shrink-0 items-center gap-1" data-testid="list-view">
    <Button variant="ghost" size="sm" class="hidden gap-1.5 px-2 sm:inline-flex" :aria-label="t('listCard.columns')" data-testid="columns-btn" @click="openColumns"><Icon name="SlidersHorizontal" :size="15" /><span class="hidden lg:inline">{{ t('listCard.columns') }}</span></Button>
    <div class="hidden gap-0.5 rounded-md bg-muted p-0.5 sm:flex" role="radiogroup" :aria-label="t('listCard.view')">
      <button v-for="v in LIST_VIEWS" :key="v.id" type="button" role="radio" :aria-checked="view === v.id" :aria-label="t(`listCard.views.${v.id}`)" :title="`${t(`listCard.views.${v.id}`)}: ${t(`listCard.viewHints.${v.id}`)}`" :data-view="v.id" :class="['grid h-7 w-8 place-items-center rounded', view === v.id ? 'bg-background text-foreground shadow-sm' : 'text-muted-foreground hover:text-foreground']" @click="setView(v.id)"><Icon :name="v.icon" :size="15" /></button>
    </div>
    <div class="sm:hidden">
      <DropdownMenu :items="items" :label="t('listCard.view')" align="end" @select="pick">
        <template #trigger><Button variant="ghost" size="sm" class="px-2" :aria-label="t('listCard.viewNow', { view: t(`listCard.views.${view}`) })"><Icon :name="now.icon" :size="15" /></Button></template>
      </DropdownMenu>
    </div>
  </div>
</template>
