<script setup lang="ts">
import { webAddress } from '@/app/product'
import { AccentPicker } from '@/components/app/accent-picker'
import { DEFAULT_ACCENT, isAccent, isHexAccent, type AccentTokens } from '@/components/app/accent-swatches'
import { FilePicker } from '@/components/app/media'
import { AccessGate, useTabQuery } from '@/components/app/module-page'
import { RichText } from '@/components/app/rich-text'
import { Skeleton } from '@/components/app/states'
import { toast } from '@/components/app/toast'
import { Field } from '@/components/ui/field'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Icon } from '@/components/ui/icon'
import { Input } from '@/components/ui/input'
import { Select } from '@/components/ui/select'
import { Switch } from '@/components/ui/switch'
import { Tabs } from '@/components/ui/tabs'
import { applyAccent } from '@/app/composables/useAccent'
import { openModal } from '@/app/composables/useModal'
import { ApiError, api } from '@/app/lib/api'
import { payload } from '@/app/lib/payload'
import { orgPath } from '@/app/lib/menus'
import { collectSettingsTabs } from '@/app/modules'
import { useAuthStore } from '@/app/stores/auth'
import { useOrgStore } from '@/app/stores/org'
import { computed, onMounted, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import SlugConfirmDialog from '@/modules/settings/pages/SlugConfirmDialog.vue'
import StatusesTab from '@/modules/settings/pages/StatusesTab.vue'

/*
 * /:org/settings (Configuration > Settings): one page of tabs, the tab in ?tab=. General first (name, address,
 * time zone, branding, color), then the modules' own tabs (defineModule settingsTabs, in their order), then
 * Notifications (quiet hours) and Security last. A tab the user cannot see opens General. Each control saves the moment it
 * changes (text fields on blur) with a "Saved" toast; there is no Save button and no draft (nothing is lost). A failed
 * save puts the last saved value back and shows the reason under the field. Without Settings.edit the page is read-only.
 * GET/PATCH /organization/settings (one key per PATCH), PATCH /organization for the name and the address.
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
const auth = useAuthStore()
const orgs = useOrgStore()
const router = useRouter()

/* the tabs and the one in the link; General is the bare address */
const moduleTabs = collectSettingsTabs()
const visibleModuleTabs = computed(() => moduleTabs.filter((tab) => !tab.permission || auth.can(tab.permission)))
const tabs = computed(() => [
  { value: 'general', label: t('settingsPage.tabs.general') },
  ...visibleModuleTabs.value.map((tab) => ({ value: tab.key, label: t(tab.label) })),
  { value: 'statuses', label: t('settingsPage.tabs.statuses') },
  { value: 'notifications', label: t('settingsPage.tabs.notifications') },
  { value: 'security', label: t('settingsPage.tabs.security') },
])
/* the open tab: a new history entry per tab (Back returns to the last one); an unknown or hidden one opens General */
const tab = useTabQuery(() => tabs.value.map((x) => x.value))
const moduleTab = computed(() => visibleModuleTabs.value.find((x) => x.key === tab.value))

const canEdit = computed(() => auth.can('Settings.edit'))
/** A module tab may name its own edit permission (editPermission); the core tabs need Settings.edit. */
const tabCanEdit = computed(() => (moduleTab.value?.editPermission ? auth.can(moduleTab.value.editPermission) : canEdit.value))
const server = ref<Settings | null>(null) // the last saved state
const S = reactive({ name: '', slug: '', logo: '', footer: '' }) // text fields being edited
const failed = ref(false)
const errors = reactive<Record<string, string>>({})

// Every zone the server knows, "Africa/Dar es Salaam (UTC+03:00)".
const timezones = computed(() => (server.value?.timezones ?? []).map((z) => ({ value: z.value, label: `${z.value.replace(/_/g, ' ')} (UTC${z.offset})` })))
const timeouts = [30, 120, 480].map((value) => ({ value, label: t(`settingsPage.timeouts.${value}`) }))
const appLocks = [0, 1, 5, 15].map((value) => ({ value, label: t(`settingsPage.appLocks.${value}`) }))
const hours = Array.from({ length: 24 }, (_, h) => `${String(h).padStart(2, '0')}:00`).map((value) => ({ value, label: value }))

function adopt(s: Settings) {
  server.value = s
  Object.assign(S, { name: s.name, slug: s.slug, logo: s.branding.logo_media_uuid ?? '', footer: s.branding.email_footer_html ?? '' })
}

async function load() {
  failed.value = false
  try {
    adopt(payload<Settings>(await api('/organization/settings')))
  } catch {
    failed.value = true
  }
}
onMounted(load)

const message = (e: unknown, field: string) => (e instanceof ApiError ? (e.errors?.[field]?.[0] ?? Object.values(e.errors ?? {})[0]?.[0] ?? e.message) : t('settingsPage.saveFailed'))

/** PATCH one key; on failure the saved value comes back and the reason shows under `field`. */
async function save(field: string, body: Record<string, unknown>, what: string, toastOverride?: [string, string, string]): Promise<boolean> {
  errors[field] = ''
  try {
    adopt(payload<Settings>(await api('/organization/settings', { method: 'PATCH', body })))
    if (toastOverride) toast(...toastOverride)
    else toast(t('settingsPage.saved'), t('settingsPage.savedBody', { what }), 'Check')
    return true
  } catch (e) {
    errors[field] = message(e, field.split('.').pop()!)
    if (server.value) adopt(server.value)
    return false
  }
}

/* ---- General */
async function saveName() {
  const name = S.name.trim()
  if (!server.value || name === server.value.name) return
  errors.name = ''
  try {
    await api('/organization', { method: 'PATCH', body: { name } })
    server.value.name = name
    toast(t('settingsPage.saved'), t('settingsPage.savedBody', { what: t('settingsPage.whatName') }), 'Check')
    void orgs.fetchMine(true)
  } catch (e) {
    errors.name = message(e, 'name')
    S.name = server.value.name
  }
}
function askSlug() {
  const next = S.slug.trim()
  if (!server.value || next === server.value.slug) return
  const from = server.value.slug
  const modal = openModal(SlugConfirmDialog, { from, to: next, onConfirm: () => modal.close(true) })
  void modal.result.then(async (ok) => {
    if (!ok) {
      S.slug = from
      return
    }
    errors.slug = ''
    try {
      const res = payload<{ slug: string }>(await api('/organization', { method: 'PATCH', body: { slug: next } }))
      toast(t('settingsPage.saved'), t('settingsPage.savedBody', { what: t('settingsPage.whatSlug') }), 'Check')
      await orgs.fetchMine(true)
      orgs.setCurrent(res.slug)
      await router.replace(orgPath(res.slug, '/settings'))
    } catch (e) {
      errors.slug = message(e, 'slug')
      S.slug = from
    }
  })
}

/* ---- Branding */
const setLogo = (v: string | string[]) => {
  S.logo = String(v || '')
  void save('branding.logo_media_uuid', { branding: { logo_media_uuid: S.logo || null } }, t('settingsPage.whatLogo'))
}
function saveFooter() {
  if (server.value && S.footer !== server.value.branding.email_footer_html) void save('branding.email_footer_html', { branding: { email_footer_html: S.footer } }, t('settingsPage.whatFooter'))
}
function onFooterFocusOut(e: FocusEvent) {
  if (!(e.currentTarget as HTMLElement).contains(e.relatedTarget as Node | null)) saveFooter()
}
/* the organization's accent is the app's accent: a preset or any color, derived and checked.
 * While the owner picks, the app follows live (applyAccent); a deliberate pick saves it for everyone, and the API
 * returns the tokens it derived, which the org store then paints. A failed save puts the saved accent back. */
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
const accentName = computed(() => {
  const name = isHexAccent(accent.value) ? accent.value.toUpperCase() : t(`accentSwatches.${accent.value}`)
  return accent.value === DEFAULT_ACCENT ? t('settingsPage.colorDefault', { name }) : name
})

/* ---- Notifications */
const quiet = computed(() => server.value?.quiet_hours ?? { on: true, from: '20:00', to: '07:00' })
const saveQuiet = (patch: Partial<Settings['quiet_hours']>) => save('quiet_hours', { quiet_hours: { ...quiet.value, ...patch } }, t('settingsPage.quiet'))
const zoneLabel = computed(() => server.value?.timezone_abbr ?? server.value?.timezone ?? '')
</script>

<template>
  <AccessGate>
    <div :class="['mx-auto grid grid-cols-[minmax(0,1fr)] gap-3', moduleTab?.wide ? 'max-w-[1000px]' : 'max-w-[820px]']">
      <div>
        <h2 class="text-xl font-semibold tracking-tight">{{ t('settingsPage.title') }}</h2>
        <p class="text-sm text-muted-foreground">{{ t('settingsPage.subtitle', { org: orgs.current?.name ?? '' }) }}</p>
      </div>
      <Tabs v-model="tab" :items="tabs" wrap />
      <p v-if="!tabCanEdit" class="flex items-center gap-2 rounded-lg border bg-muted/60 p-3 text-sm text-muted-foreground"><Icon name="Lock" :size="15" />{{ t('settingsPage.readOnly') }}</p>

      <!-- a module's own tab draws its own cards -->
      <fieldset v-if="moduleTab" :key="moduleTab.key" :disabled="!tabCanEdit" class="grid min-w-0 gap-3">
        <component :is="moduleTab.component" :read-only="!tabCanEdit" />
      </fieldset>

      <Transition v-else name="xfade" mode="out-in">
        <div v-if="failed" class="flex items-center gap-3 rounded-xl border border-destructive/40 bg-destructive/5 p-3 text-sm"><Icon name="CircleAlert" :size="16" class="text-destructive" /><span class="flex-1">{{ t('settingsPage.loadFailed') }}</span><Button size="sm" variant="outline" @click="load">{{ t('settingsPage.retry') }}</Button></div>
        <div v-else-if="!server" class="grid gap-3" role="status"><Skeleton v-for="n in 3" :key="n" class="h-40 rounded-xl" /></div>
        <fieldset v-else :key="tab" :disabled="!canEdit" class="grid min-w-0 gap-3 disabled:opacity-70">
          <template v-if="tab === 'general'">
            <Card class="kpi">
              <div class="grid gap-4 p-4 sm:p-5">
                <h3 class="font-semibold">{{ t('settingsPage.general') }}</h3>
                <div class="grid gap-3 sm:grid-cols-2">
                  <Field id="w-n" :label="t('settingsPage.name')" :error="errors.name"><Input v-model="S.name" @blur="saveName" /></Field>
                  <div class="grid gap-1.5">
                    <label for="w-s" class="text-sm font-medium">{{ t('settingsPage.address') }}</label>
                    <div class="flex h-9 items-center rounded-md border border-input text-sm shadow-sm"><span class="border-r bg-muted/50 px-2.5 py-2 text-xs text-muted-foreground">{{ webAddress() }}</span><input id="w-s" v-model="S.slug" class="h-full w-0 min-w-0 flex-1 bg-transparent px-2 outline-none" @blur="askSlug" @keydown.enter.prevent="($event.target as HTMLInputElement).blur()" /></div>
                    <p v-if="errors.slug" class="text-xs text-destructive">{{ errors.slug }}</p>
                  </div>
                  <Field class="sm:col-span-2" :label="t('settingsPage.timezone')" :error="errors.timezone"><Select :aria-label="t('settingsPage.timezone')" :model-value="server.timezone" :options="timezones" @update:model-value="(v) => save('timezone', { timezone: v }, t('settingsPage.whatTimezone'))" /></Field>
                </div>
              </div>
            </Card>

            <Card class="kpi" style="animation-delay: 40ms">
              <div class="grid gap-4 p-4 sm:p-5">
                <div><h3 class="font-semibold">{{ t('settingsPage.branding') }}</h3><p class="text-sm text-muted-foreground">{{ t('settingsPage.brandingBody') }}</p></div>
                <Field :error="errors['branding.logo_media_uuid']">
                  <FilePicker :model-value="S.logo" accept="image" :max-size="2" :label="t('settingsPage.logo')" :help="t('settingsPage.logoHelp')" @update:model-value="setLogo" />
                </Field>
                <Field :error="errors['branding.email_footer_html']" @focusout="onFooterFocusOut">
                  <RichText v-model="S.footer" :label="t('settingsPage.footer')" :max="400" :placeholder="t('settingsPage.footerPlaceholder')" :help="t('settingsPage.footerHelp')" />
                </Field>
              </div>
            </Card>

            <Card class="kpi" style="animation-delay: 60ms">
              <div class="p-4 sm:p-5">
                <h3 class="font-semibold">{{ t('settingsPage.color') }}</h3>
                <p class="text-sm text-muted-foreground">{{ t('settingsPage.colorBody', { org: orgs.current?.name ?? '' }) }}</p>
                <AccentPicker class="mt-3" id-prefix="settings-acc" :model-value="draftAccent ?? accent" @update:model-value="previewAccent" @change="pickAccent" />
                <p class="mt-3 text-xs text-muted-foreground">{{ accentName }}</p>
                <p v-if="errors['branding.accent']" class="mt-2 text-xs text-destructive">{{ errors['branding.accent'] }}</p>
              </div>
            </Card>
          </template>

          <StatusesTab v-else-if="tab === 'statuses'" :read-only="!canEdit" />

          <Card v-else-if="tab === 'notifications'" class="kpi">
            <div class="grid gap-3 p-4 sm:p-5">
              <div class="flex items-start justify-between gap-6">
                <div><label for="w-quiet" class="text-sm font-medium">{{ t('settingsPage.quiet') }}</label><p class="mt-1 text-sm text-muted-foreground">{{ t('settingsPage.quietBody') }}</p></div>
                <Switch id="w-quiet" :model-value="quiet.on" @update:model-value="(v) => saveQuiet({ on: v })" />
              </div>
              <div v-if="quiet.on" class="flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
                {{ t('settingsPage.from') }}<div class="w-24"><Select size="sm" :aria-label="t('settingsPage.quietFrom')" :aria-invalid="errors.quiet_hours ? 'true' : undefined" :model-value="quiet.from" :options="hours" @update:model-value="(v) => saveQuiet({ from: String(v) })" /></div>{{ t('settingsPage.to') }}<div class="w-24"><Select size="sm" :aria-label="t('settingsPage.quietTo')" :aria-invalid="errors.quiet_hours ? 'true' : undefined" :model-value="quiet.to" :options="hours" @update:model-value="(v) => saveQuiet({ to: String(v) })" /></div><span>{{ zoneLabel }}</span>
              </div>
              <p v-if="errors.quiet_hours" class="text-xs text-destructive">{{ errors.quiet_hours }}</p>
            </div>
          </Card>

          <Card v-else-if="tab === 'security'" class="kpi">
            <div class="p-4 sm:p-5">
              <h3 class="font-semibold">{{ t('settingsPage.security') }}</h3>
              <div class="mt-1 divide-y">
                <div class="flex items-start justify-between gap-6 py-3">
                  <div><label for="w-2fa" class="text-sm font-medium">{{ t('settingsPage.require2fa') }}</label><p class="mt-1 text-sm text-muted-foreground">{{ t('settingsPage.require2faBody') }}<template v-if="server.users_without_2fa > 0">{{ ' ' }}{{ t('settingsPage.users2fa', { n: server.users_without_2fa }, server.users_without_2fa) }}</template></p><p v-if="errors.require_2fa" class="mt-1 text-xs text-destructive">{{ errors.require_2fa }}</p></div>
                  <Switch id="w-2fa" :model-value="server.require_2fa" @update:model-value="(v) => save('require_2fa', { require_2fa: v }, t('settingsPage.require2fa'))" />
                </div>
                <div class="flex items-start justify-between gap-6 py-3">
                  <div><span class="text-sm font-medium">{{ t('settingsPage.timeout') }}</span><p class="mt-1 text-sm text-muted-foreground">{{ t('settingsPage.timeoutBody') }}</p><p v-if="errors.session_timeout_minutes" class="mt-1 text-xs text-destructive">{{ errors.session_timeout_minutes }}</p></div>
                  <div class="w-36"><Select size="sm" :aria-label="t('settingsPage.timeout')" :aria-invalid="errors.session_timeout_minutes ? 'true' : undefined" :model-value="server.session_timeout_minutes" :options="timeouts" align="end" @update:model-value="(v) => save('session_timeout_minutes', { session_timeout_minutes: Number(v) }, t('settingsPage.timeout'))" /></div>
                </div>
                <div class="flex items-start justify-between gap-6 py-3">
                  <div><span class="text-sm font-medium">{{ t('settingsPage.appLock') }}</span><p class="mt-1 text-sm text-muted-foreground">{{ t('settingsPage.appLockBody') }}</p><p v-if="errors.app_lock_minutes" class="mt-1 text-xs text-destructive">{{ errors.app_lock_minutes }}</p></div>
                  <div class="w-36"><Select size="sm" :aria-label="t('settingsPage.appLock')" :aria-invalid="errors.app_lock_minutes ? 'true' : undefined" :model-value="server.app_lock_minutes" :options="appLocks" align="end" @update:model-value="(v) => save('app_lock_minutes', { app_lock_minutes: Number(v) }, t('settingsPage.appLock'))" /></div>
                </div>
              </div>
            </div>
          </Card>
        </fieldset>
      </Transition>
    </div>
  </AccessGate>
</template>
