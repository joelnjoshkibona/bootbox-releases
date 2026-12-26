<script setup lang="ts">
import { intl } from '@/app/i18n'
import { CardGrid } from '@/components/app/card-grid'
import { ListFooter } from '@/components/app/list-footer'
import { ListToolbar, type SortOption } from '@/components/app/list-toolbar'
import { fmtSize, fromMediaRow, MediaThumb, type MediaItem } from '@/components/app/media'
import { AccessGate } from '@/components/app/module-page'
import { EmptyState } from '@/components/app/states'
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import { useListQuery } from '@/app/composables/useListQuery'
import { openModal } from '@/app/composables/useModal'
import { useAuthStore } from '@/app/stores/auth'
import { useOrgStore } from '@/app/stores/org'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import MediaPreviewDialog from '@/modules/media/pages/MediaPreviewDialog.vue'
import MediaUploadDialog from '@/modules/media/pages/MediaUploadDialog.vue'

/*
 * /:org/media (System > Content > Media): every file uploaded in the organization as a grid of thumbnail cards
 * (a media library is the one list that is cards, not rows: the thumbnail is the content).
 * GET /media/list (org-scoped) with search, type, uploaded by, size and the Uploaded / Name / Size sorts. Upload needs
 * Media.create; there is no delete in the UI (the prototype has none).
 */
const { t, locale } = useI18n()
const auth = useAuthStore()
const org = useOrgStore()

const sorts = computed<SortOption[]>(() => [
  { value: 'created_at', label: t('mediaPage.sorts.uploaded') },
  { value: 'original_name', label: t('mediaPage.sorts.name') },
  { value: 'size', label: t('mediaPage.sorts.size') },
])

interface Row {
  uuid: string
  original_name?: string
  mime_type?: string
  size?: number
  created_at?: string
  creator?: { name?: string } | null
}

const list = useListQuery<Row>('/media/list', {
  noun: 'files',
  sorts: sorts.value,
  defaultSort: 'created_at',
  defaultOrder: 'desc',
  perPage: 25,
})
const items = computed<MediaItem[]>(() => list.rows.value.map(fromMediaRow))
const canUpload = computed(() => auth.can('Media.create'))
/* the footer (rows shown, per page, pages) when the files need more than one page, or more than the smallest page size. */
const paged = computed(() => (list.meta.value.last_page ?? 1) > 1 || (list.meta.value.total ?? 0) > 10)

const fmtDay = (iso?: string) => {
  const d = iso ? new Date(iso) : null
  return d && !Number.isNaN(d.getTime()) ? d.toLocaleDateString(intl(locale.value), { day: 'numeric', month: 'short', year: 'numeric' }) : ''
}

const openUpload = () => openModal(MediaUploadDialog, {}, { onClose: () => list.load() })
const openPreview = (item: MediaItem) => openModal(MediaPreviewDialog, { item, date: fmtDay(item.at) })
</script>

<template>
  <AccessGate>
    <div class="page-wide grid grid-cols-[minmax(0,1fr)] gap-4">
      <div>
        <h2 class="text-xl font-semibold tracking-tight sm:text-2xl">{{ t('mediaPage.title') }}</h2>
        <p class="text-sm text-muted-foreground">{{ t('mediaPage.subtitle', { org: org.current?.name ?? '' }) }}</p>
      </div>
      <ListToolbar :list="list">
        <Button v-if="canUpload" size="sm" @click="openUpload"><Icon name="Upload" :size="15" />{{ t('mediaPage.upload') }}</Button>
      </ListToolbar>
      <div v-if="list.error.value" class="flex items-center gap-3 rounded-xl border border-destructive/40 bg-destructive/5 p-3 text-sm"><Icon name="CircleAlert" :size="16" class="text-destructive" /><span class="flex-1">{{ t('mediaPage.loadFailed') }}</span><Button size="sm" variant="outline" @click="list.load()">{{ t('mediaPage.retry') }}</Button></div>
      <CardGrid :rows="items" :loading="list.loading.value" :columns="5" :row-label="(m: MediaItem) => m.name" @open="openPreview">
        <template #card="{ row }">
          <MediaThumb :m="row" />
          <span class="min-w-0 px-0.5"><span class="block break-words text-sm font-medium">{{ row.name }}</span><span class="block break-words text-xs text-muted-foreground">{{ fmtSize(row.size) }} · {{ fmtDay(row.at) }}</span></span>
        </template>
        <template #empty><EmptyState variant="list" icon="FolderSearch" :title="t(list.search.value || list.activeCount.value ? 'mediaPage.noMatch' : 'mediaPage.none')" class="h-32 !p-0" /></template>
      </CardGrid>
      <ListFooter v-if="paged" :list="list" :loading="list.loading.value" />
    </div>
  </AccessGate>
</template>
