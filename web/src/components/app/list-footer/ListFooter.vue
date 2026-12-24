<script setup lang="ts">
import type { ListMeta } from '@/app/composables/useListQuery'
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import { Select } from '@/components/ui/select'
import { cn } from '@/app/lib/utils'
import { computed, type Ref } from 'vue'
import { useI18n } from 'vue-i18n'

/**
 * Pagination footer of a server list (prototype Responses table footer): "1–10 of 84" on the left, the per-page
 * picker, then Previous / Next. It reads the useListQuery controller (refs, like ListToolbar's `list`), so page and
 * per_page stay in the URL. `card` is its own bordered bar under a DataTable; `inline` drops the frame for use
 * inside an existing card. `compact` is the Individual responses footer: no per-page picker (the screen fixes the page
 * size), icon-only arrows, "Page X of Y" at every width.
 */
export interface ListFooterController {
  meta: Readonly<Ref<ListMeta>>
  page: Readonly<Ref<number>>
  perPage: Readonly<Ref<number>>
  goToPage(page: number): unknown
  setPerPage(perPage: number): unknown
}

const props = withDefaults(defineProps<{ list: ListFooterController; perPageOptions?: number[]; loading?: boolean; variant?: 'card' | 'inline'; compact?: boolean; class?: string }>(), {
  perPageOptions: () => [10, 25, 50, 100],
  variant: 'card',
})
const { t } = useI18n()

const total = computed(() => props.list.meta.value.total ?? 0)
const perPage = computed(() => props.list.meta.value.per_page ?? props.list.perPage.value)
const page = computed(() => props.list.meta.value.current_page ?? props.list.page.value)
const pages = computed(() => Math.max(1, props.list.meta.value.last_page ?? Math.ceil(total.value / Math.max(1, perPage.value))))
const from = computed(() => (total.value ? (props.list.meta.value.from ?? (page.value - 1) * perPage.value + 1) : 0))
const to = computed(() => (total.value ? (props.list.meta.value.to ?? Math.min(page.value * perPage.value, total.value)) : 0))
const options = computed(() => props.perPageOptions.map((n) => ({ value: n, label: String(n) })))
</script>

<template>
  <div :class="cn('flex flex-wrap items-center justify-between gap-x-4 gap-y-2 px-4 py-2.5 text-xs text-muted-foreground tnum', variant === 'card' ? 'rounded-xl border bg-card shadow-sm' : 'border-t', $props.class)" role="navigation" :aria-label="t('listFooter.label')">
    <span aria-live="polite">{{ t('listFooter.range', { from, to, total }) }}</span>
    <div class="flex items-center gap-3">
      <label v-if="!compact" class="flex items-center gap-2">
        <span class="max-sm:sr-only">{{ t('listFooter.perPage') }}</span>
        <Select :aria-label="t('listFooter.perPage')" :model-value="list.perPage.value" :options="options" size="sm" align="end" :disabled="loading" trigger-class="w-[4.5rem]" @update:model-value="(v) => list.setPerPage(Number(v))" />
      </label>
      <div class="flex items-center gap-1">
        <Button variant="outline" :size="compact ? 'icon-sm' : 'sm'" :class="compact ? '' : 'max-sm:w-8 max-sm:px-0'" :disabled="loading || page <= 1" :aria-label="t('listFooter.previous')" @click="list.goToPage(page - 1)"><Icon name="ChevronLeft" :size="15" /><span v-if="!compact" class="hidden sm:inline">{{ t('listFooter.previous') }}</span></Button>
        <span :class="['px-2', !compact && 'max-sm:hidden']">{{ t('listFooter.page', { page, pages }) }}</span>
        <Button variant="outline" :size="compact ? 'icon-sm' : 'sm'" :class="compact ? '' : 'max-sm:w-8 max-sm:px-0'" :disabled="loading || page >= pages" :aria-label="t('listFooter.next')" @click="list.goToPage(page + 1)"><span v-if="!compact" class="hidden sm:inline">{{ t('listFooter.next') }}</span><Icon name="ChevronRight" :size="15" /></Button>
      </div>
    </div>
  </div>
</template>
