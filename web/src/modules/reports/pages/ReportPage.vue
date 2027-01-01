<script setup lang="ts">
import { BackButton } from '@/components/app/back-button'
import { Skeleton } from '@/components/app/states'
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import { usePageTitle } from '@/app/composables/usePageTitle'
import { ApiError } from '@/app/lib/api'
import { orgPath } from '@/app/lib/menus'
import { computed, onBeforeUnmount, ref, shallowRef, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { reportsClient } from '@/modules/reports/pages/client'
import ReportViewer from '@/modules/reports/pages/ReportViewer.vue'
import type { ReportDefinition } from '@/modules/reports/pages/report'

/*
 * /:org/reports/:key (prototype ReportPage): the report's definition, then its viewer. An unknown report and one
 * this user may not open look the same (the API answers 404 for both).
 */
const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const slug = computed(() => String(route.params.org))
const key = computed(() => String(route.params.key ?? ''))

const def = shallowRef<ReportDefinition | null>(null)
const failed = ref<null | 404 | 0>(null)
let ctrl: AbortController | null = null
async function load() {
  ctrl?.abort()
  const c = (ctrl = new AbortController())
  def.value = null
  failed.value = null
  try {
    const d = await reportsClient.definition(key.value, c.signal)
    if (!c.signal.aborted) def.value = d
  } catch (e) {
    if (!c.signal.aborted) failed.value = e instanceof ApiError && e.status === 404 ? 404 : 0
  }
}
watch(key, () => void load(), { immediate: true })
onBeforeUnmount(() => ctrl?.abort())
usePageTitle(() => def.value?.name ?? null)

const listPath = computed(() => orgPath(slug.value, '/reports'))
const back = () => void router.push(orgPath(slug.value, '/reports'))
</script>

<template>
  <div v-if="failed !== null" class="mx-auto grid max-w-md place-items-center gap-2 py-16 text-center">
    <span class="grid h-12 w-12 place-items-center rounded-full bg-muted"><Icon name="FileX" :size="22" class="text-muted-foreground" /></span>
    <h2 class="text-lg font-semibold">{{ failed === 404 ? t('reports.viewer.notFound') : t('reports.viewer.failed') }}</h2>
    <p class="text-sm text-muted-foreground">{{ failed === 404 ? t('reports.viewer.notFoundHelp') : t('reports.loadFailed') }}</p>
    <div class="mt-2 flex gap-2">
      <Button variant="outline" @click="back"><Icon name="ArrowLeft" :size="14" />{{ t('reports.viewer.all') }}</Button>
      <Button v-if="failed === 0" @click="load"><Icon name="RotateCw" :size="14" />{{ t('reports.retry') }}</Button>
    </div>
  </div>
  <div v-else-if="!def" class="page-wide grid gap-4" role="status" :aria-label="t('reports.viewer.loading')">
    <Skeleton class="h-6 w-64" /><Skeleton class="h-11 w-96" /><Skeleton class="h-80 w-full" />
  </div>
  <div v-else class="page-wide grid grid-cols-[minmax(0,1fr)] gap-4" data-testid="report-page">
    <!-- The prototype's report header: breadcrumb, then the name and what it shows. The list card below has Refresh. -->
    <nav class="flex flex-wrap items-center gap-1 text-xs text-muted-foreground" :aria-label="t('modulePage.breadcrumb')">
      <BackButton :fallback="listPath" :label="t('reports.title')" />
      <button type="button" class="hover:text-foreground" @click="back">{{ t('reports.title') }}</button>
      <Icon name="ChevronRight" :size="12" />
      <span class="font-medium text-foreground" aria-current="page">{{ def.name }}</span>
    </nav>
    <ReportViewer :key="def.key" :def="def">
      <template #heading>
        <div class="flex min-w-0 items-center gap-3">
          <span class="grid h-11 w-11 shrink-0 place-items-center rounded-lg bg-primary/10 text-primary"><Icon name="ChartColumn" :size="20" /></span>
          <div class="min-w-0">
            <h2 class="truncate text-xl font-semibold tracking-tight sm:text-2xl">{{ def.name }}</h2>
            <p class="text-sm text-muted-foreground">{{ def.description || def.module }}</p>
          </div>
        </div>
      </template>
    </ReportViewer>
  </div>
</template>
