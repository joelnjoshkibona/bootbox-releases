<script setup lang="ts">
import { byArea, fetchHelpList, type HelpSummary } from '@/components/app/help'
import { Skeleton } from '@/components/app/states'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Icon } from '@/components/ui/icon'
import { Input } from '@/components/ui/input'
import { usePageTitle } from '@/app/composables/usePageTitle'
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { useHelpNav } from './useHelpNav'

/*
 * /:org/help: Help and guides. A search (?q= in the address) and the articles grouped by area, each row opening
 * its article. The articles come from docs/help (built by tools/help/build.js), in the user's language.
 */
const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const { lang, openArticle } = useHelpNav()
usePageTitle(() => t('help.title'))

const q = ref(String(route.query.q ?? ''))
const list = ref<HelpSummary[] | null>(null)
const failed = ref(false)
let ctrl: AbortController | null = null
let timer: ReturnType<typeof setTimeout> | undefined

async function load() {
  ctrl?.abort()
  const c = (ctrl = new AbortController())
  failed.value = false
  try {
    const rows = await fetchHelpList(lang.value, { q: q.value, signal: c.signal })
    if (!c.signal.aborted) list.value = rows
  } catch {
    if (!c.signal.aborted) failed.value = true
  }
}
watch(lang, () => void load(), { immediate: true })
watch(q, (v) => {
  clearTimeout(timer)
  timer = setTimeout(() => {
    void router.replace({ query: { ...route.query, q: v.trim() || undefined } })
    void load()
  }, 250)
})
onBeforeUnmount(() => {
  ctrl?.abort()
  clearTimeout(timer)
})
/** Opens a guide. A search still waiting is dropped: its address would take the page back from the guide as it opens. */
function open(id: string) {
  clearTimeout(timer)
  openArticle(id)
}
const groups = computed(() => byArea(list.value ?? []))
</script>

<template>
  <div class="page-narrow grid grid-cols-[minmax(0,1fr)] gap-4" data-testid="help-page">
    <div>
      <h2 class="text-xl font-semibold tracking-tight sm:text-2xl">{{ t('help.title') }}</h2>
      <p class="text-sm text-muted-foreground">{{ t('help.intro') }}</p>
    </div>
    <div class="relative">
      <Icon name="Search" :size="16" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-muted-foreground" />
      <Input v-model="q" type="search" class="pl-9" :placeholder="t('help.searchPlaceholder')" :aria-label="t('help.searchAria')" />
    </div>
    <div v-if="failed" class="grid justify-items-start gap-2 rounded-xl border p-4 text-sm" role="alert">
      <p class="flex items-center gap-2 text-destructive"><Icon name="CircleAlert" :size="15" />{{ t('help.loadFailed') }}</p>
      <Button variant="outline" size="sm" @click="load"><Icon name="RotateCw" :size="13" />{{ t('help.retry') }}</Button>
    </div>
    <div v-else-if="list === null" class="grid gap-3" role="status" :aria-label="t('help.loading')"><Skeleton class="h-32 w-full" /><Skeleton class="h-32 w-full" /></div>
    <p v-else-if="!list.length" class="rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground">{{ q.trim() ? t('help.noMatch', { q: q.trim() }) : t('help.none') }}</p>
    <Card v-for="g in groups" :key="g.area" class="overflow-hidden">
      <div class="border-b px-4 py-2.5 text-xs font-semibold uppercase tracking-wide text-muted-foreground">{{ g.area }}</div>
      <ul class="divide-y">
        <li v-for="a in g.items" :key="a.id">
          <button type="button" class="flex w-full items-start gap-3 px-4 py-3 text-left hover:bg-accent/60" :data-help-row="a.id" @click="open(a.id)">
            <span class="mt-0.5 grid h-8 w-8 shrink-0 place-items-center rounded-lg bg-primary/10 text-primary"><Icon name="BookOpen" :size="15" /></span>
            <span class="min-w-0 flex-1"><span class="block font-medium">{{ a.title }}</span><span class="line-clamp-2 block max-w-[70ch] text-sm text-muted-foreground">{{ a.summary }}</span></span>
            <Icon name="ChevronRight" :size="16" class="mt-2 shrink-0 text-muted-foreground" />
          </button>
        </li>
      </ul>
    </Card>
  </div>
</template>
