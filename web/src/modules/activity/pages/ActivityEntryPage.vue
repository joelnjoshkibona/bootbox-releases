<script setup lang="ts">
import { CodeBlock } from '@/components/app/code-block'
import { type Crumb, DetailsPanelHeader } from '@/components/app/module-page'
import { useNow } from '@/components/app/refresh-button'
import { Skeleton } from '@/components/app/states'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Icon } from '@/components/ui/icon'
import { usePageTitle } from '@/app/composables/usePageTitle'
import { api, ApiError } from '@/app/lib/api'
import { orgPath } from '@/app/lib/menus'
import { payload } from '@/app/lib/payload'
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { stamp, whenLabel, type ActivityEntry } from '@/modules/activity/pages/activity'
import ChangesCard from '@/modules/activity/pages/ChangesCard.vue'

/*
 * /:org/activity/:uuid (not in the prototype): one entry of this organization's activity log. Who did what and when,
 * and what changed: before and after for an update, the stored data for a create or a delete. An entry of another
 * organization is a not-found page (the API answers 404).
 */
const { t, locale } = useI18n()
const route = useRoute()
const router = useRouter()
const now = useNow()
const slug = computed(() => String(route.params.org))
const uuid = computed(() => String(route.params.uuid ?? ''))

const entry = ref<ActivityEntry | null>(null)
const loading = ref(false)
const failed = ref<null | 404 | 0>(null)
const updatedAt = ref(Date.now())
let ctrl: AbortController | null = null

async function load(keep = true) {
  ctrl?.abort()
  const c = (ctrl = new AbortController())
  loading.value = true
  if (!keep) entry.value = null
  try {
    const res = await api(`/activity/${uuid.value}/view`, { signal: c.signal })
    if (c.signal.aborted) return
    entry.value = payload<ActivityEntry>(res)
    failed.value = null
    updatedAt.value = Date.now()
  } catch (e) {
    if (c.signal.aborted) return
    failed.value = e instanceof ApiError && e.status === 404 ? 404 : 0
  } finally {
    if (ctrl === c) loading.value = false
  }
}
watch(uuid, () => void load(false), { immediate: true })
onBeforeUnmount(() => ctrl?.abort())

const title = computed(() => (entry.value ? [entry.value.summary, entry.value.what].filter(Boolean).join(' ') : ''))
usePageTitle(() => title.value || null)

const crumbs = computed<Crumb[]>(() => [{ label: t('activity.details.breadcrumb'), to: orgPath(slug.value, '/activity') }, { label: title.value }])
const back = () => void router.push(orgPath(slug.value, '/activity'))
const who = computed(() => entry.value?.user?.name ?? t('activity.system'))
const hasChanges = computed(() => !!entry.value?.changes?.length)
const hasData = computed(() => !!entry.value && (!!entry.value.new_data || !!entry.value.old_data))
</script>

<template>
  <div v-if="failed !== null && !entry" class="mx-auto grid max-w-md place-items-center gap-2 py-16 text-center">
    <span class="grid h-12 w-12 place-items-center rounded-full bg-muted"><Icon name="FileX" :size="22" class="text-muted-foreground" /></span>
    <h2 class="text-lg font-semibold">{{ failed === 0 ? t('activity.details.failed') : t('activity.details.notFound') }}</h2>
    <p class="text-sm text-muted-foreground">{{ failed === 0 ? t('activity.loadFailed') : t('activity.details.notFoundHelp') }}</p>
    <Button class="mt-2" variant="outline" @click="back"><Icon name="ArrowLeft" :size="14" />{{ t('activity.details.all') }}</Button>
  </div>
  <div v-else-if="!entry" class="page-detail grid gap-4" role="status" :aria-label="t('activity.details.loading')">
    <Skeleton class="h-6 w-64" /><Skeleton class="h-11 w-96" /><Skeleton class="h-40 w-full" />
  </div>
  <div v-else class="page-detail grid grid-cols-[minmax(0,1fr)] gap-4" data-testid="activity-entry">
    <DetailsPanelHeader :breadcrumb="crumbs" :title="title" :icon="entry.icon" :updated-at="updatedAt" :refreshing="loading" @refresh="load(true)">
      <template #meta>
        <span class="inline-flex items-center gap-1"><Icon name="UserRound" :size="13" />{{ who }}</span>
        <span>·</span>
        <span :title="stamp(entry.created_at, locale)">{{ whenLabel(t, entry.created_at, now) }}</span>
        <span>·</span>
        <span class="inline-flex whitespace-nowrap rounded-full bg-muted px-2 py-0.5 text-[11px] font-medium">{{ entry.module_label }}</span>
        <span class="capitalize">{{ entry.action }}</span>
      </template>
    </DetailsPanelHeader>

    <Card v-if="entry.message" class="p-4 sm:p-5">
      <p class="flex items-center gap-1.5 text-xs text-muted-foreground"><Icon name="MessageSquare" :size="13" />{{ t('activity.details.message') }}</p>
      <p class="mt-1 break-words text-sm">{{ entry.message }}</p>
    </Card>

    <ChangesCard v-if="hasChanges" :changes="entry.changes" />
    <template v-else-if="hasData">
      <CodeBlock v-if="entry.new_data" :value="entry.new_data" :label="t('activity.details.newData')" :max-height="420" />
      <CodeBlock v-if="entry.old_data" :value="entry.old_data" :label="t('activity.details.oldData')" :max-height="420" />
    </template>
    <p v-else class="text-sm text-muted-foreground">{{ t('activity.details.noData') }}</p>
  </div>
</template>
