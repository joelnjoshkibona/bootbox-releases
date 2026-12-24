<script setup lang="ts">
import PageTransition from '@/app/motion/PageTransition.vue'
import { AppUpdateOffer } from '@/components/app/phone-app'
import { setOfferOpener } from '@/app/lib/appUpdate'
import { appBundle } from '@/app/lib/appBundle'
import { AppBundleReady } from '@/components/app/phone-app'
import { registerPush, shouldAskAboutPush, takeTappedLink, unregisterPush } from '@/app/lib/push'
import { useNotificationsStore } from '@/app/stores/notifications'
import { onBeforeUnmount, onMounted, watch } from 'vue'
import { RouterView, useRoute, useRouter } from 'vue-router'
import { AppNotifsAsk } from '@/components/app/phone-app'
import { openModal } from '@/app/composables/useModal'
import { go } from '@/app/lib/nav'
import Drawer from '@/components/ui/Drawer.vue'
import NetBar from '@/components/ui/NetBar.vue'
import { CrashNotice, ReportsAsk } from '@/components/app/phone-app'
import SearchView from '@/components/ui/SearchView.vue'
import FormHost from '@/app/layout/FormHost.vue'
import TabBar from '@/components/ui/TabBar.vue'
import FirstSync from '@/app/sync/FirstSync.vue'
import LockView from '@/app/lock/LockView.vue'
import { configureLock } from '@/app/lock/lock'
import { useOrgStore } from '@/app/stores/org'
import { startSyncing } from '@/app/sync/sync'
import { syncReminders } from '@/app/device/remindersSync'
import { ON_PHONE } from '@/app/lib/thisPhone'

/**
 * Everything around a page once someone is in an organization (phone kit shell): the page, the bottom bar on the four
 * tab pages, the drawer, the search, the strip for no signal and the update offer. It also keeps the alerts count
 * fresh, registers this phone for push and opens the page of a tapped notification.
 */
const route = useRoute()
const router = useRouter()
const notifs = useNotificationsStore()
const orgs = useOrgStore()
// the organization's lock setting, now and whenever it changes (Settings)
watch(() => orgs.current?.app_lock_minutes ?? 0, (minutes) => void configureLock(minutes), { immediate: true })
let poll: ReturnType<typeof setInterval> | null = null
let offer: ReturnType<typeof openModal> | null = null
let ready = false
let bundleCard: ReturnType<typeof openModal> | null = null
/** once a bundle is out (or downloaded and waiting), say so once per launch, opening the Updates page (never over another card). */
function offerRestart() {
  if (!ready || offer || bundleCard || (appBundle.phase !== 'available' && appBundle.phase !== 'ready') || appBundle.later) return
  bundleCard = openModal(AppBundleReady, {}, { onClose: () => (bundleCard = null) })
}
watch(() => [appBundle.phase, appBundle.later], offerRestart)

async function openTapped() {
  const link = await takeTappedLink()
  if (link) void router.push(link)
}
const onShow = () => {
  if (document.visibilityState === 'visible') {
    void openTapped()
    void notifs.load().catch(() => undefined)
    void syncReminders()
  }
}
onMounted(async () => {
  startSyncing() // sync mode: send and bring changes when there is signal (nothing in the other modes)
  void syncReminders() // B5: each module's reminders go to Android's alarms
  if (!ON_PHONE) {
    // on the phone (no server): no notifications, push or tapped links
    void notifs.load().catch(() => undefined)
    poll = setInterval(() => void notifs.load().catch(() => undefined), 60_000)
    document.addEventListener('visibilitychange', onShow)
    await registerPush()
    await openTapped()
    // the update offer waits for the notifications question when that is asked first: one card at a time.
    if (shouldAskAboutPush()) await openModal(AppNotifsAsk, {}).result
  }
  // the offer is registered in every data mode (an app with no server still updates, from its download page).
  setOfferOpener(() => {
    if (offer) return
    offer = openModal(AppUpdateOffer, { onUpdate: () => void go('/update', { go: '1' }) }, { onClose: () => ((offer = null), offerRestart()) })
  })
  ready = true
  offerRestart()
})
onBeforeUnmount(() => {
  setOfferOpener(null)
  if (poll) clearInterval(poll)
  document.removeEventListener('visibilitychange', onShow)
})
defineExpose({ unregisterPush })
</script>

<template>
  <div class="relative flex min-h-0 flex-1 flex-col">
    <NetBar />
    <CrashNotice />
    <ReportsAsk />
    <main class="relative flex min-h-0 flex-1 flex-col overflow-x-clip">
      <RouterView v-slot="{ Component, route: r }"><PageTransition><component :is="Component" :key="r.path" /></PageTransition></RouterView>
    </main>
    <TabBar v-if="route.meta.tab" />
    <Drawer />
    <SearchView />
    <FormHost />
    <FirstSync />
    <LockView />
  </div>
</template>
