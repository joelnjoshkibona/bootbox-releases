<script setup lang="ts">
import { Card } from '@/components/ui/card'
import { Icon } from '@/components/ui/icon'
import { api } from '@/app/lib/api'
import { orgPath } from '@/app/lib/menus'
import { payload } from '@/app/lib/payload'
import { useAuthStore } from '@/app/stores/auth'
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import type { InboxExtra, RequestRow } from '@/modules/approvals/pages/approvals'

/*
 * Home › Waiting for you (prototype WaitingForYou): the requests waiting for the signed-in user's decision,
 * two columns from 640px, oldest first. Each shows the record's label over its reason (or the workflow's name) and
 * opens the record when the API gives its `subject.path`, else the request. Hidden when nothing waits.
 */
const { t } = useI18n()
const auth = useAuthStore()
const route = useRoute()
const router = useRouter()
const rows = ref<RequestRow[]>([])
const total = ref(0)
onMounted(async () => {
  if (!auth.can('Requests.list')) return
  try {
    const res = payload<{ data: RequestRow[] } & InboxExtra>(await api('/requests/list', { query: { params: { page: 1, per_page: 20, sort: 'created_at', order: 'desc', scope: 'waiting' } } }))
    rows.value = res.data
    total.value = res.counts?.waiting ?? res.data.length
  } catch {
    rows.value = []
  }
})
const QUOTED: string[] = []
const ORDER: string[] = []
const rank = (k: string) => (ORDER.includes(k) ? ORDER.indexOf(k) : ORDER.length)
type Item = { key: string; kind: string; at: string; label: string; icon: string; sub: string; to: string; aria: string }
const items = computed<Item[]>(() =>
  [
    ...rows.value.map((r) => {
      const record = r.subject.path
      const label = r.subject.label
      const icon = r.type.icon
      const sub = r.note ? (record && QUOTED.includes(r.subject.kind) ? `"${r.note}"` : r.note) : r.type.name
      return { key: r.uuid, kind: r.subject.kind, at: r.created_at, label, icon, sub, to: record ? `/${record}` : `/approvals/${r.uuid}`, aria: t('requests.waiting.open', { no: r.number }) }
    }),
  ].sort((a, b) => rank(a.kind) - rank(b.kind) || (a.at < b.at ? -1 : a.at > b.at ? 1 : 0)),
)
const open = (to: string) => void router.push(orgPath(String(route.params.org), to))
</script>

<template>
  <Card v-if="items.length" class="kpi border-warning/40">
    <div class="p-4">
      <div class="flex items-center gap-2"><Icon name="Stamp" :size="16" class="text-warning" /><h3 class="text-sm font-semibold">{{ t('requests.waiting.title') }}</h3><span class="rounded-full bg-warning/15 px-2 text-xs font-medium text-warning tnum">{{ total }}</span></div>
      <ul class="mt-2 grid grid-cols-[minmax(0,1fr)] gap-1 sm:grid-cols-[repeat(2,minmax(0,1fr))]">
        <li v-for="{ key, label, icon, sub, to, aria } in items" :key="key" class="min-w-0">
          <button type="button" class="flex w-full items-center gap-2.5 rounded-lg p-2 text-left hover:bg-muted/50" :aria-label="aria" @click="open(to)">
            <span class="grid h-8 w-8 shrink-0 place-items-center rounded-md bg-warning/15 text-warning"><Icon :name="icon" :size="15" /></span>
            <span class="min-w-0 flex-1"><span class="block truncate text-sm font-medium">{{ label }}</span><span class="block truncate text-xs text-muted-foreground">{{ sub }}</span></span>
            <Icon name="ChevronRight" :size="15" class="text-muted-foreground" />
          </button>
        </li>
      </ul>
    </div>
  </Card>
</template>
