import '@fontsource/geist/400.css'
import '@fontsource/geist/500.css'
import '@fontsource/geist/600.css'
import '@fontsource/geist/700.css'
import '@fontsource/geist-mono/400.css'
import '@fontsource/geist-mono/500.css'
import '@/app/styles/base.css'

import { createPinia } from 'pinia'
import { createApp } from 'vue'
import App from '@/app/App.vue'
import { prefetchEditor } from '@/components/app/rich-text/load'
import { bootCurtain } from '@/app/composables/useCurtain'
import { i18n } from '@/app/i18n'
import { setLanguage, startingLanguage } from '@/app/i18n/language'
import { watchKeyboard } from '@/app/lib/keyboard'
import { router } from '@/app/router'
import { startSayRefused } from '@/app/lib/sayRefused'
import { startAskToSave } from '@/components/app/approvals/askToSave'

// the language this browser chose, else its own, else English; the profile's choice replaces it after sign-in
setLanguage(startingLanguage())

// a save that waits for approval is asked for, from any form
startAskToSave()
startSayRefused()

createApp(App).use(createPinia()).use(router).use(i18n).mount('#app')

// sheets and bars on the bottom of a phone's screen stay above its keyboard
watchKeyboard()

// the curtain starts closed (also in index.html) and opens once the first page is ready.
void bootCurtain(router.isReady())

// the rich-text editor is its own file; fetch it once the first screen is up, so forms (and offline use) find it.
prefetchEditor()
