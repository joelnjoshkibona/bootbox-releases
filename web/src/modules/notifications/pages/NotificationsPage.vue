<script setup lang="ts">
import { intl } from '@/app/i18n'
import { EmptyState, Skeleton } from '@/components/app/states'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Icon } from '@/components/ui/icon'
import { useAuthStore } from '@/app/stores/auth'
import { useNotificationsStore } from '@/app/stores/notifications'
import { useOrgStore } from '@/app/stores/org'
import { notificationsApi, rowHref, type NotificationRow } from '@/app/notifications'
import { useTabQuery } from '@/components/app/module-page'
import { Tabs } from '@/components/ui/tabs'
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import AnnouncementsTab from '@/modules/notifications/pages/AnnouncementsTab.vue'
import MySettingsTab from '@/modules/notifications/pages/MySettingsTab.vue'
import RulesTab from '@/modules/notifications/pages/RulesTab.vue'

/*
 * Notifications (prototype NotificationsPage), tabs in ?tab=: Inbox, what the platform told the signed-in user,
 * newest first, unread marked (opening one marks it read and goes where it points; Mark all read clears the bell);
 * My settings, how notifications reach me; Rules (Notifications.manage), which notifications this organization sends;
 * Announcements (the Announcements module, while it is on), one message to many users.
 */
const { t, locale } = useI18n()
const router = useRouter()
const orgs = useOrgStore()
const bell = useNotificationsStore()
const auth = useAuthStore()

const tabs = computed(() => [
  { value: 'inbox', label: t('notifications.tabs.inbox'), count: unread.value || undefined },
  { value: 'settings', label: t('notifications.tabs.settings') },
  ...(auth.can('Notifications.manage') ? [{ value: 'rules', label: t('notifications.tabs.rules') }] : []),
  ...(auth.feature('announcements') && auth.can('Announcements.list') ? [{ value: 'announcements', label: t('notifications.tabs.announcements') }] : []),
])
const tab = useTabQuery(() => tabs.value.map((x) => x.value))

const rows = ref<NotificationRow[] | null>(null)
const unread = ref(0)
const failed = ref(false)

async function load() {
  failed.value = false
  try {
    const r = await notificationsApi.mine(50) // the API gives at most 50 (MyNotificationsListService::MAX_LIMIT); more is a 422
    rows.value = r.items
    unread.value = r.unread
  } catch {
    failed.value = true
    rows.value = []
  }
}
onMounted(load)

const when = (iso: string | null) => (iso ? new Date(iso).toLocaleString(intl(locale.value), { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }) : '')
const slug = computed(() => orgs.current?.slug ?? '')

async function open(row: NotificationRow) {
  if (!row.read_at) {
    row.read_at = new Date().toISOString()
    unread.value = Math.max(0, unread.value - 1)
    void bell.markRead(row.uuid)
  }
  const href = rowHref(slug.value, row)
  if (href) await router.push(href)
}

async function markAll() {
  await notificationsApi.readAll()
  await load()
  void bell.load()
}
</script>

<template>
  <div class="page-narrow grid grid-cols-[minmax(0,1fr)] gap-4">
    <div class="flex flex-wrap items-end justify-between gap-3">
      <div>
        <h2 class="text-xl font-semibold tracking-tight sm:text-2xl">{{ t('notifications.title') }}</h2>
        <p class="text-sm text-muted-foreground">{{ t('notifications.subtitle') }}</p>
      </div>
      <Button v-if="tab === 'inbox'" variant="outline" size="sm" :disabled="!unread" @click="markAll"><Icon name="CheckCheck" :size="15" />{{ t('notifications.markAll') }}</Button>
    </div>
    <div class="-mx-1 overflow-x-auto px-1"><Tabs v-model="tab" :items="tabs" /></div>
    <MySettingsTab v-if="tab === 'settings'" />
    <RulesTab v-else-if="tab === 'rules'" />
    <AnnouncementsTab v-else-if="tab === 'announcements'" />
    <Transition v-else name="xfade" mode="out-in">
      <Skeleton v-if="rows === null" />
      <EmptyState v-else-if="!rows.length" icon="Bell" :title="failed ? t('notifications.failed') : t('notifications.empty.title')" :description="failed ? undefined : t('notifications.empty.hint')" />
      <Card v-else class="overflow-hidden">
        <ul class="divide-y" data-testid="notifications-list">
          <li v-for="row in rows" :key="row.uuid">
            <button type="button" class="flex w-full items-start gap-3 px-4 py-3 text-left hover:bg-accent/60" @click="open(row)">
              <span :class="['mt-1.5 h-2 w-2 shrink-0 rounded-full', row.read_at ? 'bg-transparent' : 'bg-primary']" :aria-label="row.read_at ? undefined : t('notifications.unread')" />
              <Icon v-if="row.icon" :name="row.icon" :size="16" class="mt-0.5 shrink-0 text-muted-foreground" data-testid="notification-icon" />
              <span class="min-w-0 flex-1">
                <span :class="['block truncate', row.read_at ? '' : 'font-semibold']">{{ row.title }}</span>
                <span v-if="row.body" class="line-clamp-2 block text-sm text-muted-foreground">{{ row.body }}</span>
              </span>
              <span class="shrink-0 text-xs text-muted-foreground tnum">{{ when(row.created_at) }}</span>
            </button>
          </li>
        </ul>
      </Card>
    </Transition>
  </div>
</template>
