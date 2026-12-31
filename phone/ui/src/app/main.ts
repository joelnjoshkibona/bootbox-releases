import '@fontsource/geist/400.css'
import '@fontsource/geist/500.css'
import '@fontsource/geist/600.css'
import '@fontsource/geist/700.css'
import '@fontsource/geist-mono/400.css'
import '@fontsource/geist-mono/500.css'
import '@/app/styles/phone.css'

import { createPinia } from 'pinia'
import { createApp } from 'vue'
import { startAppLog } from '@/app/device/log'
import { startReports } from '@/app/device/reports'
import { startInsets } from '@/app/device/insets'
import { startKeyboard } from '@/app/device/keyboard'
import { startAppVersionChecks } from '@/app/lib/appUpdate'
import { startBundleChecks } from '@/app/lib/appBundle'
import { startRemoveOrAsk } from '@/app/lib/removeOrAsk'
import { startSayRefused } from '@/app/lib/sayRefused'
import { startSaveOrAsk } from '@/app/lib/saveOrAsk'
import App from './App.vue'
import { i18n } from './i18n'
import { router } from './router'
import { hasModule } from './modules'

// B4: the log first (so everything after it is recorded), then the bars and the keyboard
startAppLog()
// the page by its name or pattern, never its ids
startReports(() => String(router.currentRoute.value.name ?? router.currentRoute.value.matched.at(-1)?.path ?? ''))
startInsets()
startKeyboard()
// a delete, or a save, that waits for approval is asked for, from any screen
startRemoveOrAsk()
startSaveOrAsk()
startSayRefused()

createApp(App).use(createPinia()).use(router).use(i18n).mount('#app')

// the app asks for its latest and minimum version shortly after launch (8 s, so the screens read first) and every hour;
// each update check is followed by the bundle update's (appBundle.ts). Updates are the PhoneReleases module's: a
// product that replaces it (replaces: ['PhoneReleases']) has none, and nothing asks.
if (hasModule('PhoneReleases')) {
  startAppVersionChecks()
  startBundleChecks()
}
