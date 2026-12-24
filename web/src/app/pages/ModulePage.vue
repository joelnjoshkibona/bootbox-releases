<script setup lang="ts">
import { AccessGate } from '@/components/app/module-page'
import { EmptyState } from '@/components/app/states'
import { Icon } from '@/components/ui/icon'
import { useI18n } from 'vue-i18n'

/*
 * /:org/<menu route>: every menu leaf whose screen belongs to a later phase. AccessGate runs the permission
 * check first: without the leaf's permission the page is the No access page with Request access; with it,
 * a Coming soon empty state under the page's breadcrumb. An unknown segment is the not-found page.
 */
const { t } = useI18n()
</script>

<template>
  <AccessGate v-slot="{ found }">
    <div class="page-detail grid grid-cols-[minmax(0,1fr)] gap-4">
      <nav class="flex flex-wrap items-center gap-1.5 text-xs text-muted-foreground" :aria-label="t('states.comingSoon.breadcrumb')">
        <template v-if="found.parent"><span>{{ found.parent.title }}</span><Icon name="ChevronRight" :size="12" /><template v-if="found.leaf.group_label"><span>{{ found.leaf.group_label }}</span><Icon name="ChevronRight" :size="12" /></template></template>
        <span class="font-medium text-foreground">{{ found.leaf.title }}</span>
      </nav>
      <div class="flex items-center gap-3"><span class="grid h-10 w-10 place-items-center rounded-lg bg-primary/10 text-primary"><Icon :name="found.leaf.icon ?? 'Circle'" :size="20" /></span><h2 class="text-xl font-semibold tracking-tight">{{ found.leaf.title }}</h2></div>
      <EmptyState class="kpi px-6 py-14" :icon="found.leaf.icon ?? 'Circle'" :title="t('states.comingSoon.title', { page: found.leaf.title })" :description="t('states.comingSoon.body')" />
    </div>
  </AccessGate>
</template>
