<script setup lang="ts">
import { backend, has } from '@/app/backend'
import { hasModule, modules } from '@/app/modules'
import { profileRows, type ProfileRow, type ProfileSection } from '@/app/extensions'
import { refreshState, unsentCount } from '@/app/sync/sync'
import { signOutOfThisPhone } from '@/app/lib/signOut'
import { lock, lockNow, startChangingPin } from '@/app/lock/lock'
import { ON_PHONE } from '@/app/lib/thisPhone'
import { Icon } from '@/components/ui/icon'
import { toast } from '@/components/app/toast'
import { useTheme, type ThemePreference } from '@/app/composables/useTheme'
import { APP_BUILD, APP_VERSION, IS_APP } from '@/app/lib/native'
import { appVersion, updateCheck, updateState, updater } from '@/app/lib/appUpdate'
import { appBundle, checkBundle, resetToInstalled } from '@/app/lib/appBundle'
import { bundleStep } from '@/app/lib/updatesView'
import { enablePush, push, refreshPush } from '@/app/lib/push'
import { useNotificationsStore } from '@/app/stores/notifications'
import { useOrgStore } from '@/app/stores/org'
import { computed, defineAsyncComponent, onBeforeUnmount, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import { ask } from '@/app/lib/confirm'
import { go } from '@/app/lib/nav'
import { useMe } from '@/app/lib/session'
import { languages } from '@/app/i18n'
import { LANGS, savedLang, setLang, type Lang } from '@/app/lib/systemLang'
import Btn from '@/components/ui/Btn.vue'
import Header from '@/components/ui/Header.vue'
import Pill from '@/components/ui/Pill.vue'
import Seg from '@/components/ui/Seg.vue'
import SettingsRow from '@/components/ui/SettingsRow.vue'
import Sheet from '@/components/ui/Sheet.vue'
import { AppLogSheet } from '@/components/app/phone-app'
import { allowReports, reports } from '@/app/device/reports'
import { APP_NAME } from '@/app/lib/thisPhone'
import Toggle from '@/components/ui/Toggle.vue'
import { readHealth, type HealthCheck } from '@/app/device/health'
import { healthSources } from '@/app/device/healthSources'

/*
 * Profile (prototype Profile, SetRow, PhoneSheets): who is signed in and in which organization; Notifications (the
 * feed and what reaches you); Approvals (Delegations: who approves for you); Account (Your details and Password, sheets of the Auth module); Look (theme, language);
 * Security (Two-step verification and Trusted devices, the Auth module's pages); This phone (notifications on this
 * phone, version and Updates); Switch organization; Sign out. Asking for push is AppNotifsAsk; offering updates is
 * AppUpdateOffer. The account rows need the server (the Auth module is not there on the phone alone) and a backend
 * that serves the account; two-step and trusted devices also its twoFactor capability.
 * Not on the phone because nothing is behind it: "View as Rehema".
 */
const { t, te } = useI18n()
const { auth, initials, name, email, can } = useMe()
/* its rows have keys: other modules hide them and add their own at the end of a section (extendModule('Profile', { rows })) */
const declared = profileRows(modules, can)
const shows = (key: string) => !declared.hide.has(key)
const added = (section: ProfileSection) => declared.add.filter((r) => r.section === section)
function openRow(r: ProfileRow) {
  if (r.to) go(r.to)
  else void r.run?.()
}
/* updates are the PhoneReleases module's: a product that replaces it has none */
const updatesOn = hasModule('PhoneReleases')
const orgs = useOrgStore()
const notifs = useNotificationsStore()
const router = useRouter()
const { preference, setTheme } = useTheme()

const themes = computed(() => (['light', 'dark', 'system'] as const).map((id) => ({ id, label: t(`shell.theme.${id}`) })))

/* language */
const langSheet = ref(false)
const lang = ref<Lang>(savedLang())
const langName = (l: Lang) => languages.find((x) => x.code === l)?.name ?? l
function pickLang(l: Lang) {
  lang.value = l
  setLang(l)
  langSheet.value = false
  // kept on the profile too, so the website speaks it (an app with no server keeps it on this phone only)
  if (!ON_PHONE) void backend().saveLanguage?.(l)?.catch(() => undefined)
}

/* notifications on this phone */
const pushBusy = ref(false)
const refreshSoon = () => void refreshPush()
async function turnOn() {
  pushBusy.value = true
  try {
    const was = push.permission
    const state = await enablePush()
    if (state === 'granted') toast(t('phoneApp.notifs.on'), t('phoneApp.notifs.onBody'), 'BellRing')
    else toast(t('phoneApp.notifs.refused'), was === 'denied' ? t('phoneApp.notifs.settings') : t('phoneApp.notifs.refusedBody'), 'BellOff')
  } finally {
    pushBusy.value = false
  }
}

/* updates: the row opens the update page, which checks as it opens; the row says where things stand */
const product = computed(() => t('shell.brand'))
const bundle = computed(() => bundleStep(!!updateState.value || updater.phase !== 'idle', appBundle))
const updateSub = computed(() =>
  updater.phase === 'downloading' ? t('phoneApp.downloading', { n: updater.percent })
  : bundle.value === 'available' ? t('phoneApp.bundle.availableN', { n: appBundle.offer?.number ?? 0 })
  : bundle.value === 'downloading' ? t('phoneApp.bundle.downloadingN', { n: appBundle.offer?.number ?? 0, p: appBundle.percent })
  : bundle.value === 'ready' ? t('phoneApp.bundle.readyN', { n: appBundle.offer?.number ?? 0 })
  : bundle.value === 'rollback' ? t('phoneApp.bundle.rollbackTitle')
  : bundle.value === 'failed' ? t('phoneApp.bundle.failed')
  : updateState.value === 'available' ? t('phone.profile.updatesReady', { product: product.value, v: appVersion.latest })
  : updateState.value === 'required' ? t('phone.profile.updateNeeded')
  : updateCheck.result === 'ok' ? t('phone.profile.updatesCurrent', { product: product.value })
  : t('phone.profile.updatesSub', { product: product.value }))

/** the version, and the bundle update running on it ("1.2.0 (12) · update 2"). */
const versionLabel = computed(() => {
  const v = APP_BUILD ? `${APP_VERSION} (${APP_BUILD})` : APP_VERSION
  return appBundle.installed > 0 ? `${v} · ${t('phoneApp.bundle.label', { n: appBundle.installed })}` : v
})
/** back to the APK's own files, after asking (the app restarts). */
async function returnToInstalled() {
  if (await ask({ title: t('phoneApp.bundle.reset'), text: t('phoneApp.bundle.resetConfirm', { v: APP_VERSION }), action: t('phoneApp.bundle.restart') })) await resetToInstalled()
}

onMounted(() => {
  void checkBundle()
  // the row counts the modules' checks that need attention
  if (IS_APP) void readHealth(healthSources(), t).then((r) => (health.value = r.checks)).catch(() => undefined)
  if (!ON_PHONE) void refreshPush()
  document.addEventListener('visibilitychange', refreshSoon)
})
onBeforeUnmount(() => document.removeEventListener('visibilitychange', refreshSoon))

/* the database viewer, in a debug build only (APP_DEBUG=true baked in as VITE_DEBUG; never in a release) */
const DEBUG_BUILD = import.meta.env.DEV || import.meta.env.VITE_DEBUG === '1'
// loaded only in a debug build, so a release bundle does not carry it
const DatabaseViewerSheet = DEBUG_BUILD ? defineAsyncComponent(() => import('./DatabaseViewerSheet.vue')) : null
const viewerOpen = ref(false)
const health = ref<HealthCheck[]>([])
const healthNeeds = computed(() => health.value.filter((h) => !h.ok).length)
const healthSub = computed(() => (healthNeeds.value ? t('phone.health.rowNeeds', { n: healthNeeds.value }, healthNeeds.value) : t('phone.health.rowOk', { product: t('shell.brand') })))
const logOpen = ref(false)

async function signOut() {
  // sync mode: changes not yet on the server would be lost; say so, and offer to stay
  await refreshState().catch(() => undefined)
  const n = unsentCount()
  const yes = n
    ? await ask({ title: t('phone.sync.unsentTitle', { n }, n), text: t('phone.sync.unsentText'), action: t('phone.sync.signOutAnyway'), tone: 'destructive', cancel: t('phone.profile.stay') })
    : await ask({ title: t('phone.profile.signOutTitle'), text: t('phone.profile.signOutText'), action: t('shell.userMenu.signOut'), tone: 'destructive', cancel: t('phone.profile.stay') })
  if (!yes) return
  await signOutOfThisPhone(router)
  toast(t('shell.signedOut'), '', 'LogOut')
}
const roleLabel = computed(() => {
  const r = orgs.current?.role
  // a product's own main role shows its name
  return r ? (te(`auth.roles.${r}`) ? t(`auth.roles.${r}`) : (orgs.current?.role_name ?? r)) : ''
})
const SECTION = 'mb-1.5 px-2 text-[11px] font-semibold uppercase tracking-wider text-muted-foreground'

/* the user's own account: its sheets load only when opened */
const accountOn = hasModule('Auth') && !!backend().account
const securityOn = accountOn && has('twoFactor')
const DetailsSheet = accountOn ? defineAsyncComponent(() => import('@/modules/auth/screens/DetailsSheet.vue')) : null
const PasswordSheet = accountOn ? defineAsyncComponent(() => import('@/modules/auth/screens/PasswordSheet.vue')) : null
const accountSheet = ref<'' | 'details' | 'password'>('')
const devices = ref<number | null>(null)
onMounted(() => {
  if (securityOn && shows('trustedDevices')) void backend().account!.trustedDevices().then((d) => (devices.value = d.length)).catch(() => undefined)
})
// one organization per account (capability organizations off): nothing to switch to
const canSwitch = has('organizations')
</script>

<template>
  <div class="flex min-h-0 flex-1 flex-col">
    <Header :title="t('shell.userMenu.profile')" pushed hide-search />
    <div class="scroll min-h-0 flex-1 overflow-y-auto">
      <!-- the first card overlaps the top's lower edge -->
      <div class="top px-4 pb-14 pt-5" data-testid="profile-top">
        <div class="flex items-center gap-4">
          <span class="grid h-16 w-16 shrink-0 place-items-center rounded-full bg-white/15 text-2xl font-bold">{{ initials }}</span>
          <div class="min-w-0"><p class="break-words text-xl font-bold leading-tight">{{ name }}</p><p class="break-words text-sm text-white/75">{{ email || auth.user?.phone }}</p></div>
        </div>
        <div class="mt-3 flex flex-wrap gap-1.5"><span v-if="roleLabel" class="top-chip">{{ roleLabel }}</span><span class="top-chip">{{ orgs.current?.name }}</span></div>
      </div>
      <div class="relative -mt-10 space-y-4 p-3 pb-8 [&>*:first-child>p:first-child]:sr-only">

        <div v-if="!ON_PHONE">
          <p :class="SECTION">{{ t('phone.profile.alerts') }}</p>
          <div class="divide-y overflow-hidden rounded-xl border bg-card">
            <SettingsRow v-if="shows('notifications') && can('Notifications.list')" icon="Bell" :title="t('phone.drawer.items.notifications')" :sub="notifs.unread ? t('phone.profile.newN', { n: notifs.unread }) : t('phone.profile.allRead')" @click="go('/notifications')" />
            <SettingsRow v-if="shows('notificationSettings')" icon="BellRing" :title="t('phone.drawer.items.notificationSettings')" :sub="t('phone.profile.whatReaches')" @click="go('/notification-settings')" />
            <SettingsRow v-for="r in added('alerts')" :key="r.key" :icon="r.icon" :title="t(r.title)" :sub="r.sub?.()" :data-row="r.key" @click="openRow(r)" />
          </div>
        </div>

        <div v-if="accountOn && (shows('details') || shows('password'))" data-testid="account-section">
          <p :class="SECTION">{{ t('account.profile.section') }}</p>
          <div class="divide-y overflow-hidden rounded-xl border bg-card">
            <SettingsRow v-if="shows('details')" icon="UserRound" :title="t('account.profile.details')" :sub="t('account.profile.detailsSub')" data-row="details" @click="accountSheet = 'details'" />
            <SettingsRow v-if="shows('password')" icon="KeyRound" :title="t('account.profile.password')" :sub="t('account.profile.passwordSub')" data-row="password" @click="accountSheet = 'password'" />
          </div>
        </div>

        <div v-if="!ON_PHONE && hasModule('Approvals') && shows('delegations')">
          <p :class="SECTION">{{ t('phone.usersAndApprovals.profile.approvals') }}</p>
          <div class="divide-y overflow-hidden rounded-xl border bg-card">
            <SettingsRow icon="Forward" :title="t('phone.usersAndApprovals.delegations.title')" :sub="t('phone.usersAndApprovals.profile.delegationsSub')" data-row="delegations" @click="go('/delegations')" />
          </div>
        </div>

        <div>
          <p :class="SECTION">{{ t('phone.profile.look') }}</p>
          <div v-if="shows('theme')" class="rounded-xl border bg-card p-4">
            <p class="mb-2.5 flex items-center gap-2 text-sm font-medium"><Icon name="SunMoon" :size="18" class="text-muted-foreground" />{{ t('shell.theme.label') }}</p>
            <Seg :model-value="preference" :tabs="themes" @update:model-value="setTheme($event as ThemePreference)" />
          </div>
          <div v-if="(LANGS.length > 1 && shows('language')) || added('look').length" class="mt-2 divide-y overflow-hidden rounded-xl border bg-card"><SettingsRow v-if="LANGS.length > 1 && shows('language')" icon="Languages" :title="t('phone.profile.language')" :value="langName(lang)" @click="langSheet = true" />
            <SettingsRow v-for="r in added('look')" :key="r.key" :icon="r.icon" :title="t(r.title)" :sub="r.sub?.()" :data-row="r.key" @click="openRow(r)" /></div>
        </div>

        <div v-if="!ON_PHONE && (securityOn || added('security').length)">
          <p :class="SECTION">{{ t('phone.profile.security') }}</p>
          <div class="divide-y overflow-hidden rounded-xl border bg-card">
            <SettingsRow v-if="shows('twoStep') && securityOn" icon="ShieldCheck" :title="t('account.profile.twoStep')" :sub="auth.twoFactorOn ? t('account.how.app') : t('account.how.email')" :value="t('account.profile.on')" data-row="twoStep" @click="go('/profile/two-step')" />
            <SettingsRow v-if="shows('trustedDevices') && securityOn" icon="Smartphone" :title="t('account.profile.devices')" :sub="t('account.profile.devicesSub')" :value="devices === null ? '' : String(devices)" data-row="trustedDevices" @click="go('/profile/trusted-devices')" />
            <SettingsRow v-for="r in added('security')" :key="r.key" :icon="r.icon" :title="t(r.title)" :sub="r.sub?.()" :data-row="r.key" @click="openRow(r)" />
          </div>
        </div>

        <div>
          <p :class="SECTION">{{ t('phone.profile.thisPhone') }}</p>
          <div class="divide-y overflow-hidden rounded-xl border bg-card">
            <SettingsRow v-if="shows('push') && IS_APP && push.available && !ON_PHONE" plain icon="Smartphone" :title="t('phoneApp.notifs.thisPhone')" :sub="push.permission === 'granted' ? t('phoneApp.notifs.isOn', { product: t('shell.brand') }) : t('phoneApp.notifs.isOff')">
              <Pill v-if="push.permission === 'granted'" tone="success">{{ t('phoneApp.notifs.badgeOn') }}</Pill>
              <Btn v-else size="md" :disabled="pushBusy" @click="turnOn">{{ t('phoneApp.notifs.turnOn') }}</Btn>
            </SettingsRow>
            <SettingsRow v-if="shows('lock') && !ON_PHONE" icon="Lock" :title="t('phone.lock.row')" :sub="lock.minutes ? t('phone.lock.rowOn', { org: orgs.current?.name ?? '', n: lock.minutes }, lock.minutes) : t('phone.lock.rowOff')" no-chev data-testid="lock-row" />
            <SettingsRow v-if="shows('lockChange') && lock.minutes && lock.hasPin" icon="KeyRound" :title="t('phone.lock.change')" data-testid="lock-change" @click="startChangingPin" />
            <SettingsRow v-if="shows('lockNow') && lock.minutes && lock.hasPin" icon="LockKeyhole" :title="t('phone.lock.now')" no-chev data-testid="lock-now" @click="lockNow" />
            <SettingsRow v-if="shows('health') && IS_APP" icon="HeartPulse" :title="t('phone.health.row')" :sub="healthSub" data-testid="health-row" @click="go('/background-health')" />
            <SettingsRow v-if="shows('log')" icon="ScrollText" :title="t('phone.log.row')" :sub="t(reports.mode === 'manual' ? 'phone.log.rowSub' : 'phone.log.rowSubReports')" data-testid="app-log-row" @click="logOpen = true" />
            <!-- how errors leave this phone is always said, whatever rows a product hides -->
            <SettingsRow v-if="reports.mode === 'ask'" plain icon="Send" :title="t('phone.reports.row')" :sub="reports.on ? t('phone.reports.on', { app: APP_NAME }) : t('phone.reports.off')" data-testid="reports-row">
              <Toggle :model-value="reports.on" :label="t('phone.reports.row')" @update:model-value="allowReports" />
            </SettingsRow>
            <SettingsRow v-else-if="reports.mode === 'automatic'" plain icon="Send" :title="t('phone.reports.automaticRow')" :sub="t('phone.reports.automatic', { app: APP_NAME })" data-testid="reports-row" />
            <SettingsRow v-if="shows('version')" icon="Info" :title="t('phone.profile.version')" :value="versionLabel" :sub="appBundle.installed > 0 ? appBundle.installedNotes.join(' · ') : ''" no-chev />
            <SettingsRow v-if="shows('debug') && DEBUG_BUILD" icon="Database" :title="t('phone.debug.title')" :sub="t('phone.debug.rowSub')" @click="viewerOpen = true" />
            <SettingsRow v-if="shows('design') && DEBUG_BUILD && hasModule('Design')" icon="Palette" :title="t('phone.debug.design')" :sub="t('phone.debug.designSub')" data-testid="design-row" @click="go('/design')" />
            <SettingsRow v-if="shows('updates') && updatesOn" icon="Download" :title="t('phone.profile.updates')" :sub="updateSub" :value="updateState || bundle === 'available' || bundle === 'ready' || bundle === 'rollback' ? t('phone.profile.new') : ''" data-testid="updates-row" @click="go('/update')" />
            <SettingsRow v-if="shows('bundleReset') && appBundle.installed > 0 && !appBundle.rollback" icon="Undo2" :title="t('phoneApp.bundle.reset')" :sub="t('phoneApp.bundle.resetSub', { v: APP_VERSION })" data-testid="bundle-reset" @click="returnToInstalled" />
            <SettingsRow v-if="shows('help')" icon="LifeBuoy" :title="t('phone.help.title')" :sub="t('phone.help.rowSub')" data-testid="help-row" @click="go('/help')" />
            <SettingsRow v-if="shows('licenses')" icon="Scale" :title="t('phone.licenses.title')" :sub="t('phone.licenses.rowSub', { product: t('shell.brand') })" data-testid="licenses-row" @click="go('/licenses')" />
            <SettingsRow v-for="r in added('thisPhone')" :key="r.key" :icon="r.icon" :title="t(r.title)" :sub="r.sub?.()" :data-row="r.key" @click="openRow(r)" />
          </div>
        </div>

        <div v-if="!ON_PHONE" class="divide-y overflow-hidden rounded-xl border bg-card">
          <SettingsRow v-if="shows('switchOrganization') && canSwitch" icon="Building2" :title="t('phone.profile.switchOrganization')" :sub="orgs.current?.name" @click="router.push('/orgs')" />
          <SettingsRow v-if="shows('signOut') && !ON_PHONE" icon="LogOut" :title="t('shell.userMenu.signOut')" danger no-chev @click="signOut" />
            <SettingsRow v-for="r in added('account')" :key="r.key" :icon="r.icon" :title="t(r.title)" :sub="r.sub?.()" :data-row="r.key" @click="openRow(r)" />
        </div>
      </div>
    </div>

    <component :is="DatabaseViewerSheet" v-if="DatabaseViewerSheet" :open="viewerOpen" @close="viewerOpen = false" />
    <Sheet :open="langSheet" :title="t('phone.profile.language')" @close="langSheet = false">
      <div class="px-4 pb-4">
        <button v-for="l in LANGS" :key="l" type="button" role="radio" :aria-checked="lang === l" :class="['press mb-2 flex w-full items-center gap-3 rounded-xl border px-3.5 py-3 text-left text-sm font-semibold', lang === l ? 'border-primary bg-primary/10' : '']" @click="pickLang(l)">
          <span class="flex-1">{{ langName(l) }}</span><Icon v-if="lang === l" name="CircleCheck" :size="22" class="text-primary" />
        </button>
      </div>
    </Sheet>
    <AppLogSheet :open="logOpen" @close="logOpen = false" />
    <component :is="DetailsSheet" v-if="DetailsSheet" :open="accountSheet === 'details'" @close="accountSheet = ''" />
    <component :is="PasswordSheet" v-if="PasswordSheet" :open="accountSheet === 'password'" @close="accountSheet = ''" />
  </div>
</template>
