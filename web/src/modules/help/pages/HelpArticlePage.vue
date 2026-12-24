<script setup lang="ts">
import { fetchHelpArticle, fetchHelpList, HelpArticle, type HelpArticleData, type HelpSummary } from '@/components/app/help'
import { Skeleton } from '@/components/app/states'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Icon } from '@/components/ui/icon'
import { usePageTitle } from '@/app/composables/usePageTitle'
import { ApiError } from '@/app/lib/api'
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'
import { useHelpNav } from './useHelpNav'

/* /:org/help/:id: one article, with Back to Help and guides and its "See also". */
const { t } = useI18n()
const route = useRoute()
const { lang, helpPath, openArticle, openAll } = useHelpNav()
const id = computed(() => String(route.params.id ?? ''))

const article = ref<HelpArticleData | null>(null)
const titles = ref<HelpSummary[]>([])
const failed = ref<null | 404 | 0>(null)
let ctrl: AbortController | null = null

async function load() {
  ctrl?.abort()
  const c = (ctrl = new AbortController())
  failed.value = null
  try {
    const [a, list] = await Promise.all([fetchHelpArticle(id.value, lang.value, c.signal), titles.value.length ? Promise.resolve(titles.value) : fetchHelpList(lang.value, { signal: c.signal })])
    if (c.signal.aborted) return
    article.value = a
    titles.value = list
  } catch (e) {
    if (c.signal.aborted) return
    article.value = null
    failed.value = e instanceof ApiError && e.status === 404 ? 404 : 0
  }
}
watch([id, lang], () => void load(), { immediate: true })
onBeforeUnmount(() => ctrl?.abort())
usePageTitle(() => article.value?.title ?? t('help.title'))

const related = computed(() => (article.value?.related ?? []).map((r) => titles.value.find((x) => x.id === r)).filter((x): x is HelpSummary => !!x).map((x) => ({ id: x.id, title: x.title })))
</script>

<template>
  <div class="page-narrow grid grid-cols-[minmax(0,1fr)] gap-4">
    <nav class="flex min-w-0 items-center gap-2 text-sm" :aria-label="t('help.breadcrumb')">
      <Button variant="outline" size="sm" @click="openAll"><Icon name="ArrowLeft" :size="14" />{{ t('help.back') }}</Button>
      <button type="button" class="hidden min-h-8 shrink-0 items-center px-1 text-muted-foreground hover:text-foreground sm:inline-flex" @click="openAll">{{ t('help.title') }}</button>
      <template v-if="article"><Icon name="ChevronRight" :size="14" class="hidden shrink-0 text-muted-foreground sm:block" /><span class="truncate font-medium">{{ article.title }}</span></template>
    </nav>
    <div v-if="failed !== null" class="mx-auto grid max-w-md place-items-center gap-2 py-16 text-center">
      <span class="grid h-12 w-12 place-items-center rounded-full bg-muted"><Icon name="FileX" :size="22" class="text-muted-foreground" /></span>
      <h2 class="text-lg font-semibold">{{ failed === 404 ? t('help.notFound') : t('help.loadFailed') }}</h2>
      <Button v-if="failed === 0" class="mt-2" variant="outline" @click="load"><Icon name="RotateCw" :size="14" />{{ t('help.retry') }}</Button>
    </div>
    <div v-else-if="!article" class="grid gap-3" role="status" :aria-label="t('help.loading')"><Skeleton class="h-6 w-64" /><Skeleton class="h-64 w-full" /></div>
    <Card v-else><HelpArticle :article="article" :related="related" :help-path="helpPath" @open="openArticle" /></Card>
  </div>
</template>
