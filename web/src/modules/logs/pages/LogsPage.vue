<script setup lang="ts">
import { Icon } from '@/components/ui/icon'
import { Tabs } from '@/components/ui/tabs'
import { logsTabs } from '@/app/lib/logs'
import { collectLogsTabs } from '@/app/modules'
import { useAuthStore } from '@/app/stores/auth'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import ActivityTab from '@/modules/logs/pages/ActivityTab.vue'
import ArchivesTab from '@/modules/logs/pages/ArchivesTab.vue'
import ErrorsTab from '@/modules/logs/pages/ErrorsTab.vue'
import LiveTab from '@/modules/logs/pages/LiveTab.vue'
import RequestsTab from '@/modules/logs/pages/RequestsTab.vue'

/*
 * /:org/logs (not in the prototype): platform logs for the developer account, across every organization.
 * Errors (default), Requests, Activity, Live and Archives in ?tab=. Each list tab is the standard list with its own state in the
 * URL, which is cleared when the tab changes; Live tails the server log and is connected only while it is shown.
 */
const { t } = useI18n()
const route = useRoute()
const router = useRouter()

const auth = useAuthStore()
// the kit's tabs (Live only when the backend streams its log, Archives when it archives them), then a product's own.
const extra = collectLogsTabs().filter((x) => !x.permission || auth.can(x.permission))
const keys = computed<string[]>(() => [...logsTabs(), ...extra.map((x) => x.key)])
const tab = computed<string>({
  get: () => {
    const v = route.query.tab
    return typeof v === 'string' && keys.value.includes(v) ? v : 'errors'
  },
  set: (v) => void router.replace({ query: v === 'errors' ? {} : { tab: v } }),
})
const items = computed(() => [...logsTabs().map((value) => ({ value, label: t(`logs.tabs.${value}`) })), ...extra.map((x) => ({ value: x.key, label: t(x.label) }))])
const extraTab = computed(() => extra.find((x) => x.key === tab.value) ?? null)
</script>

<template>
  <div class="page-wide grid grid-cols-[minmax(0,1fr)] gap-4">
    <div class="flex items-center gap-3">
      <span class="grid h-11 w-11 shrink-0 place-items-center rounded-lg bg-primary/10 text-primary"><Icon name="History" :size="20" /></span>
      <div class="min-w-0">
        <h2 class="text-xl font-semibold tracking-tight sm:text-2xl">{{ t('logs.title') }}</h2>
        <p class="text-sm text-muted-foreground">{{ t('logs.subtitle') }}</p>
      </div>
    </div>
    <div class="max-w-full overflow-x-auto"><Tabs v-model="tab" :items="items" /></div>
    <ErrorsTab v-if="tab === 'errors'" />
    <RequestsTab v-else-if="tab === 'requests'" />
    <ActivityTab v-else-if="tab === 'activity'" />
    <LiveTab v-else-if="tab === 'live'" />
    <ArchivesTab v-else-if="tab === 'archives'" />
    <component :is="extraTab.component" v-else-if="extraTab" />
  </div>
</template>
