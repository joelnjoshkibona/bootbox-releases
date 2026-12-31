<script setup lang="ts">
import { toast } from '@/components/app/toast'
import { Icon } from '@/components/ui/icon'
import { notificationsApi, rowHref, type NotificationRow } from '@/modules/notifications/api'
import { useNotificationsStore } from '@/app/stores/notifications'
import { useOrgStore } from '@/app/stores/org'
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import Header from '@/components/ui/Header.vue'
import ListState from '@/components/ui/ListState.vue'
import Seg from '@/components/ui/Seg.vue'
import { whenText } from '@/modules/home/screens/when'
import { NotSavedYet } from '@/app/lib/held'

/*
 * Notifications: what the platform told this user, newest first, Unread or All, with Read all in the header.
 * Tapping one marks it read and opens where it points. The bell's count is the shell's store, kept in step.
 */
const { t } = useI18n()
const router = useRouter()
const orgs = useOrgStore()
const bell = useNotificationsStore()

const rows = ref<NotificationRow[]>([])
const unread = ref(0)
const loading = ref(true)
const failed = ref(false)
const tab = ref<'unread' | 'all'>('unread')
const tabs = computed(() => [
  { id: 'unread', label: t('notifications.unread'), count: unread.value || undefined },
  { id: 'all', label: t('phone.alerts.all') },
])
const shown = computed(() => (tab.value === 'unread' ? rows.value.filter((n) => !n.read_at) : rows.value))

async function load() {
  loading.value = true
  failed.value = false
  try {
    const r = await notificationsApi.mine(50) // the most the API gives (MyNotificationsListService::MAX_LIMIT)
    rows.value = r.items
    unread.value = r.unread
  } catch {
    failed.value = true
  } finally {
    loading.value = false
  }
}
onMounted(load)

async function open(n: NotificationRow) {
  if (!n.read_at) {
    n.read_at = new Date().toISOString()
    unread.value = Math.max(0, unread.value - 1)
    await bell.markRead(n.uuid)
  }
  const href = rowHref(orgs.slug ?? '', n)
  if (href) void router.push(href)
}

const reading = ref(false)
async function readAll() {
  reading.value = true
  try {
    await notificationsApi.readAll()
    toast(t('notifications.nothingUnread'), '', 'CheckCheck')
    void bell.load().catch(() => undefined)
    await load()
  } catch (e) {
    if (!(e instanceof NotSavedYet)) toast(t('notifications.failed'), { tone: 'danger', icon: 'CircleAlert' })
  } finally {
    reading.value = false
  }
}
</script>

<template>
  <div class="flex min-h-0 flex-1 flex-col">
    <Header :title="t('phone.tabs.alerts')">
      <template #right><button v-if="unread" type="button" class="press mr-1 h-8 rounded-lg px-3 text-sm font-semibold text-primary" :disabled="reading" @click="readAll">{{ t('phone.alerts.readAll') }}</button></template>
    </Header>
    <div class="scroll min-h-0 flex-1 overflow-y-auto">
      <div class="sticky top-0 z-10 border-b bg-background px-3 py-2.5"><Seg :model-value="tab" :tabs="tabs" @update:model-value="(id: string) => (tab = id as 'unread' | 'all')" /></div>
      <div class="space-y-2 p-3 pb-6">
        <ListState :loading="loading" :failed="failed" :empty="!shown.length" empty-icon="BellOff" :empty-title="tab === 'unread' ? t('phone.alerts.caughtUp') : t('phone.alerts.none')" :empty-text="t('phone.alerts.emptyText')" :skeletons="4" skeleton-height="h-[72px]" @retry="load">
          <button v-for="n in shown" :key="n.uuid" type="button" class="press rise flex w-full items-start gap-3 rounded-xl border bg-card p-4 text-left" :data-testid="`notification-${n.uuid}`" @click="open(n)">
            <span class="grid h-9 w-9 shrink-0 place-items-center rounded-md bg-primary/10 text-primary"><Icon name="Bell" :size="19" /></span>
            <span class="min-w-0 flex-1">
              <span class="flex items-start gap-2"><span :class="['min-w-0 flex-1 break-words text-sm leading-snug', n.read_at ? 'font-medium' : 'font-bold']">{{ n.title }}</span><span v-if="!n.read_at" class="mt-1.5 h-2.5 w-2.5 shrink-0 rounded-full bg-primary" :aria-label="t('notifications.unread')"></span></span>
              <span v-if="n.body" class="mt-0.5 block break-words text-sm text-muted-foreground">{{ n.body }}</span>
              <span class="mt-1 block text-xs text-muted-foreground/80">{{ whenText(t, n.created_at ?? '') }}</span>
            </span>
          </button>
        </ListState>
      </div>
    </div>
  </div>
</template>
