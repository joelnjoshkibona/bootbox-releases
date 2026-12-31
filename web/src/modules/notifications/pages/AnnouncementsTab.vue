<script setup lang="ts">
import { intl } from '@/app/i18n'
import { ApiError } from '@/app/lib/api'
import { useAuthStore } from '@/app/stores/auth'
import { EmptyState, Skeleton } from '@/components/app/states'
import { toast } from '@/components/app/toast'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Icon } from '@/components/ui/icon'
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { announcementsApi, type Announcement, type RoleOption } from '@/modules/notifications/pages/notificationsAdmin'
import SendAnnouncementDialog from '@/modules/notifications/pages/SendAnnouncementDialog.vue'
import { NotSavedYet } from '@/app/lib/held'

/*
 * Notifications > Announcements (prototype NotificationsPage, tab announcements; the Announcements module, shown only
 * while it is on): what was sent or is scheduled, to whom, by which channels and by whom; Send an announcement
 * (Announcements.send).
 */
const { t, locale } = useI18n()
const auth = useAuthStore()
const rows = ref<Announcement[] | null>(null)
const roles = ref<RoleOption[]>([])
const failed = ref(false)
const open = ref(false)

async function load() {
  failed.value = false
  try {
    const [a, r] = await Promise.all([announcementsApi.list(), announcementsApi.roles().catch(() => [])])
    rows.value = a
    roles.value = r
  } catch {
    failed.value = true
    rows.value = []
  }
}
onMounted(load)

const roleName = (id: number) => roles.value.find((r) => r.id === id)?.name
const to = (a: Announcement) => {
  const ids = a.recipients.filter((r) => r.type === 'role').map((r) => r.id)
  const users = a.recipients.filter((r) => r.type === 'user').length
  if (roles.value.length && ids.length >= roles.value.length && roles.value.every((r) => ids.includes(r.id))) return t('notifications.announce.everyone')
  return [...ids.map((id) => roleName(id) ?? t('notifications.announce.aRole')), ...(users ? [t('notifications.announce.users', { n: users }, users)] : [])].join(', ')
}
const channels = (a: Announcement) => (a.channels ?? []).map((c) => t(`notifications.channels.${c === 'inapp' ? 'in_app' : c}`)).join(', ')
const when = (iso: string | null) => (iso ? new Date(iso).toLocaleString(intl(locale.value), { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }) : '')
const status = (a: Announcement): 'success' | 'secondary' | 'outline' => (a.status === 'sent' ? 'success' : a.status === 'scheduled' || a.status === 'running' ? 'secondary' : 'outline')
const canSend = computed(() => auth.can('Announcements.send'))

const sending = ref('')
async function sendDraft(a: Announcement) {
  if (sending.value) return
  sending.value = a.uuid
  try {
    await announcementsApi.sendDraft(a.uuid)
    sent(false, to(a))
  } catch (e) {
    if (!(e instanceof NotSavedYet)) toast(e instanceof ApiError && e.message ? e.message : t('notifications.failed'), { tone: 'danger', icon: 'CircleAlert' })
  } finally {
    sending.value = ''
  }
}

function sent(scheduled: boolean, reach: string) {
  toast(scheduled ? t('notifications.announce.scheduled') : t('notifications.announce.sent'), reach, 'Megaphone')
  void load()
}
</script>

<template>
  <div class="grid gap-3" data-testid="announcements">
    <div class="flex flex-wrap items-center justify-between gap-2">
      <p class="text-sm text-muted-foreground">{{ t('notifications.announce.intro') }}</p>
      <Button v-if="canSend" size="sm" @click="open = true"><Icon name="Megaphone" :size="15" />{{ t('notifications.announce.title') }}</Button>
    </div>
    <Skeleton v-if="rows === null" />
    <div v-else-if="failed" class="grid justify-items-center gap-2 rounded-xl border border-dashed p-8 text-center" role="alert">
      <p class="flex items-center gap-2 text-sm text-destructive"><Icon name="CircleAlert" :size="15" />{{ t('notifications.announce.failed') }}</p>
      <Button variant="outline" size="sm" @click="load">{{ t('notifications.retry') }}</Button>
    </div>
    <EmptyState v-else-if="!rows.length" icon="Megaphone" :title="t('notifications.announce.empty')" :description="canSend ? t('notifications.announce.emptyHint') : undefined" />
    <Card v-else class="overflow-hidden">
      <ul class="divide-y">
        <li v-for="a in rows" :key="a.uuid" class="flex flex-wrap items-start gap-3 px-4 py-3">
          <span class="grid h-9 w-9 shrink-0 place-items-center rounded-lg bg-primary/10 text-primary"><Icon name="Megaphone" :size="16" /></span>
          <span class="min-w-0 flex-1">
            <span class="block text-sm font-medium">{{ a.title }}</span>
            <span class="block text-xs text-muted-foreground">{{ t('notifications.announce.line', { to: to(a), channels: channels(a), by: a.creator?.name ?? t('notifications.announce.someone') }) }}</span>
          </span>
          <span class="grid justify-items-end gap-0.5 text-right">
            <Badge :variant="status(a)">{{ t(`notifications.announce.status.${a.status}`, a.status) }}</Badge>
            <span class="text-xs text-muted-foreground tnum">{{ when(a.status === 'scheduled' ? a.scheduled_at : (a.sent_at ?? a.created_at)) }}</span>
            <Button v-if="a.status === 'draft' && canSend" size="sm" variant="outline" :disabled="!!sending" @click="sendDraft(a)">{{ t('notifications.announce.send') }}</Button>
          </span>
        </li>
      </ul>
    </Card>
    <SendAnnouncementDialog v-model:open="open" @sent="sent" />
  </div>
</template>
