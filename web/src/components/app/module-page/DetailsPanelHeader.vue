<script setup lang="ts">
import { BackButton } from '@/components/app/back-button'
import { RefreshButton } from '@/components/app/refresh-button'
import { Button } from '@/components/ui/button'
import { DropdownMenu, type MenuItem } from '@/components/ui/dropdown-menu'
import { Icon } from '@/components/ui/icon'
import { useI18n } from 'vue-i18n'
import { useRouter, type RouteLocationRaw } from 'vue-router'
import type { Crumb, StatusPill } from '@/components/app/module-page/types'

/*
 * Details header (prototype LocationPage header, FRONTEND_RULES "Details pages"): breadcrumb,
 * 44px icon tile, 24px title, code · type · status. Buttons: Refresh, then the page's actions
 * (#actions: only Edit is promoted, plus at most one defining action), then More (⋮) —
 * delete and rare actions; More hides itself when empty. Embedded (preview in a sheet): no
 * breadcrumb, a View full page button, and links are emitted as `navigate` so the wrapper can
 * close first. Back sits before the first crumb: by default to the first crumb's page, or the page's own #back.
 */
const props = withDefaults(
  defineProps<{
    loading?: boolean
    embedded?: boolean
    breadcrumb?: Crumb[]
    title?: string
    icon?: string
    /** Solid tile (the organization root) instead of the tinted one. */
    solidIcon?: boolean
    code?: string
    typeLabel?: string
    status?: StatusPill | null
    updatedAt?: number
    refreshing?: boolean
    moreItems?: MenuItem[]
    /** Embedded: where View full page goes. */
    fullPageTo?: RouteLocationRaw
    /** Refresh keeps its label on phones. */
    refreshLabeled?: boolean
  }>(),
  { breadcrumb: () => [], moreItems: () => [] },
)
const emit = defineEmits<{ refresh: []; navigate: [to: RouteLocationRaw]; more: [item: MenuItem] }>()
const { t } = useI18n()
const router = useRouter()

function go(to?: RouteLocationRaw) {
  if (!to) return
  if (props.embedded) emit('navigate', to)
  else void router.push(to)
}
</script>

<template>
  <div class="grid grid-cols-[minmax(0,1fr)] gap-4">
    <nav v-if="!embedded && breadcrumb.length" class="flex flex-wrap items-center gap-1 text-xs text-muted-foreground" :aria-label="t('modulePage.breadcrumb')">
      <slot name="back"><BackButton v-if="breadcrumb[0]?.to" :fallback="breadcrumb[0].to" :label="breadcrumb[0].label" /></slot>
      <template v-for="(c, i) in breadcrumb" :key="i">
        <Icon v-if="i > 0" name="ChevronRight" :size="12" />
        <span v-if="i === breadcrumb.length - 1" class="font-medium text-foreground" aria-current="page">{{ c.label }}</span>
        <button v-else type="button" class="-mx-1 inline-flex min-h-8 items-center rounded px-1 hover:text-foreground disabled:hover:text-muted-foreground" :disabled="c.disabled || !c.to" @click="go(c.to)">{{ c.label }}</button>
      </template>
    </nav>
    <div class="flex flex-wrap items-start justify-between gap-3">
      <div v-if="loading && !title" class="flex min-w-0 items-center gap-3" aria-busy="true" :aria-label="t('modulePage.loading')">
        <div class="h-11 w-11 shrink-0 animate-pulse rounded-lg bg-muted"></div>
        <div class="grid gap-2"><div class="h-6 w-48 animate-pulse rounded bg-muted"></div><div class="h-3 w-32 animate-pulse rounded bg-muted"></div></div>
      </div>
      <div v-else class="flex min-w-0 items-center gap-3">
        <slot name="icon"><span :class="['grid h-11 w-11 shrink-0 place-items-center rounded-lg', solidIcon ? 'bg-primary text-primary-foreground' : 'bg-primary/10 text-primary']"><Icon :name="icon ?? 'FileText'" :size="20" /></span></slot>
        <div class="min-w-0">
          <slot name="title"><h2 class="truncate text-xl font-semibold tracking-tight sm:text-2xl">{{ title }}</h2></slot>
          <p v-if="code || typeLabel || status || $slots.meta" class="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-muted-foreground">
            <span v-if="code" class="font-mono text-xs">{{ code }}</span><span v-if="code && typeLabel">·</span><span v-if="typeLabel">{{ typeLabel }}</span>
            <span v-if="status" data-testid="header-status" :class="['inline-flex items-center gap-1.5 rounded-full border border-current/15 px-2.5 py-0.5 text-xs font-medium', status.cls ?? 'bg-muted text-muted-foreground']"><span :class="['h-1.5 w-1.5 rounded-full', status.dot ?? 'bg-muted-foreground']"></span>{{ status.label }}</span>
            <slot name="meta" />
          </p>
        </div>
      </div>
      <div class="flex flex-wrap gap-1.5">
        <RefreshButton :loading="refreshing" :updated-at="updatedAt" :labeled="refreshLabeled" @refresh="emit('refresh')" />
        <Button v-if="embedded && fullPageTo" variant="outline" size="sm" @click="emit('navigate', fullPageTo)"><Icon name="Maximize2" :size="14" />{{ t('modulePage.fullPage') }}</Button>
        <slot name="actions" />
        <slot name="more-menu">
          <DropdownMenu v-if="moreItems.length" :items="moreItems" @select="emit('more', $event)">
            <template #trigger><Button variant="outline" size="icon" :aria-label="t('modulePage.more')"><Icon name="EllipsisVertical" :size="15" /></Button></template>
          </DropdownMenu>
        </slot>
      </div>
    </div>
  </div>
</template>
