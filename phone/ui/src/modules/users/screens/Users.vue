<script setup lang="ts">
import { useMainRoles } from '@/modules/users/pages/mainRoles'
import type { UserRow } from '@/modules/users/pages/types'
import { useOrgStore } from '@/app/stores/org'
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useMe } from '@/app/lib/session'
import { usePagedList } from '@/app/lib/usePagedList'
import Av from '@/components/ui/Av.vue'
import Empty from '@/components/ui/Empty.vue'
import Header from '@/components/ui/Header.vue'
import ListState from '@/components/ui/ListState.vue'
import LoadMore from '@/components/ui/LoadMore.vue'
import Pill from '@/components/ui/Pill.vue'
import RowsCard from '@/components/ui/RowsCard.vue'
import SystemFab from '@/components/ui/SystemFab.vue'
import InviteSheet from './InviteSheet.vue'
import { userLike, whenText } from './userBits'
import { declaredColumns } from '@/app/extensions'
import { modules } from '@/app/modules'
import { go } from '@/app/lib/nav'
import { Icon } from '@/components/ui/icon'

/*
 * Users (prototype Users): one card of the users who sign in to this organization, their email and when they were last active,
 * the main role on the right and Invited for someone who has not set a password yet; a user who waits for a new password
 * has that as their second line. Tap one to open their page (UserPage:
 * the main role, locations, activity, Remove from the organization); the round button invites someone (Users.create). Like the website there is
 * no deactivate: the website's Users page does not offer one either. A row's parts are columns by key (`contact`,
 * `seen` on the line; `role`, `invited` as pills), which other modules add to or hide (extendModule('Users', { list })).
 */
const { t } = useI18n()
const { roleOf } = useMainRoles()
const { can } = useMe()
const orgs = useOrgStore()

const L = usePagedList<UserRow>('/users/list', { sort: 'name', order: 'asc', perPage: 25 })
const isOwner = computed(() => orgs.current?.role === 'owner')
const inviting = ref(false)
const seen = (u: UserRow) => (u.last_active_at ? t('users.activeAgo', { when: whenText(u.last_active_at, t).toLowerCase() }) : '')
/* the row's columns by key: other modules add to them or hide them (extendModule('Users', { list })) */
const columns = computed(() =>
  declaredColumns<UserRow>(
    'Users',
    [
      { key: 'contact', place: 'line', text: (u) => u.email || u.phone },
      { key: 'seen', place: 'line', text: seen },
      { key: 'role', place: 'pill', text: (u) => roleOf(u) ?? t('users.panel.none') },
      { key: 'invited', place: 'pill', tone: 'warning', text: (u) => (u.two_factor === 'pending' ? t('users.invited') : '') },
    ],
    modules,
    can,
  ),
)
const line = (u: UserRow) => columns.value.filter((c) => c.place === 'line').map((c) => c.text(u)).filter((x) => x !== null && x !== undefined && x !== '').join(' · ')
const pills = (u: UserRow) => columns.value.filter((c) => c.place === 'pill').map((c) => ({ key: c.key, text: c.text(u), tone: c.key === 'role' ? (u.main_role?.key === 'owner' ? 'primary' : 'muted') : (c.tone ?? 'muted') })).filter((p) => p.text !== null && p.text !== undefined && p.text !== '')
onMounted(() => void L.load())
</script>

<template>
  <div class="relative flex min-h-0 flex-1 flex-col">
    <Header :title="t('users.title')" />
    <div v-if="!can('Users.list')" class="scroll min-h-0 flex-1 overflow-y-auto"><Empty icon="Lock" :title="t('phone.system.noAccess')" :text="t('phone.system.noAccessText')" /></div>
    <div v-else class="scroll min-h-0 flex-1 overflow-y-auto">
      <div class="p-3 pb-20">
        <ListState :loading="L.loading.value" :failed="L.failed.value" :empty="!L.rows.value.length" empty-icon="Users" :empty-title="t('users.empty')" :failed-text="t('users.loadFailed')" @retry="L.refresh">
          <RowsCard>
            <button v-for="u in L.rows.value" :key="u.uuid" type="button" class="press flex w-full items-center gap-3 px-3.5 py-2.5 text-left" :data-user="u.uuid" @click="go(`/users/${u.uuid}`)">
              <Av :c="userLike(u)" :size="36" />
              <span class="min-w-0 flex-1"><span class="block break-words text-sm font-medium">{{ u.name }}</span><span v-if="u.reset_link_sent_at" class="flex items-center gap-1 break-words text-xs font-medium text-warning" data-testid="user-row-reset"><Icon name="KeyRound" :size="12" class="shrink-0" />{{ t('phone.usersAndApprovals.resetLink.status') }}</span><span v-else class="block break-words text-xs text-muted-foreground">{{ line(u) }}</span></span>
              <span class="flex flex-col items-end gap-1"><Pill v-for="p in pills(u)" :key="p.key" :tone="p.tone" :data-column="p.key">{{ p.text }}</Pill></span>
              <Icon name="ChevronRight" :size="16" class="shrink-0 text-muted-foreground/60" />
            </button>
          </RowsCard>
          <div class="mt-3"><LoadMore :show="L.hasMore()" :loading="L.loadingMore.value" @more="L.more" /></div>
        </ListState>
      </div>
    </div>
    <SystemFab v-if="can('Users.create')" icon="UserPlus" :label="t('phone.users.inviteFab')" @click="inviting = true" />
    <InviteSheet :open="inviting" :is-owner="isOwner" @close="inviting = false" @invited="L.refresh" />
  </div>
</template>
