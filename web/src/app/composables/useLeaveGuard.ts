import { computed, inject, onBeforeUnmount, onMounted, ref, shallowRef, toValue, type MaybeRefOrGetter } from 'vue'
import { onBeforeRouteLeave, onBeforeRouteUpdate, useRouter, type RouteLocationNormalized, type RouteLocationRaw } from 'vue-router'
import { RECORD_DIALOG } from '@/app/composables/recordDialogContext'

/*
 * Leave guard, so unsaved changes are never lost silently: while `dirty`, any in-app navigation (sidebar, breadcrumb, search, links,
 * going to another record) asks Stay / Discard and leave / Save and leave, and closing or
 * reloading the tab shows the browser's own prompt (beforeunload). Switching ?tab= or other
 * query params on the same page is not leaving.
 *
 * Inside a record dialog the page is not the route: the guard registers with the dialog instead, which holds
 * its own closing (Close, Esc, a trail step, Back, Open full page) with `hold(action)` and asks the same question.
 *
 *   const guard = useLeaveGuard(dirty, { save: () => saveRole(), discard: () => reseed() })
 *   <LeaveGuardDialog :guard="guard" :description="…" />
 */
export interface LeaveGuardOptions {
  /** Persist the staged changes. Throw (or reject) to stay on the page. */
  save?: () => unknown | Promise<unknown>
  /** Drop the staged changes before leaving. */
  discard?: () => void
}

/** True when going from `from` to `to` leaves the page (path or params change, not just the query). */
export function isLeaving(to: Pick<RouteLocationNormalized, 'path'>, from: Pick<RouteLocationNormalized, 'path'>): boolean {
  return to.path !== from.path
}

/**
 * The guard's state machine without the router, so it can be unit tested:
 * `check()` returns true to allow a navigation or false to hold it and ask.
 */
export function createLeaveGuard(dirty: MaybeRefOrGetter<boolean>, navigate: (to: RouteLocationRaw) => unknown, options: LeaveGuardOptions = {}) {
  /** What is held: a navigation, or an action (closing a record dialog) to run once answered. */
  const pending = shallowRef<RouteLocationRaw | (() => unknown) | null>(null)
  const saving = ref(false)
  let bypass = false

  function check(to: RouteLocationNormalized | { path: string; fullPath?: string }, from: { path: string }): boolean {
    if (bypass || !toValue(dirty) || !isLeaving(to, from)) return true
    pending.value = 'fullPath' in to && to.fullPath ? to.fullPath : to.path
    return false
  }
  /** Holds `action` and asks when there are staged changes; returns true when it may run now. */
  function hold(action: () => unknown): boolean {
    if (bypass || !toValue(dirty)) return true
    pending.value = action
    return false
  }
  function leave() {
    const to = pending.value
    pending.value = null
    if (to == null) return
    bypass = true
    Promise.resolve(typeof to === 'function' ? to() : navigate(to)).finally(() => (bypass = false))
  }
  /** Close the dialog and keep the changes on screen. */
  function stay() {
    pending.value = null
  }
  function discardAndLeave() {
    options.discard?.()
    leave()
  }
  async function saveAndLeave() {
    if (saving.value) return
    saving.value = true
    try {
      await options.save?.()
    } catch {
      saving.value = false
      return // save failed: stay so nothing is lost
    }
    saving.value = false
    leave()
  }
  function onBeforeUnload(e: BeforeUnloadEvent) {
    if (!toValue(dirty)) return
    e.preventDefault()
    e.returnValue = ''
  }

  return { pending, open: computed(() => pending.value !== null), saving, check, hold, stay, discardAndLeave, saveAndLeave, onBeforeUnload }
}

export type LeaveGuard = ReturnType<typeof createLeaveGuard>

/** Call in a page's setup: hooks the router (leave + same-route record changes) and beforeunload. */
export function useLeaveGuard(dirty: MaybeRefOrGetter<boolean>, options: LeaveGuardOptions = {}): LeaveGuard {
  const router = useRouter()
  const guard = createLeaveGuard(dirty, (to) => router.push(to), options)
  const dialog = inject(RECORD_DIALOG, null)
  if (dialog) {
    dialog.setGuard(guard)
    onBeforeUnmount(() => dialog.setGuard(null))
  } else {
    onBeforeRouteLeave((to, from) => guard.check(to, from))
    onBeforeRouteUpdate((to, from) => guard.check(to, from))
  }
  onMounted(() => window.addEventListener('beforeunload', guard.onBeforeUnload))
  onBeforeUnmount(() => window.removeEventListener('beforeunload', guard.onBeforeUnload))
  return guard
}
