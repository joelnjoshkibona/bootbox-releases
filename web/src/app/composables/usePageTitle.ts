import { onBeforeUnmount, ref, toValue, watchEffect, type MaybeRefOrGetter } from 'vue'

/**
 * The top bar's title for a details page (prototype: "Arusha Branch" on a location, not the menu name). The shell shows
 * this when set and the menu leaf's title otherwise; a details page calls usePageTitle(() => record.name) and the title
 * clears when the page goes away.
 */
export const pageTitle = ref<string | null>(null)

export function usePageTitle(title: MaybeRefOrGetter<string | null | undefined>) {
  // A page that never names itself (one drawn inside a record dialog) leaves the page underneath alone.
  let owned = false
  watchEffect(() => {
    const v = toValue(title) || null
    if (v) owned = true
    if (owned) pageTitle.value = v
  })
  onBeforeUnmount(() => {
    if (owned) pageTitle.value = null
  })
}
