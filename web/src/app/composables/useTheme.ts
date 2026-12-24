import { computed, ref, watch } from 'vue'

export type ThemePreference = 'light' | 'dark' | 'system'

const STORAGE_KEY = 'bootbox.theme'
const preference = ref<ThemePreference>(read())
const systemDark = ref(typeof window !== 'undefined' && !!window.matchMedia?.('(prefers-color-scheme: dark)').matches)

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
  // tokens.css: no attribute follows the OS; data-theme forces light or dark.
  if (p !== 'system') root.setAttribute('data-theme', p)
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
    watch(preference, (p) => {
      apply(p)
      try {
        localStorage.setItem(STORAGE_KEY, p)
      } catch {
        /* storage blocked: the choice lasts for this page only */
      }
    })
  }

  const isDark = computed(() => preference.value === 'dark' || (preference.value === 'system' && systemDark.value))

  return {
    preference,
    isDark,
    setTheme: (p: ThemePreference) => (preference.value = p),
    toggle: () => (preference.value = isDark.value ? 'light' : 'dark'),
  }
}
