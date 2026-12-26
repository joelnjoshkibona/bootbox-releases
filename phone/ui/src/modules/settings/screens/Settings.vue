<script setup lang="ts">
import { AccentPicker } from '@/components/app/accent-picker'
import { DEFAULT_ACCENT, isAccent, type AccentTokens } from '@/components/app/accent-swatches'
import { applyAccent } from '@/app/composables/useAccent'
import { toast } from '@/components/app/toast'
import { Icon } from '@/components/ui/icon'
import { ApiError, api } from '@/app/lib/api'
import { payload } from '@/app/lib/payload'
import { useOrgStore } from '@/app/stores/org'
import { computed, onMounted, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import { ask } from '@/app/lib/confirm'
import { useMe } from '@/app/lib/session'
import { INPUT } from '@/app/lib/systemInput'
import Empty from '@/components/ui/Empty.vue'
import ErrorLine from '@/components/ui/ErrorLine.vue'
import Header from '@/components/ui/Header.vue'
import Seg from '@/components/ui/Seg.vue'
import Sheet from '@/components/ui/Sheet.vue'
import Toggle from '@/components/ui/Toggle.vue'
import SettingsRow from '@/components/ui/SettingsRow.vue'
import { go } from '@/app/lib/nav'
import { hasModule } from '@/app/modules'
import { rulesApi, rulesOn, type Rule } from './organization'

/*
 * Settings (prototype SettingsPage; website SettingsPage): the organization's own settings. Like the website each control
 * saves the moment it changes (a name or an address on leaving the field) with a "Saved" toast, there is no Save button
 * and nothing to lose; a failed save puts the last saved value back and says why under the control. Without Settings.edit
 * the page only shows. GET/PATCH /organization/settings (one key per PATCH), PATCH /organization for the name and the
 * address. The invitation email's logo and footer (rich text) stay on the website.
 */
interface Settings {
  name: string
  slug: string
  timezone: string
  /** the zone's short name ("EAT", or "+03" where it has none) */
  timezone_abbr?: string
  /** every zone the server knows, with its offset from UTC now */
  timezones?: { value: string; offset: string }[]
  session_timeout_minutes: number
  app_lock_minutes: number
  branding: { accent: string | null; logo_media_uuid: string | null; email_footer_html: string; accent_tokens?: AccentTokens | null }
  require_2fa: boolean
  quiet_hours: { on: boolean; from: string; to: string }
  users_without_2fa: number
}

const { t } = useI18n()
const { can } = useMe()
const orgs = useOrgStore()
const router = useRouter()

const canEdit = computed(() => can('Settings.edit'))
const server = ref<Settings | null>(null) // the last saved state
const F = reactive({ name: '', slug: '' }) // the two text fields being edited
const failed = ref(false)
const errors = reactive<Record<string, string>>({})

// Every zone the server knows.
const timezones = computed(() => (server.value?.timezones ?? []).map((z) => z.value))
const timeouts = [30, 120, 480]
const appLocks = [0, 1, 5, 15]
const hours = Array.from({ length: 24 }, (_, h) => `${String(h).padStart(2, '0')}:00`)

/** Takes a saved state; the two text fields follow it unless `keepTyping` (another control saved while a name is being typed). */
function adopt(s: Settings, keepTyping = false) {
  server.value = s
  if (!keepTyping) Object.assign(F, { name: s.name, slug: s.slug })
}
async function load() {
  failed.value = false
  try {
    const s = payload<Settings>(await api('/organization/settings'))
    if (!s?.branding) throw new Error('settings')
    adopt(s)
  } catch {
    failed.value = true
  }
}
onMounted(load)

/* the organization's rows: notification rules (Notifications.manage), statuses and locations (Locations.list) */
const rules = ref<Rule[] | null>(null)
onMounted(() => {
  if (can('Notifications.manage')) rulesApi.list().then((r) => (rules.value = r), () => (rules.value = null))
})
const rulesLine = computed(() => {
  if (!rules.value) return t('orgSettings.rows.rulesSub')
  const n = rulesOn(rules.value)
  return t('orgSettings.rows.rulesCount', { on: n.on, of: n.of })
})
const showLocations = computed(() => hasModule('Locations') && can('Locations.list'))

const message = (e: unknown, field: string) => (e instanceof ApiError ? (e.errors?.[field]?.[0] ?? Object.values(e.errors ?? {})[0]?.[0] ?? e.message) : t('settingsPage.saveFailed'))
const saved = (what: string) => toast(t('settingsPage.saved'), t('settingsPage.savedBody', { what }), 'Check')

/** PATCH one key; on failure the saved value comes back and the reason shows under `field`. */
async function save(field: string, body: Record<string, unknown>, what: string): Promise<boolean> {
  errors[field] = ''
  try {
    adopt(payload<Settings>(await api('/organization/settings', { method: 'PATCH', body })), true)
    saved(what)
    return true
  } catch (e) {
    errors[field] = message(e, field.split('.').pop()!)
    if (server.value) adopt(server.value)
    return false
  }
}

/* the organization */
async function saveName() {
  const name = F.name.trim()
  if (!server.value || name === server.value.name) return
  errors.name = ''
  try {
    await api('/organization', { method: 'PATCH', body: { name } })
    server.value.name = name
    saved(t('settingsPage.whatName'))
    void orgs.fetchMine(true)
  } catch (e) {
    errors.name = message(e, 'name')
    F.name = server.value.name
  }
}
async function saveSlug() {
  const next = F.slug.trim()
  if (!server.value || next === server.value.slug) return
  const from = server.value.slug
  const yes = await ask({ title: t('settingsPage.slugTitle'), text: t('settingsPage.slugBody', { old: `bootbox.uzasystems.com/${from}`, fresh: `bootbox.uzasystems.com/${next}` }), action: t('settingsPage.slugConfirm'), cancel: t('settingsPage.slugCancel') })
  if (!yes) {
    F.slug = from
    return
  }
  errors.slug = ''
  try {
    const res = payload<{ slug: string }>(await api('/organization', { method: 'PATCH', body: { slug: next } }))
    saved(t('settingsPage.whatSlug'))
    await orgs.fetchMine(true)
    orgs.setCurrent(res.slug)
    await router.replace(`/${res.slug}/settings`)
  } catch (e) {
    errors.slug = message(e, 'slug')
    F.slug = from
  }
}
const zoneSheet = ref(false)
const zoneName = (z: string) => {
  const offset = server.value?.timezones?.find((x) => x.value === z)?.offset
  return `${z.replace(/_/g, ' ')}${offset ? ` (UTC${offset})` : ''}`
}
async function pickZone(z: string) {
  zoneSheet.value = false
  if (z !== server.value?.timezone) await save('timezone', { timezone: z }, t('settingsPage.whatTimezone'))
}

/* color: the organization's accent, a preset or any color, saved for everyone. The app follows
 * live while the owner picks; a deliberate pick saves, and the tokens the API derived are what gets painted. */
const accent = computed(() => (isAccent(server.value?.branding.accent) ? server.value!.branding.accent! : DEFAULT_ACCENT))
const draftAccent = ref<string | null>(null)
function previewAccent(value: string) {
  draftAccent.value = value
  applyAccent(value)
}
/* One save at a time, in the order picked: a slow answer to the first color must not put it back over the next one. */
let lastPick: Promise<void> = Promise.resolve()
function pickAccent(value: string) {
  lastPick = lastPick.then(() => saveAccent(value))
}
async function saveAccent(value: string) {
  const ok = accent.value === value || (await save('branding.accent', { branding: { accent: value } }, t('settingsPage.whatColor')))
  if (ok && orgs.current && server.value) {
    orgs.current.accent_tokens = server.value.branding.accent_tokens ?? null
    orgs.current.accent = server.value.branding.accent
  }
  if (draftAccent.value !== null && draftAccent.value !== value) {
    applyAccent(draftAccent.value) // another color is being picked
    return
  }
  draftAccent.value = null
  applyAccent(server.value?.branding.accent_tokens ?? accent.value)
}

/* security */
const quiet = computed(() => server.value?.quiet_hours ?? { on: true, from: '20:00', to: '07:00' })
const saveQuiet = (patch: Partial<Settings['quiet_hours']>) => save('quiet_hours', { quiet_hours: { ...quiet.value, ...patch } }, t('settingsPage.quiet'))
const lockTabs = computed(() => appLocks.map((m) => ({ id: String(m), label: t(`settingsPage.appLocks.${m}`) })))
const timeoutTabs = computed(() => timeouts.map((m) => ({ id: String(m), label: t(`settingsPage.timeouts.${m}`) })))

const SECTION = 'mb-1.5 px-1 text-[11px] font-semibold uppercase tracking-wider text-muted-foreground'
</script>

<template>
  <div class="flex min-h-0 flex-1 flex-col">
    <Header :title="t('settingsPage.menu')" />
    <div v-if="!can('Settings.list')" class="scroll min-h-0 flex-1 overflow-y-auto"><Empty icon="Lock" :title="t('phone.system.noAccess')" :text="t('phone.system.noAccessText')" /></div>
    <div v-else class="scroll min-h-0 flex-1 overflow-y-auto">
      <div class="space-y-4 p-3 pb-8">
        <p v-if="!canEdit" class="flex items-center gap-2 rounded-xl border bg-muted/60 p-3 text-sm text-muted-foreground"><Icon name="Lock" :size="15" class="shrink-0" />{{ t('settingsPage.readOnly') }}</p>
        <div v-if="failed" class="flex items-center justify-between rounded-xl border border-destructive/30 bg-destructive/10 p-4 text-sm text-destructive" role="alert">
          <span>{{ t('settingsPage.loadFailed') }}</span>
          <button type="button" class="press h-8 px-2 font-semibold underline" @click="load">{{ t('phone.common.retry') }}</button>
        </div>
        <div v-else-if="!server" class="space-y-4" role="status"><div v-for="i in 3" :key="i" class="skel h-32 rounded-xl"></div></div>
        <template v-else>
          <div>
            <p :class="SECTION">{{ t('phone.settings.organization') }}</p>
            <div class="space-y-3 rounded-xl border bg-card p-4">
              <div>
                <label class="block text-sm font-medium">{{ t('settingsPage.name') }}<input v-model="F.name" :disabled="!canEdit" :class="[INPUT, 'mt-1.5']" @blur="saveName" /></label>
                <ErrorLine :show="!!errors.name">{{ errors.name }}</ErrorLine>
              </div>
              <div>
                <label for="set-slug" class="block text-sm font-medium">{{ t('settingsPage.address') }}</label>
                <div class="mt-1.5 flex h-9 items-center rounded-md border border-input text-sm shadow-sm"><span class="border-r bg-muted/50 px-2.5 py-2 text-xs text-muted-foreground">{{ t('settingsPage.addressPrefix') }}</span><input id="set-slug" v-model="F.slug" :disabled="!canEdit" autocapitalize="off" autocomplete="off" class="h-full w-0 min-w-0 flex-1 bg-transparent px-2 outline-none disabled:opacity-60" @blur="saveSlug" @keydown.enter.prevent="($event.target as HTMLInputElement).blur()" /></div>
                <ErrorLine :show="!!errors.slug">{{ errors.slug }}</ErrorLine>
              </div>
              <div>
                <button type="button" class="press flex w-full items-center justify-between gap-3 text-left text-sm" :disabled="!canEdit" @click="zoneSheet = true"><span class="text-muted-foreground">{{ t('settingsPage.timezone') }}</span><span class="flex min-w-0 items-center gap-1 font-medium"><span class="min-w-0 break-words">{{ server.timezone }}</span><Icon v-if="canEdit" name="ChevronRight" :size="16" class="shrink-0 text-muted-foreground/60" /></span></button>
                <ErrorLine :show="!!errors.timezone">{{ errors.timezone }}</ErrorLine>
              </div>
            </div>
            <div class="mt-3 divide-y overflow-hidden rounded-xl border bg-card" data-testid="settings-organization">
              <SettingsRow v-if="can('Notifications.manage')" icon="BellRing" :title="t('orgSettings.rules.title')" :sub="rulesLine" data-row="notification-rules" @click="go('/settings/notification-rules')" />
              <SettingsRow icon="Tags" :title="t('orgSettings.statuses.title')" :sub="t('orgSettings.rows.statusesSub')" data-row="statuses" @click="go('/settings/statuses')" />
              <SettingsRow v-if="showLocations" icon="MapPin" :title="t('locations.title')" :sub="t('orgSettings.rows.locationsSub')" data-row="locations" @click="go('/locations')" />
            </div>
          </div>

          <div>
            <p :class="SECTION">{{ t('phone.settings.color') }}</p>
            <div class="rounded-xl border bg-card p-4">
              <AccentPicker id-prefix="settings-acc" :disabled="!canEdit" :model-value="draftAccent ?? accent" @update:model-value="previewAccent" @change="pickAccent" />
              <p class="mt-3 text-xs text-muted-foreground">{{ t('phone.settings.colorNote') }}</p>
              <ErrorLine :show="!!errors['branding.accent']">{{ errors['branding.accent'] }}</ErrorLine>
            </div>
          </div>

          <div>
            <p :class="SECTION">{{ t('settingsPage.security') }}</p>
            <div class="divide-y overflow-hidden rounded-xl border bg-card">
              <div class="px-3.5 py-3">
                <div class="flex items-center gap-3">
                  <span class="min-w-0 flex-1"><span class="block text-sm font-medium">{{ t('settingsPage.require2fa') }}</span><span class="block text-xs text-muted-foreground">{{ t('settingsPage.require2faBody') }}<template v-if="server.users_without_2fa > 0">{{ ' ' }}<span class="font-medium text-foreground" data-testid="twostep-lacking">{{ t('settingsPage.users2fa', { n: server.users_without_2fa }, server.users_without_2fa) }}</span></template></span></span>
                  <Toggle :model-value="server.require_2fa" :label="t('settingsPage.require2fa')" :locked="!canEdit" @update:model-value="save('require_2fa', { require_2fa: $event }, t('settingsPage.require2fa'))" />
                </div>
                <ErrorLine :show="!!errors.require_2fa">{{ errors.require_2fa }}</ErrorLine>
              </div>
              <div class="px-3.5 py-3">
                <span class="block text-sm font-medium">{{ t('settingsPage.timeout') }}</span><span class="mb-2.5 block text-xs text-muted-foreground">{{ t('settingsPage.timeoutBody') }}</span>
                <Seg :model-value="String(server.session_timeout_minutes)" :tabs="timeoutTabs" @update:model-value="canEdit && save('session_timeout_minutes', { session_timeout_minutes: Number($event) }, t('settingsPage.timeout'))" />
                <ErrorLine :show="!!errors.session_timeout_minutes">{{ errors.session_timeout_minutes }}</ErrorLine>
              </div>
              <div class="px-3.5 py-3">
                <span class="block text-sm font-medium">{{ t('settingsPage.appLock') }}</span><span class="mb-2.5 block text-xs text-muted-foreground">{{ t('settingsPage.appLockBody') }}</span>
                <Seg :model-value="String(server.app_lock_minutes)" :tabs="lockTabs" @update:model-value="canEdit && save('app_lock_minutes', { app_lock_minutes: Number($event) }, t('settingsPage.appLock')).then((ok) => ok && orgs.current && (orgs.current.app_lock_minutes = Number($event)))" />
                <ErrorLine :show="!!errors.app_lock_minutes">{{ errors.app_lock_minutes }}</ErrorLine>
              </div>
              <div class="px-3.5 py-3">
                <div class="flex items-center gap-3">
                  <span class="min-w-0 flex-1"><span class="block text-sm font-medium">{{ t('settingsPage.quiet') }}</span><span class="block text-xs text-muted-foreground">{{ t('settingsPage.quietBody') }}</span></span>
                  <Toggle :model-value="quiet.on" :label="t('settingsPage.quiet')" :locked="!canEdit" @update:model-value="saveQuiet({ on: $event })" />
                </div>
                <div v-if="quiet.on" class="mt-3 flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
                  {{ t('settingsPage.from') }}<select :value="quiet.from" :disabled="!canEdit" :aria-label="t('settingsPage.quietFrom')" :class="[INPUT, '!w-24']" @change="saveQuiet({ from: ($event.target as HTMLSelectElement).value })"><option v-for="h in hours" :key="h" :value="h">{{ h }}</option></select>
                  {{ t('settingsPage.to') }}<select :value="quiet.to" :disabled="!canEdit" :aria-label="t('settingsPage.quietTo')" :class="[INPUT, '!w-24']" @change="saveQuiet({ to: ($event.target as HTMLSelectElement).value })"><option v-for="h in hours" :key="h" :value="h">{{ h }}</option></select>
                  <span>{{ server.timezone_abbr ?? server.timezone }}</span>
                </div>
                <ErrorLine :show="!!errors.quiet_hours">{{ errors.quiet_hours }}</ErrorLine>
              </div>
            </div>
          </div>
        </template>

      </div>
    </div>

    <Sheet :open="zoneSheet" :title="t('settingsPage.timezone')" @close="zoneSheet = false">
      <div class="px-4 pb-4">
        <button v-for="z in timezones" :key="z" type="button" role="radio" :aria-checked="server?.timezone === z" :class="['press mb-2 flex w-full items-center gap-3 rounded-xl border px-3.5 py-3 text-left text-sm font-semibold', server?.timezone === z ? 'border-primary bg-primary/10' : '']" @click="pickZone(z)">
          <span class="flex-1">{{ zoneName(z) }}</span><Icon v-if="server?.timezone === z" name="CircleCheck" :size="22" class="text-primary" />
        </button>
      </div>
    </Sheet>
  </div>
</template>
