import { IS_APP, nativeCall } from '@/app/lib/native'
import { computed, ref, watch } from 'vue'

export type ThemePreference = 'light' | 'dark' | 'system'

const STORAGE_KEY = 'bootbox.theme'
const preference = ref<ThemePreference>(read())
const systemDark = ref(typeof window !== 'undefined' && !!window.matchMedia?.('(prefers-color-scheme: dark)').matches)

/**
 * in the phone app "system" is the phone's light or dark, from NativePHP (asked at start, then its
 * AppearanceChanged event): Android's web view answers prefers-color-scheme from the app's theme, which says light
 * even in dark mode. Kept for the next start, so index.html paints the boot curtain in it too.
 */
const PHONE_KEY = 'bootbox.phoneAppearance'
const phoneAppearance = ref<'light' | 'dark' | null>(IS_APP ? readPhone() : null)

function readPhone(): 'light' | 'dark' | null {
  try {
    const v = localStorage.getItem(PHONE_KEY)
    return v === 'light' || v === 'dark' ? v : null
  } catch {
    return null
  }
}

function setPhone(v: unknown) {
  if (v !== 'light' && v !== 'dark') return
  phoneAppearance.value = v
  try {
    localStorage.setItem(PHONE_KEY, v)
  } catch {
    /* storage blocked: asked again next start */
  }
}

function read(): ThemePreference {
  try {
    const v = localStorage.getItem(STORAGE_KEY)
    return v === 'light' || v === 'dark' || v === 'system' ? v : 'system'
  } catch {
    return 'system'
  }
}

function apply(p: ThemePreference) {
  const root = document.documentElement
  // tokens.css: no attribute follows the OS; data-theme forces light or dark (in the app, system is the phone's).
  const forced = p === 'system' ? phoneAppearance.value : p
  if (forced) root.setAttribute('data-theme', forced)
  else root.removeAttribute('data-theme')
}

let started = false

/**
 * Light, dark or system theme (users.theme_preference). The choice is kept per browser until the
 * signed-in user's preference arrives from the API.
 */
export function useTheme() {
  if (!started && typeof window !== 'undefined') {
    started = true
    apply(preference.value)
    window.matchMedia?.('(prefers-color-scheme: dark)').addEventListener?.('change', (e) => (systemDark.value = e.matches))
    if (IS_APP) {
      void nativeCall<{ appearance?: string }>('System.GetAppearance').then((r) => setPhone(r?.appearance))
      document.addEventListener('native-event', (e) => {
        const d = (e as CustomEvent<{ event?: string; payload?: { mode?: string } }>).detail
        if (d?.event?.endsWith('AppearanceChanged')) setPhone(d.payload?.mode)
      })
      watch(phoneAppearance, () => apply(preference.value))
    }
    watch(preference, (p) => {
      apply(p)
      try {
        localStorage.setItem(STORAGE_KEY, p)
      } catch {
        /* storage blocked: the choice lasts for this page only */
      }
    })
  }

  const isDark = computed(() => preference.value === 'dark' || (preference.value === 'system' && (phoneAppearance.value ? phoneAppearance.value === 'dark' : systemDark.value)))

  return {
    preference,
    isDark,
    setTheme: (p: ThemePreference) => (preference.value = p),
    toggle: () => (preference.value = isDark.value ? 'light' : 'dark'),
  }
}
