<script setup lang="ts">
import type { CoveredRows } from '@/app/lib/held'
import { Button } from '@/components/ui/button'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'

/**
 * The records of a request about many (a batch, a file to import): how many, the first ones, and on the request's page
 * (`load`: a page of them, from 1) all of them. They are decided together.
 */
const props = defineProps<{ rows: CoveredRows; load?: (page: number) => Promise<CoveredRows['first']>; card?: boolean }>()
const { t } = useI18n()
const more = ref<CoveredRows['first']>([])
const page = ref(0)
const busy = ref(false)
const failed = ref(false)
const shown = computed(() => (page.value ? more.value : props.rows.first))
const left = computed(() => props.rows.count - shown.value.length)

async function loadMore() {
  busy.value = true
  failed.value = false
  try {
    more.value = [...more.value, ...(await props.load!(page.value + 1))]
    page.value++
  } catch {
    failed.value = true
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <section :class="card ? 'kpi rounded-xl border bg-card p-4 shadow-sm' : 'rounded-lg border p-3'" data-testid="request-rows">
    <h3 class="text-sm font-semibold">{{ rows.file ? t('approvals.rows.fileTitle', { n: rows.count }, rows.count) : t('approvals.rows.title', { n: rows.count }, rows.count) }}</h3>
    <p class="text-xs text-muted-foreground">{{ t('approvals.rows.together') }}</p>
    <ul class="mt-2 divide-y text-sm">
      <li v-for="(r, i) in shown" :key="i" class="flex flex-wrap items-baseline justify-between gap-x-3 py-1.5"><span class="min-w-0 break-words font-medium">{{ r.label }}</span><span v-if="r.note" class="text-xs text-muted-foreground">{{ r.note }}</span></li>
    </ul>
    <p v-if="left > 0 && !load" class="mt-1 text-xs text-muted-foreground">{{ t('approvals.rows.andMore', { n: left }) }}</p>
    <Button v-if="left > 0 && load" variant="ghost" size="sm" class="-ml-2 mt-1" :disabled="busy" @click="loadMore">{{ page ? t('approvals.rows.more') : t('approvals.rows.all', { n: rows.count }) }}</Button>
    <p v-if="failed" class="text-xs text-destructive" role="alert">{{ t('approvals.rows.failed') }}</p>
    <div v-if="rows.left_out?.length" class="mt-2 text-xs text-muted-foreground" data-testid="rows-left-out">
      <p class="font-medium">{{ t('approvals.rows.leftOut', { n: rows.left_out.length }, rows.left_out.length) }}</p>
      <ul class="max-h-32 overflow-y-auto"><li v-for="(x, i) in rows.left_out" :key="i">{{ x.label }}: {{ x.reason }}</li></ul>
    </div>
    <p v-if="rows.asked_next" class="mt-2 text-xs text-muted-foreground">{{ t('approvals.rows.askedNext') }}</p>
  </section>
</template>
