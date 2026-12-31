<script setup lang="ts">
import { ApiError, api } from '@/app/lib/api'
import { payload } from '@/app/lib/payload'
import type { ListResponse } from '@/app/composables/useListQuery'
import { approvalGateClient } from '@/components/app/record/approvalGateClient'
import { useApprovalGate } from '@/components/app/approvals'
import type { GateCheck } from '@/components/app/approvals/types'
import { toast } from '@/components/app/toast'
import { ask } from '@/app/lib/confirm'
import { hhmm } from '@/app/lib/day'
import { fmtDay } from '@/app/lib/format'
import { back, go, hasPage, orgPath } from '@/app/lib/nav'
import { useMe } from '@/app/lib/session'
import { useRecord } from '@/app/lib/useRecord'
import { useOrgStore } from '@/app/stores/org'
import { useMainRoles } from '@/modules/users/pages/mainRoles'
import type { UserRow } from '@/modules/users/pages/types'
import { computed, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'
import { Icon } from '@/components/ui/icon'
import Av from '@/components/ui/Av.vue'
import Btn from '@/components/ui/Btn.vue'
import Card from '@/components/ui/Card.vue'
import Empty from '@/components/ui/Empty.vue'
import FooterBar from '@/components/ui/FooterBar.vue'
import Header from '@/components/ui/Header.vue'
import Pill from '@/components/ui/Pill.vue'
import RecordTop, { type TopAction, type TopFact } from '@/components/ui/RecordTop.vue'
import Row from '@/components/ui/Row.vue'
import SettingsRow from '@/components/ui/SettingsRow.vue'
import MainRoleSheet from './MainRoleSheet.vue'
import { activityLine, cannotRemove, userLike, userPlaces, whenText, type ActivityRow, type UserPlace } from './userBits'
import { NotSavedYet } from '@/app/lib/held'

/*
 * A user's page (prototype UserPage), from a row of Users or a request about them: the record top (name, email, main role,
 * two-step, last active, Active, Invited or Waiting for a new password; Call and Email), the main role (a sheet, for
 * Users.manageRoles; never the Owner's), how they sign in, their locations, recent activity, Resend invitation for an
 * invited user, and at the foot Send a reset link above Remove from the organization. Send a reset link (Users.forceResetPassword)
 * is never offered on yourself, and is off with the server's reason under it when it can't go to this user. The Owner is
 * not removed here and nobody removes themselves; the foot says so. While either waits for approval its button says
 * "Request to ..." and asks for it ("This needs approval", then a toast); once asked, the page says it waits and the
 * button is off. The website's user page, with the same rules.
 */
const { t, locale } = useI18n()
const { load: loadRoles, roles: mainRoles, roleOf, saysOf } = useMainRoles()
void loadRoles() // what a product's own role is for
const roleSays = computed(() => { const k = u.value?.main_role?.key; const r = mainRoles.value.find((x) => x.key === k); return r ? saysOf(r) || undefined : undefined })
const route = useRoute()
const { auth, can } = useMe()
const orgs = useOrgStore()
const uuid = computed(() => String(route.params.uuid))
const isOwner = computed(() => orgs.current?.role === 'owner')
const REMOVE = 'Users.removeFromOrganization'
const RESET = 'Users.forceResetPassword'

/* the user, as the list has them (the same row the Users page shows) */
const R = useRecord<UserRow>(async (signal) => {
  const res = payload<ListResponse<UserRow>>(await api('/users/list', { query: { filters: { uuid: { operator: 'eq', value: uuid.value } }, params: { per_page: 1 } }, signal }))
  const row = res.data?.[0]
  if (!row) throw new ApiError(404, t('phone.usersAndApprovals.user.notFound'))
  return row
}, uuid)
const u = computed(() => R.record.value)

const places = ref<UserPlace[] | null>(null)
const history = ref<ActivityRow[] | null>(null)
async function loadMore() {
  if (!can('Users.view')) return
  places.value = null
  history.value = null
  const [p, h] = await Promise.allSettled([api(`/users/${uuid.value}/locations`), api<{ data?: ActivityRow[] }>(`/users/${uuid.value}/activity`, { query: { page: 1, per_page: 5 } })])
  places.value = p.status === 'fulfilled' ? userPlaces(p.value) : []
  history.value = h.status === 'fulfilled' ? (h.value.data ?? []) : []
}

/* removing: who may, and whether it waits for approval (the profile says so, or the server since) */
const held = ref(false)
const asks = computed(() => held.value || auth.waits(REMOVE))
const pending = ref<{ id?: string; number: string } | null>(null)
const busy = ref(false)
const blocked = computed(() => (u.value ? cannotRemove(u.value, auth.user?.uuid) : null))
const mayRemove = computed(() => !!u.value && !blocked.value && can('Users.manageRoles') && !auth.viewAs)
const subject = () => ({ type: 'Users', id: uuid.value, label: u.value?.name ?? '' })
const gate = useApprovalGate({ ...approvalGateClient(), onRequested: () => void checkPending() })
/** a request to remove them, or to send them a reset link, that is open already: the page says so and the button waits */
async function openRequest(action: string): Promise<{ id?: string; number: string } | null> {
  try {
    const g = (await approvalGateClient().check(action, subject())) as GateCheck & { open?: { id?: string; number: string } | null }
    return g.needed && g.open ? g.open : null
  } catch {
    return null
  }
}
async function checkPending() {
  if (asks.value && mayRemove.value) pending.value = await openRequest(REMOVE)
  if (resetAsks.value && mayReset.value) resetPending.value = await openRequest(RESET)
}

/* a link to set a new password: never on yourself; off, with the server's reason, when it can't go to this user */
const resetHeld = ref(false)
const resetAsks = computed(() => resetHeld.value || auth.waits(RESET))
const resetPending = ref<{ id?: string; number: string } | null>(null)
const mayReset = computed(() => !!u.value && u.value.uuid !== auth.user?.uuid && can('Users.forceResetPassword') && !auth.viewAs)
const resetWhy = computed(() => (u.value?.reset_link && !u.value.reset_link.can ? (u.value.reset_link.reason ?? '') : ''))
const waitsForPassword = computed(() => !!u.value?.reset_link_sent_at)
const first = computed(() => u.value?.name.split(' ')[0] ?? '')
const resetLabel = computed(() => (resetPending.value ? t('phone.usersAndApprovals.resetLink.waiting') : resetAsks.value ? t('phone.usersAndApprovals.resetLink.request') : waitsForPassword.value ? t('phone.usersAndApprovals.resetLink.again') : t('phone.usersAndApprovals.resetLink.button')))
const sentText = computed(() => {
  const x = u.value
  if (!x?.reset_link_sent_at) return ''
  return t('phone.usersAndApprovals.resetLink.sent', { email: x.email ?? '', when: `${fmtDay(x.reset_link_sent_at, locale.value)}, ${hhmm(x.reset_link_sent_at)}`, until: fmtDay(x.reset_link_expires_at, locale.value), name: first.value })
})
async function sendNow() {
  const x = u.value!
  busy.value = true
  try {
    await api(`/users/${x.uuid}/force-reset-password`, { method: 'POST' })
    toast(t('phone.usersAndApprovals.resetLink.done'), t('phone.usersAndApprovals.resetLink.doneBody', { name: first.value }), 'MailCheck')
    await R.load()
  } catch (e) {
    if (e instanceof ApiError && e.status === 409) {
      resetHeld.value = true // switched on since the phone heard: ask instead
      await askToReset()
    } else if (!(e instanceof NotSavedYet)) toast(e instanceof ApiError ? e.message : t('phone.usersAndApprovals.resetLink.failed'), { tone: 'danger', icon: 'CircleAlert' })
  } finally {
    busy.value = false
  }
}
/** "This needs approval": who decides and a note; the toast once sent. Switched off meanwhile, it asks as a sending. */
const askToReset = () => gate.gate(RESET, subject(), confirmAndSend)
async function confirmAndSend() {
  const x = u.value
  if (!x) return
  const text = t('phone.usersAndApprovals.resetLink.text', { name: first.value, email: x.email ?? '' }) + (x.reset_link_sent_at ? ` ${t('phone.usersAndApprovals.resetLink.before')}` : '')
  if (await ask({ title: t('phone.usersAndApprovals.resetLink.title', { name: first.value }), text, action: t('phone.usersAndApprovals.resetLink.action'), cancel: t('common.cancel') })) await sendNow()
}
async function sendReset() {
  if (!u.value || busy.value || resetPending.value || resetWhy.value) return
  if (resetAsks.value) await askToReset()
  else {
    resetHeld.value = false
    await confirmAndSend()
  }
}

onMounted(async () => {
  await R.load()
  void loadMore()
  void checkPending()
})
watch(uuid, () => {
  pending.value = null
  resetPending.value = null
  void loadMore()
})

const twoStep = computed(() => (u.value ? t(`users.twoStep.${u.value.two_factor}Label`) : ''))
const invited = computed(() => u.value?.two_factor === 'pending')
const roleName = computed(() => roleOf(u.value) ?? t('users.panel.none'))
const facts = computed<TopFact[]>(() => (u.value ? [{ icon: 'UserCog', text: roleName.value }, { icon: 'ShieldCheck', text: twoStep.value }, { icon: 'Clock', text: invited.value ? t('users.invited') : (u.value.last_active_at ? t('users.activeAgo', { when: whenText(u.value.last_active_at, t).toLowerCase() }) : t('phone.usersAndApprovals.user.neverSignedIn')) }] : []))
const open = (href: string) => (window.location.href = href)
const actions = computed<TopAction[]>(() => {
  const x = u.value
  if (!x) return []
  return [
    ...(x.phone ? [{ key: 'call', icon: 'Phone', label: t('phone.usersAndApprovals.user.call'), run: () => open(`tel:${x.phone}`) }] : []),
    ...(x.email ? [{ key: 'email', icon: 'Mail', label: t('phone.usersAndApprovals.user.email'), run: () => open(`mailto:${x.email}`) }] : []),
  ]
})

/* the main role: changed in a sheet, never the Owner's or your own */
const roleSheet = ref(false)
const roleOpens = computed(() => !!u.value && can('Users.manageRoles') && !blocked.value && !auth.viewAs)

async function resend() {
  const x = u.value
  if (!x || busy.value) return
  busy.value = true
  try {
    await api(`/users/${x.uuid}/resend-invitation`, { method: 'POST' })
    toast(t('phone.usersAndApprovals.user.resent'), t('phone.usersAndApprovals.user.resentBody', { contact: x.email || x.phone || x.name }), 'Send')
  } catch (e) {
    if (!(e instanceof NotSavedYet)) toast(e instanceof ApiError ? e.message : t('phone.usersAndApprovals.user.resendFailed'), { tone: 'danger', icon: 'CircleAlert' })
  } finally {
    busy.value = false
  }
}

async function removeNow() {
  const x = u.value!
  busy.value = true
  try {
    await api(`/users/${x.uuid}/remove-from-organization`, { method: 'POST' })
    toast(t('phone.usersAndApprovals.remove.done', { name: x.name }), t('phone.usersAndApprovals.remove.doneBody'), 'UserMinus')
    back(orgPath('/users'))
  } catch (e) {
    if (e instanceof ApiError && e.status === 409) {
      held.value = true // switched on since the phone heard: ask instead
      await askToRemove()
    } else if (!(e instanceof NotSavedYet)) toast(e instanceof ApiError ? e.message : t('phone.usersAndApprovals.remove.failed'), { tone: 'danger', icon: 'CircleAlert' })
  } finally {
    busy.value = false
  }
}
/** "This needs approval": who decides and a note; the toast once sent. Switched off meanwhile, it asks as a removal. */
const askToRemove = () => gate.gate(REMOVE, subject(), confirmAndRemove)
async function confirmAndRemove() {
  const x = u.value
  if (!x) return
  const org = orgs.current?.name ?? ''
  if (await ask({ title: t('phone.usersAndApprovals.remove.title', { name: x.name, org }), text: t('phone.usersAndApprovals.remove.text', { name: x.name, org }), action: t('phone.usersAndApprovals.remove.action'), tone: 'destructive', cancel: t('phone.usersAndApprovals.remove.keep') })) await removeNow()
}
async function remove() {
  if (!u.value || busy.value || pending.value) return
  if (asks.value) await askToRemove()
  else {
    held.value = false
    await confirmAndRemove()
  }
}
</script>

<template>
  <div class="flex min-h-0 flex-1 flex-col">
    <Header :title="u?.name ?? '…'" pushed hide-search :parent="`/${String(route.params.org)}/users`" />
    <div v-if="!can('Users.list')" class="scroll min-h-0 flex-1 overflow-y-auto"><Empty icon="Lock" :title="t('phone.system.noAccess')" :text="t('phone.system.noAccessText')" /></div>
    <div v-else-if="R.notFound.value" class="scroll min-h-0 flex-1 overflow-y-auto"><Empty icon="UserX" :title="t('phone.usersAndApprovals.user.notFound')" :text="t('phone.common.notFoundText')"><Btn v="outline" class="mt-4" @click="go('/users')">{{ t('users.title') }}</Btn></Empty></div>
    <div v-else-if="R.failed.value && !u" class="scroll min-h-0 flex-1 overflow-y-auto p-3"><div class="flex items-center justify-between rounded-xl border border-destructive/30 bg-destructive/10 p-4 text-sm text-destructive" role="alert"><span>{{ t('users.panel.loadFailed') }}</span><button type="button" class="press h-8 px-2 font-semibold underline" @click="R.load()">{{ t('phone.common.retry') }}</button></div></div>
    <div v-else-if="!u" class="scroll min-h-0 flex-1 overflow-y-auto"><div class="space-y-3 p-3"><div class="skel h-36 rounded-xl"></div><div class="skel h-16 rounded-xl"></div><div class="skel h-40 rounded-xl"></div></div></div>
    <template v-else>
      <div class="scroll min-h-0 flex-1 overflow-y-auto">
        <div class="space-y-3 p-3 pb-6" data-testid="user-page">
          <RecordTop :title="u.name" :sub="u.email || u.phone || undefined" :facts="facts" :actions="actions">
            <template #lead><Av :c="userLike(u)" :size="48" /></template>
            <template #status><Pill :tone="invited || waitsForPassword ? 'warning' : 'success'" data-testid="user-status">{{ invited ? t('users.invited') : waitsForPassword ? t('phone.usersAndApprovals.resetLink.status') : t('phone.usersAndApprovals.user.active') }}</Pill></template>
          </RecordTop>

          <p v-if="waitsForPassword" class="flex items-start gap-2 rounded-xl border border-warning/40 bg-warning/10 px-4 py-3 text-sm" data-testid="user-reset-sent">
            <Icon name="KeyRound" :size="16" class="mt-0.5 shrink-0 text-warning" /><span><b class="font-semibold">{{ t('phone.usersAndApprovals.resetLink.status') }}.</b> {{ sentText }}</span>
          </p>
          <button v-if="resetPending" type="button" class="press flex w-full items-start gap-2 rounded-xl border border-warning/40 bg-warning/10 px-4 py-3 text-left text-sm" data-testid="user-reset-pending" @click="resetPending.id && go(`/approvals/${resetPending.id}`)">
            <Icon name="Hourglass" :size="16" class="mt-0.5 shrink-0 text-warning" /><span>{{ t('phone.usersAndApprovals.resetLink.waits', { name: u.name, no: resetPending.number }) }}</span>
          </button>

          <button v-if="pending" type="button" class="press flex w-full items-start gap-2 rounded-xl border border-warning/40 bg-warning/10 px-4 py-3 text-left text-sm" data-testid="user-pending" @click="pending.id && go(`/approvals/${pending.id}`)">
            <Icon name="Hourglass" :size="16" class="mt-0.5 shrink-0 text-warning" /><span>{{ t('phone.usersAndApprovals.remove.waits', { name: u.name, no: pending.number }) }}</span>
          </button>

          <div v-if="invited" class="rounded-xl border bg-card p-4" data-testid="user-invited">
            <p class="text-sm font-semibold">{{ t('phone.usersAndApprovals.user.notJoined') }}</p>
            <p class="mt-0.5 text-sm text-muted-foreground">{{ t('phone.usersAndApprovals.user.notJoinedText', { contact: u.email || u.phone || u.name }) }}</p>
            <Btn v-if="can('Users.resendInvitation') && !auth.viewAs" v="outline" full class="mt-3" :disabled="busy" @click="resend"><Icon name="Send" :size="16" />{{ t('phone.usersAndApprovals.user.resend') }}</Btn>
          </div>

          <div class="overflow-hidden rounded-xl border bg-card">
            <SettingsRow icon="UserCog" :title="t('users.panel.mainRole')" :sub="roleSays" :value="roleName" :no-chev="!roleOpens" data-row="mainrole" @click="roleOpens && (roleSheet = true)" />
          </div>

          <Card :title="t('phone.users.signIn')" icon="KeyRound">
            <Row :k="t('phone.usersAndApprovals.user.emailK')" :v="u.email || t('phone.usersAndApprovals.user.notSet')" />
            <Row :k="t('phone.usersAndApprovals.user.phoneK')" :v="u.phone || t('phone.usersAndApprovals.user.notSet')" />
            <Row :k="t('phone.usersAndApprovals.user.usernameK')" :v="u.username || t('phone.usersAndApprovals.user.notSet')" />
            <Row :k="t('users.panel.twoStep')" :v="t(`users.twoStep.${u.two_factor}`)" />
            <Row :k="t('users.panel.lastActive')" :v="invited ? t('phone.usersAndApprovals.user.notYet') : whenText(u.last_active_at, t)" />
          </Card>

          <Card v-if="can('Users.view')" :title="t('users.panel.locations')" icon="MapPin">
            <p v-if="!places" class="py-2 text-sm text-muted-foreground">…</p>
            <p v-else-if="!places.length" class="py-2 text-sm text-muted-foreground">{{ t('phone.usersAndApprovals.user.noLocations') }}</p>
            <template v-else>
              <component :is="hasPage(`/locations/${l.uuid}`) ? 'button' : 'div'" v-for="l in places" :key="l.uuid" :type="hasPage(`/locations/${l.uuid}`) ? 'button' : undefined" :class="['flex w-full items-center gap-3 border-b py-2.5 text-left last:border-0', hasPage(`/locations/${l.uuid}`) && 'press']" data-testid="user-location" @click="hasPage(`/locations/${l.uuid}`) && go(`/locations/${l.uuid}`)">
                <span class="min-w-0 flex-1"><span class="block break-words text-sm font-medium">{{ l.name }}</span><span class="block text-xs text-muted-foreground">{{ [l.role, l.primary ? t('phone.usersAndApprovals.user.primary') : ''].filter(Boolean).join(' · ') || '–' }}</span></span>
                <Icon v-if="hasPage(`/locations/${l.uuid}`)" name="ChevronRight" :size="16" class="text-muted-foreground/60" />
              </component>
            </template>
          </Card>

          <Card v-if="can('Users.view')" :title="t('phone.usersAndApprovals.user.activity')" icon="History">
            <p v-if="!history" class="py-2 text-sm text-muted-foreground">…</p>
            <p v-else-if="!history.length" class="py-2 text-sm text-muted-foreground">{{ t('phone.usersAndApprovals.user.noActivity') }}</p>
            <ol v-else class="py-1" data-testid="user-activity">
              <li v-for="h in history" :key="h.id" class="flex items-start gap-3 py-1.5">
                <span class="grid h-7 w-7 shrink-0 place-items-center rounded-full bg-muted"><Icon :name="activityLine(h, t).icon" :size="13" class="text-muted-foreground" /></span>
                <span class="min-w-0"><span class="block text-sm">{{ activityLine(h, t).text }}</span><span class="block text-xs text-muted-foreground">{{ [h.user?.name, whenText(h.created_at, t)].filter(Boolean).join(' · ') }}</span></span>
              </li>
            </ol>
          </Card>
        </div>
      </div>
      <FooterBar v-if="blocked || mayRemove || mayReset">
        <div v-if="mayReset" class="pb-2">
          <Btn full v="outline" :disabled="busy || !!resetWhy || !!resetPending" data-testid="user-reset" @click="sendReset"><Icon :name="resetAsks ? 'Stamp' : 'KeyRound'" :size="16" />{{ resetLabel }}</Btn>
          <p v-if="resetWhy" class="pt-1.5 text-center text-xs text-muted-foreground" data-testid="user-reset-why">{{ resetWhy }}</p>
        </div>
        <p v-if="blocked === 'owner'" class="py-2 text-center text-sm text-muted-foreground" data-testid="user-foot">{{ t('phone.usersAndApprovals.remove.owner') }}</p>
        <p v-else-if="blocked === 'self'" class="py-2 text-center text-sm text-muted-foreground" data-testid="user-foot">{{ t('phone.usersAndApprovals.remove.self') }}</p>
        <Btn v-else full :v="asks ? 'outline' : 'destructive-outline'" :disabled="busy || !!pending" data-testid="user-remove" @click="remove"><Icon :name="asks ? 'Stamp' : 'UserMinus'" :size="16" />{{ pending ? t('phone.usersAndApprovals.remove.waiting') : asks ? t('phone.usersAndApprovals.remove.request') : t('phone.usersAndApprovals.remove.button') }}</Btn>
      </FooterBar>
      <MainRoleSheet :open="roleSheet" :user="u" :is-owner="isOwner" @close="roleSheet = false" @changed="R.load()" />
    </template>
  </div>
</template>
