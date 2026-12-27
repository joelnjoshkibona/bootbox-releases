<script setup lang="ts">
import { useMainRoles, usersClient } from '@/modules/users/pages/client'
import { backend } from '@/app/backend'
import { Avatar } from '@/components/app/avatar'
import { declaredSorts, ListCard, ListRows, ListShare, measureMeta, RowActions, useBatch, useDeclaredList, type ListColumn } from '@/components/app/list-card'
import type { DeclaredRowAction } from '@/app/extensions'
import { AccessGate } from '@/components/app/module-page'
import { RecordLink } from '@/components/app/record-link'
import { closeCurtain, openCurtain } from '@/components/app/curtain'
import { toast } from '@/components/app/toast'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { DropdownMenu, type MenuItem } from '@/components/ui/dropdown-menu'
import { Icon } from '@/components/ui/icon'
import { Select } from '@/components/ui/select'
import { openModal } from '@/app/composables/useModal'
import { useListQuery } from '@/app/composables/useListQuery'
import { NotSavedYet } from '@/app/lib/held'
import { orgPath } from '@/app/lib/menus'
import { whenParts } from '@/app/lib/relativeTime'
import { useAuthStore } from '@/app/stores/auth'
import { useOrgStore } from '@/app/stores/org'
import { useViewAsStore } from '@/app/stores/viewAs'
import { computed, onMounted, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import InviteUserDialog from '@/modules/users/pages/InviteUserDialog.vue'
import type { UserRow } from '@/modules/users/pages/types'

/*
 * Users (prototype UsersPage): one ListCard whose rows (priority columns; a row opens the user's record page) carry the user, main role, primary location, two-step status, last activity and
 * sign-in IDs, plus direct grants. Buttons check the permission of
 * the endpoint they call: Invite = Users.create, role select = Users.manageRoles, View as = Users.impersonate.
 * batch mode resends the invitation to the ticked users who have not joined yet (Users.bulkAction and
 * Users.resendInvitation); the server skips anyone who already joined, and says so.
 * Other modules add, hide or reorder its columns, sorts and row actions by key (extendModule('Users', { list })).
 */
const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const orgs = useOrgStore()
const viewAs = useViewAsStore()
const slug = computed(() => String(route.params.org))

const list = useListQuery<UserRow>('/users/list', {
  noun: t('users.noun'),
  ...declaredSorts('Users', {
    sorts: [
      { value: 'name', label: t('users.sorts.name') },
      { value: 'main_role', label: t('users.sorts.mainRole') },
      { value: 'last_logged_in_at', label: t('users.sorts.lastActive') },
    ],
    defaultSort: 'name',
  }, t),
  perPage: 25,
  fetcher: (_endpoint, query, signal) => usersClient().list(query, signal),
})

/* batch mode, on the kit's own API only (a backend adapter's Users have no bulk endpoint) */
const batch = useBatch(list, {
  endpoint: '/users',
  noun: t('users.noun'),
  usable: () => !auth.viewAs && !backend().modules?.Users,
  actions: [{ key: 'reinvite', label: t('users.batch.reinvite'), icon: 'Send', allowed: () => auth.feature('invitations') && auth.can('Users.bulkAction') && auth.can('Users.resendInvitation') }],
  openRun: (uuid) => void router.push(orgPath(slug.value, `/reports/runs/${uuid}`)),
})

const canInvite = computed(() => auth.can('Users.create'))
const canManageRoles = computed(() => auth.can('Users.manageRoles'))
const canViewAs = computed(() => backend().capabilities.viewAs && auth.feature('view_as') && auth.can('Users.impersonate'))

const { roles, label: roleLabel } = useMainRoles()
const roleOptions = computed(() => roles.value.map((r) => ({ value: r.key, label: r.label })))
const roleMenu = (u: UserRow): MenuItem[] => roles.value.map((r) => ({ id: r.key, label: r.label, checked: r.key === roleOf(u) }))
/** two-step status only where the backend has two-step verification. */
const twoFactor = backend().capabilities.twoFactor
/** Roles picked but not yet confirmed by the server (shown at once, reverted on error). */
const pendingRole = reactive<Record<string, string>>({})
const roleOf = (u: UserRow): string => pendingRole[u.uuid] ?? u.main_role?.key ?? ''

async function changeRole(u: UserRow, value: string | number) {
  const next = String(value)
  if (next === roleOf(u)) return
  pendingRole[u.uuid] = next
  try {
    await usersClient().setMainRole(u.uuid, next)
    toast(t('users.roleSaved'), t('users.roleSavedBody', { name: u.name, role: roleLabel(next) }), 'ShieldCheck')
    delete pendingRole[u.uuid]
    list.refresh()
  } catch (e) {
    delete pendingRole[u.uuid]
    if (e instanceof NotSavedYet) return // it waits for approval: the role stays as it is
    toast(t('users.roleFailed'), { tone: 'danger', icon: 'CircleAlert' })
  }
}

const when = (u: UserRow) => {
  const p = whenParts(u.last_active_at!)
  if (p.key === 'justNow') return t('users.now')
  return t(`dashboard.when.${p.key}`, 'n' in p ? { n: p.n } : {})
}
const canViewAsRow = (u: UserRow) => canViewAs.value && u.uuid !== auth.user?.uuid && (!twoFactor || u.two_factor !== 'pending')

/* The role is a select, whose text can't wrap: its column is as wide as the longest role from the start (its padding and
 * arrow are 52px), so other columns fold before a role's name is cut. Measured again once the web fonts are in. */
const fontsIn = ref(0)
onMounted(() => void document.fonts?.ready.then(() => fontsIn.value++))
const roleWidth = computed(() => {
  void fontsIn.value
  return Math.max(130, ...roles.value.map((r) => Math.ceil(measureMeta(r.label)) + 52))
})

/* Priority columns (prototype `cols`): the user is the identity, the main role folds right as the status, the two-step
 * state and Waiting for a new password fold to title badges, the rest into the meta line. */
const activeText = (u: UserRow) => (u.last_active_at ? t('users.activeAgo', { when: when(u).toLowerCase() }) : '')
const columns = computed<ListColumn<UserRow>[]>(() => ([
  { key: 'name', label: t('users.columns.user'), identity: true, priority: 1, min: 220, sort: 'name', text: (u) => u.name },
  { key: 'ids', label: t('users.columns.signIn'), priority: 6, min: 150, fold: 'meta', text: (u) => [u.sign_in_ids.username, u.sign_in_ids.phone].filter(Boolean).join(' · ') || t('users.emailOnly') },
  { key: 'twofa', label: t('users.columns.twoStep'), priority: 4, min: 90, fold: 'badge', text: (u) => t(`users.twoStepBadge.${u.two_factor}`), variant: (u) => (u.two_factor === 'on' ? 'secondary' : u.two_factor === 'pending' ? 'outline' : 'warning') },
  { key: 'loc', label: t('users.columns.primaryLocation'), priority: 3, min: 160, fold: 'meta', foldSlot: true, text: (u) => u.primary_location?.name ?? '' },
  { key: 'active', label: t('users.columns.lastActive'), priority: 5, min: 120, fold: 'meta', sort: 'last_logged_in_at', text: activeText },
  // a user who waits for a new password: a badge by the name
  { key: 'reset', label: t('users.columns.status'), priority: 7, min: 220, fold: 'badge', foldSlot: true, text: (u) => (u.reset_link_sent_at ? t('users.resetLink.waiting') : '') },
  { key: 'role', label: t('users.columns.mainRole'), status: true, priority: 2, min: roleWidth.value, sort: 'main_role', text: (u) => roleLabel(roleOf(u)), variant: () => 'secondary' },
] satisfies ListColumn<UserRow>[]).filter((c) => twoFactor || c.key !== 'twofa'))
/* the list's own row action, by key, beside the ones other modules add */
const viewAsAction: DeclaredRowAction<UserRow> = { key: 'viewAs', label: 'users.viewAs', named: 'users.viewAsLabel', icon: 'Eye', shown: (u) => canViewAsRow(u), run: (u) => startViewAs(u) }
const declared = useDeclaredList<UserRow>('Users', () => ({ columns: columns.value, actions: [viewAsAction] }))
const openUser = (u: UserRow) => void router.push(orgPath(slug.value, `/users/${u.uuid}`))

function invite() {
  openModal(InviteUserDialog, { isOwner: orgs.current?.role === 'owner', onInvited: () => list.refresh() })
}

async function startViewAs(u: UserRow) {
  await closeCurtain()
  try {
    const current = await viewAs.start({ mode: 'user', user_uuid: u.uuid }, route.fullPath)
    // View as opens on the Dashboard.
    await router.push(orgPath(slug.value, '/'))
    toast(t('viewAs.viewing', { name: current.name }), t('viewAs.toast.viewingBody'), 'Eye')
  } catch {
    toast(t('users.viewAsFailed'), { tone: 'danger', icon: 'CircleAlert' })
  } finally {
    void openCurtain()
  }
}
</script>

<template>
  <AccessGate>
    <div class="page-wide grid grid-cols-[minmax(0,1fr)] gap-4">
      <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h2 class="text-xl font-semibold tracking-tight">{{ t('users.title') }}</h2>
          <p class="text-sm text-muted-foreground">{{ t('users.subtitle', { org: orgs.current?.name ?? slug }) }}</p>
        </div>
      </div>
      <p v-if="list.error.value && !list.rows.value.length" class="grid h-32 place-items-center rounded-xl border border-dashed text-sm text-muted-foreground" role="alert">{{ t('users.loadFailed') }}</p>
      <ListCard v-else :list="list">
        <template #actions><ListShare :import-of="{ module: 'Users', noun: t('users.title') }" /><Button v-if="canInvite" size="sm" @click="invite"><Icon name="UserPlus" :size="15" />{{ t('users.invite') }}</Button></template>
        <ListRows :list="list" :rows="list.rows.value" :columns="declared.columns" :row-key="(u) => u.uuid" :base-meta="(u) => u.email || u.phone || ''" :empty="t('users.empty')" @open="openUser">
          <template #icon="{ row }"><Avatar :name="row.name" size="lg" /></template>
          <template #cell-ids="{ row }">
            <div class="text-xs text-muted-foreground">
              <p v-if="row.sign_in_ids.username" class="flex items-center gap-1"><Icon name="User" :size="11" />{{ row.sign_in_ids.username }}</p>
              <p v-if="row.sign_in_ids.phone" class="tnum flex items-center gap-1"><Icon name="Phone" :size="11" />{{ row.sign_in_ids.phone }}</p>
              <p v-if="!row.sign_in_ids.username && !row.sign_in_ids.phone">{{ t('users.emailOnly') }}</p>
            </div>
          </template>
          <template #cell-twofa="{ row }">
            <Badge v-if="row.two_factor === 'on'" variant="secondary"><Icon name="ShieldCheck" :size="11" />{{ t('users.twoStep.on') }}</Badge>
            <Badge v-else-if="row.two_factor === 'pending'" variant="outline">{{ t('users.twoStep.pending') }}</Badge>
            <Badge v-else variant="warning"><Icon name="ShieldAlert" :size="11" />{{ t('users.twoStep.off') }}</Badge>
          </template>
          <template #cell-reset="{ row }"><Badge v-if="row.reset_link_sent_at" variant="warning" data-testid="user-row-reset"><Icon name="KeyRound" :size="11" />{{ t('users.resetLink.waiting') }}</Badge></template>
          <template #cell-loc="{ row }">
            <RecordLink v-if="row.primary_location" module="Locations" :value="{ id: row.primary_location.uuid, label: row.primary_location.name }" :to="orgPath(slug, `/locations/${row.primary_location.uuid}`)" />
            <span v-else class="text-muted-foreground">–</span>
          </template>
          <template #cell-active="{ row }">
            <span class="text-muted-foreground">{{ when(row) }}</span>
            <span v-if="row.direct_count" class="ml-2 inline-flex items-center gap-1 rounded-md bg-warning/15 px-1.5 py-0.5 text-[11px] font-medium text-warning" :title="t('users.directTitle', { n: row.direct_count })"><Icon name="UserRound" :size="11" />+{{ row.direct_count }}</span>
          </template>
          <template #cell-role="{ row, folded }">
            <Badge v-if="row.flag" variant="warning" class="mr-1.5" data-testid="user-flag">{{ row.flag.text }}</Badge>
            <!-- a role that can't be changed here (the owner's, or without Users.manageRoles) reads as a badge, not a grayed-out select -->
            <Badge v-if="batch.on || roleOf(row) === 'owner' || !canManageRoles" variant="secondary">{{ roleLabel(roleOf(row)) }}</Badge>
            <!-- folded under the name (a phone): the role reads as a chip that opens the roles, not a form field in the row -->
            <DropdownMenu v-else-if="folded" :items="roleMenu(row)" :label="t('users.roleOf', { name: row.name })" @select="(it) => it.id && it.id !== roleOf(row) && changeRole(row, it.id)">
              <template #trigger>
                <button type="button" class="inline-flex h-7 items-center gap-1 rounded-full border bg-secondary px-2.5 text-xs font-medium text-secondary-foreground hover:bg-accent" :aria-label="t('users.roleOf', { name: row.name })" data-role-chip>{{ roleLabel(roleOf(row)) }}<Icon name="ChevronDown" :size="12" /></button>
              </template>
            </DropdownMenu>
            <Select v-else size="sm" :aria-label="t('users.roleOf', { name: row.name })" :model-value="roleOf(row)" :options="roleOptions" :disabled="roleOf(row) === 'owner' || !canManageRoles" align="end" @update:model-value="changeRole(row, $event)" />
          </template>
          <template #actions="{ row }"><RowActions :actions="declared.actions" :row="row" :name="row.name" :list="list" /></template>
        </ListRows>
      </ListCard>
    </div>
  </AccessGate>
</template>
