<script setup lang="ts">
import { backend } from '@/app/backend'
import { collectExtraFields, modules } from '@/app/modules'
import { hiddenFields } from '@/app/extensions'
import { usePageTitle } from '@/app/composables/usePageTitle'
import { orgPath } from '@/app/lib/menus'
import { whenParts } from '@/app/lib/relativeTime'
import { when as whenSent } from '@/app/lib/dates'
import { intl } from '@/app/i18n'
import { ApiError } from '@/app/lib/api'
import { useAuthStore } from '@/app/stores/auth'
import { Avatar } from '@/components/app/avatar'
import { CoreModulePage, RecordSections, useExtraTabs, useTabQuery, type DetailsTab } from '@/components/app/module-page'
import { RecordLink } from '@/components/app/record-link'
import { toast } from '@/components/app/toast'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Icon } from '@/components/ui/icon'
import { computed, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import RemoveUserDialog from '@/modules/users/pages/RemoveUserDialog.vue'
import ResetLinkDialog from '@/modules/users/pages/ResetLinkDialog.vue'
import { useMainRoles, usersClient, type UserLocation } from '@/modules/users/pages/client'
import type { UserRow } from '@/modules/users/pages/types'

/*
 * A user's record page (the list's rows open it; a user link anywhere opens it in a record dialog): Overview,
 * Locations and History. The Overview is sections by key (`profile`, `access`, `fields`), which other modules add to,
 * hide or reorder (extendModule('Users', { record: { sections } })); `fields` shows the fields other modules add to a
 * user and edits them with Users.edit. Inside a record dialog (`embedId`, `embedTab`) it shows only the open tab.
 */
const props = defineProps<{ embedId?: string; embedTab?: string }>()
const emit = defineEmits<{ 'update:embedTab': [tab: string]; tabs: [tabs: DetailsTab[]]; meta: [meta: { title: string }] }>()
const { t } = useI18n()
const route = useRoute()
const auth = useAuthStore()
const preview = computed(() => !!props.embedId)
const uuid = computed(() => String(props.embedId ?? route.params.uuid))
const slug = computed(() => String(route.params.org))
const { label: roleLabel } = useMainRoles()
const twoFactor = backend().capabilities.twoFactor

const user = ref<UserRow | null>(null)
const details = ref<Record<string, unknown>>({})
const locations = ref<UserLocation[] | null>(null)
const loading = ref(true)
const failed = ref(false)
const notFound = ref(false)
const updatedAt = ref(Date.now())

async function load() {
  loading.value = true
  failed.value = false
  try {
    const client = usersClient()
    user.value = await client.get(uuid.value)
    notFound.value = !user.value
    if (user.value) details.value = (await client.details?.(user.value.uuid)) ?? {}
    updatedAt.value = Date.now()
  } catch {
    failed.value = true
  } finally {
    loading.value = false
  }
}
watch(uuid, () => void load(), { immediate: true })

usePageTitle(() => (preview.value ? null : user.value?.name))
watch(
  () => user.value?.name,
  (name) => name && preview.value && emit('meta', { title: name }),
  { immediate: true },
)

const tabs = useExtraTabs('Users', (): DetailsTab[] => [
  { key: 'overview', label: t('users.tabs.overview') },
  { key: 'locations', label: t('users.tabs.locations'), count: locations.value?.length ?? null },
  { key: 'history', label: t('users.tabs.history') },
])
const urlTab = useTabQuery(() => tabs.value.map((x) => x.key))
const tab = computed({
  get: () => (preview.value ? (props.embedTab ?? 'overview') : urlTab.value),
  set: (v: string) => (preview.value ? emit('update:embedTab', v) : (urlTab.value = v)),
})
watch(tabs, (list) => preview.value && emit('tabs', list), { immediate: true })

watch(
  () => [tab.value, user.value?.uuid] as const,
  async ([open, key]) => {
    if (open !== 'locations' || !key || locations.value) return
    try {
      locations.value = (await usersClient().locations?.(key)) ?? []
    } catch {
      locations.value = []
    }
  },
  { immediate: true },
)

const when = (iso: string | null) => {
  if (!iso) return t('users.never')
  const p = whenParts(iso)
  if (p.key === 'justNow') return t('users.now')
  return t(`dashboard.when.${p.key}`, 'n' in p ? { n: p.n } : {})
}

/* ---- the fields other modules add to a user */
const hidden = hiddenFields('Users', modules)
const declared = computed(() => collectExtraFields('Users').filter((f) => (!f.feature || auth.feature(f.feature)) && !hidden.has(f.key)))
const canEdit = computed(() => auth.can('Users.edit') && !!usersClient().edit)
const editing = ref(false)
const saving = ref(false)
const draft = reactive<Record<string, unknown>>({})
const errors = reactive<Record<string, string>>({})
function startEdit() {
  for (const f of declared.value) draft[f.key] = details.value[f.key] ?? null
  Object.keys(errors).forEach((k) => delete errors[k])
  editing.value = true
}
async function saveFields() {
  if (!user.value || saving.value) return
  saving.value = true
  Object.keys(errors).forEach((k) => delete errors[k])
  try {
    const d = details.value
    await usersClient().edit!(user.value.uuid, { name: d.name, username: d.username, email: d.email, phone: d.phone, status_id: d.status_id, ...Object.fromEntries(declared.value.map((f) => [f.key, draft[f.key] || null])) })
    editing.value = false
    toast(t('users.page.saved'), { icon: 'Check' })
    await load()
  } catch (e) {
    if (e instanceof ApiError) for (const [k, v] of Object.entries(e.errors ?? {})) errors[k] = Array.isArray(v) ? String(v[0]) : String(v)
    else toast(t('users.page.saveFailed'), { tone: 'danger', icon: 'CircleAlert' })
  } finally {
    saving.value = false
  }
}

/*
 * ---- More: Send a reset link, then Remove from the organization, neither on yourself. Send a reset link is not red, and is
 * shown disabled with the server's reason when it can't go to this user (a main role above yours, not joined yet, no email).
 * Remove: the server refuses the only Owner, and an Owner's removal by anyone else.
 */
const router = useRouter()
const removing = ref(false)
const resetting = ref(false)
const mine = computed(() => user.value?.uuid === auth.user?.uuid)
const canReset = computed(() => !!user.value && auth.can('Users.forceResetPassword') && !!usersClient().sendResetLink && !mine.value)
const canRemove = computed(() => !!user.value && auth.can('Users.manageRoles') && !!usersClient().remove && !mine.value)
// the Owner can't be removed: shown grayed with the reason, as on the phone
const isOwnerUser = computed(() => user.value?.main_role?.key === 'owner')
const waitsForPassword = computed(() => !!user.value?.reset_link_sent_at)
const resetItem = computed(() => {
  const why = user.value?.reset_link && !user.value.reset_link.can ? (user.value.reset_link.reason ?? '') : ''
  if (auth.waits('Users.forceResetPassword')) return { id: 'reset', label: t('users.resetLink.requestMenu'), icon: 'Stamp', disabled: !!why, hint: why }
  return { id: 'reset', label: waitsForPassword.value ? t('users.resetLink.again') : t('users.resetLink.menu'), icon: 'KeyRound', disabled: !!why, hint: why }
})
const moreItems = computed(() => [
  ...(canReset.value ? [resetItem.value] : []),
  ...(canRemove.value ? [auth.waits('Users.removeFromOrganization') ? { id: 'remove', label: t('users.remove.requestMenu'), icon: 'Stamp' } : isOwnerUser.value ? { id: 'remove', label: t('users.remove.menu'), icon: 'UserMinus', disabled: true, hint: t('users.remove.owner') } : { id: 'remove', label: t('users.remove.menu'), icon: 'UserMinus', destructive: true }] : []),
])
function onMore(it: { id?: string }) {
  if (it.id === 'reset') resetting.value = true
  if (it.id === 'remove') removing.value = true
}
function onResetSent() {
  toast(t('users.resetLink.done'), t('users.resetLink.doneHelp', { name: user.value?.name.split(' ')[0] ?? '' }), 'MailCheck')
  void load()
}
const day = (iso: string) => new Date(iso).toLocaleDateString(intl(), { day: 'numeric', month: 'short' })
function onRemoved() {
  toast(t('users.remove.done'), t('users.remove.doneHelp', { name: user.value?.name ?? '' }), 'UserMinus')
  if (preview.value) void load()
  else void router.replace(orgPath(slug.value, '/users'))
}

const record = computed(() => (user.value ? ({ ...user.value, ...details.value } as Record<string, unknown>) : null))
const breadcrumb = computed(() => [{ label: t('users.title'), to: orgPath(slug.value, '/users') }, { label: user.value?.name ?? '…' }])
const row = 'grid grid-cols-[9rem_minmax(0,1fr)] gap-x-3 gap-y-2.5 text-sm'
</script>

<template>
  <div v-if="notFound" class="mx-auto grid max-w-md justify-items-center gap-3 py-16 text-center">
    <p class="text-sm text-muted-foreground">{{ t('users.page.notFound') }}</p>
  </div>
  <div v-else-if="failed" class="mx-auto grid max-w-md justify-items-center gap-3 py-16 text-center" role="alert">
    <p class="flex items-center gap-2 text-sm text-destructive"><Icon name="CircleAlert" :size="15" />{{ t('users.loadFailed') }}</p>
    <Button variant="outline" size="sm" @click="load()">{{ t('users.page.retry') }}</Button>
  </div>
  <div v-else :class="['grid w-full grid-cols-[minmax(0,1fr)] gap-4', !preview && 'page-detail']">
    <CoreModulePage
      v-model:active-tab="tab"
      :loading="loading"
      :bare="preview"
      :tabs="tabs"
      record-module="Users"
      :endpoint="`/users/${uuid}/activity`"
      :breadcrumb="breadcrumb"
      :title="user?.name"
      :type-label="t('users.record')"
      :record="record"
      :updated-at="updatedAt"
      :more-items="moreItems"
      @refresh="load"
      @more="onMore"
    >
      <template #icon><Avatar v-if="user" :name="user.name" size="lg" /></template>
      <template v-if="waitsForPassword" #meta>
        <Badge variant="warning" data-testid="user-status"><Icon name="KeyRound" :size="11" />{{ t('users.resetLink.waiting') }}</Badge>
      </template>
      <template #default="{ tab: open }">
        <div v-if="open === 'overview' && user && user.reset_link_sent_at" class="kpi mb-4 flex items-start gap-3 rounded-xl border border-warning/40 bg-warning/10 p-4 text-sm" data-testid="user-reset-sent">
          <Icon name="KeyRound" :size="16" class="mt-0.5 shrink-0 text-warning" />
          <p><span class="font-semibold">{{ t('users.resetLink.waiting') }}.</span> {{ t('users.resetLink.waitingText', { email: user.email ?? '', when: whenSent(user.reset_link_sent_at), until: user.reset_link_expires_at ? day(user.reset_link_expires_at) : '', name: user.name.split(' ')[0] }) }}</p>
        </div>
        <div v-if="open === 'overview' && user" class="grid gap-4 lg:grid-cols-2" data-testid="user-overview">
          <RecordSections module="Users" :own="['profile', 'access', 'fields']" :record="record" :record-id="user.uuid">
            <template #section-profile>
              <Card class="kpi" data-section="profile">
                <div class="p-4">
                  <h3 class="text-sm font-semibold">{{ t('users.page.profile') }}</h3>
                  <dl :class="['mt-2', row]">
                    <dt class="text-muted-foreground">{{ t('users.page.email') }}</dt><dd class="truncate">{{ user.email || '–' }}</dd>
                    <dt class="text-muted-foreground">{{ t('users.page.phone') }}</dt><dd class="tnum">{{ user.phone || '–' }}</dd>
                    <dt class="text-muted-foreground">{{ t('users.page.username') }}</dt><dd>{{ user.username || '–' }}</dd>
                    <dt class="text-muted-foreground">{{ t('users.columns.lastActive') }}</dt><dd>{{ when(user.last_active_at) }}</dd>
                  </dl>
                </div>
              </Card>
            </template>
            <template #section-access>
              <Card class="kpi" data-section="access">
                <div class="p-4">
                  <h3 class="text-sm font-semibold">{{ t('users.page.access') }}</h3>
                  <dl :class="['mt-2', row]">
                    <dt class="text-muted-foreground">{{ t('users.columns.mainRole') }}</dt>
                    <dd><Badge variant="secondary">{{ user.main_role ? roleLabel(user.main_role.key) : t('users.panel.none') }}</Badge></dd>
                    <dt class="text-muted-foreground">{{ t('users.columns.primaryLocation') }}</dt>
                    <dd>
                      <RecordLink v-if="user.primary_location" module="Locations" :value="{ id: user.primary_location.uuid, label: user.primary_location.name }" :to="orgPath(slug, `/locations/${user.primary_location.uuid}`)" />
                      <span v-else class="text-muted-foreground">–</span>
                    </dd>
                    <template v-if="twoFactor">
                      <dt class="text-muted-foreground">{{ t('users.columns.twoStep') }}</dt><dd>{{ t(`users.twoStepBadge.${user.two_factor}`) }}</dd>
                    </template>
                  </dl>
                </div>
              </Card>
            </template>
            <template #section-fields>
              <Card v-if="declared.length" class="kpi lg:col-span-2" data-section="fields">
                <form class="grid gap-3 p-4" @submit.prevent="saveFields">
                  <div class="flex items-center justify-between gap-2">
                    <h3 class="text-sm font-semibold">{{ t('users.page.more') }}</h3>
                    <Button v-if="canEdit && !editing" type="button" variant="outline" size="sm" @click="startEdit"><Icon name="Pencil" :size="14" />{{ t('users.page.edit') }}</Button>
                  </div>
                  <dl v-if="!editing" :class="row">
                    <template v-for="f in declared" :key="f.key">
                      <dt class="text-muted-foreground">{{ t(f.label) }}</dt><dd>{{ f.view(record ?? {}) || '–' }}</dd>
                    </template>
                  </dl>
                  <template v-else>
                    <div class="grid gap-3 sm:grid-cols-2 [&>*]:min-w-0">
                      <component :is="f.component" v-for="f in declared" :key="f.key" v-model="draft[f.key]" :record="record" :error="errors[f.key]" />
                    </div>
                    <p v-if="errors.form" class="text-xs text-destructive">{{ errors.form }}</p>
                    <div class="flex justify-end gap-2">
                      <Button type="button" variant="outline" @click="editing = false">{{ t('common.cancel') }}</Button>
                      <Button type="submit" :disabled="saving"><Icon :name="saving ? 'LoaderCircle' : 'Check'" :size="14" :class="saving && 'animate-spin'" />{{ t('users.page.save') }}</Button>
                    </div>
                  </template>
                </form>
              </Card>
            </template>
          </RecordSections>
        </div>
        <Card v-else-if="open === 'locations'" class="kpi" data-testid="user-locations">
          <p v-if="!locations" class="p-4 text-sm text-muted-foreground">{{ t('users.page.loading') }}</p>
          <p v-else-if="!locations.length" class="p-4 text-sm text-muted-foreground">{{ t('users.page.noLocations') }}</p>
          <ul v-else class="divide-y">
            <li v-for="l in locations" :key="l.uuid" class="flex items-center justify-between gap-3 px-4 py-3 text-sm">
              <RecordLink module="Locations" :value="{ id: l.uuid, label: l.name }" :to="orgPath(slug, `/locations/${l.uuid}`)" />
              <span class="flex items-center gap-2">
                <Badge v-if="l.primary" variant="outline">{{ t('users.page.primary') }}</Badge>
                <span class="text-muted-foreground">{{ l.role || '–' }}</span>
              </span>
            </li>
          </ul>
        </Card>
      </template>
    </CoreModulePage>
    <ResetLinkDialog v-if="user" v-model:open="resetting" :user="user" @sent="onResetSent" />
    <RemoveUserDialog v-if="user" v-model:open="removing" :uuid="user.uuid" :name="user.name" @removed="onRemoved" />
  </div>
</template>
