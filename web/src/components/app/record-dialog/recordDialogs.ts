import { onBeforeUnmount, reactive, watch } from 'vue'
import { useRoute, useRouter, type LocationQueryRaw, type RouteLocationNormalized } from 'vue-router'
import type { LeaveGuard } from '@/app/composables/useLeaveGuard'
import { closeModal, openModal } from '@/app/composables/useModal'
import type { RecordModuleKey, RecordTabOf } from '@/app/modules'
import { i18n } from '@/app/i18n'
import { recordModule, recordModuleByPath } from '@/app/recordModules'
import { useAuthStore } from '@/app/stores/auth'
import type { DetailsTab } from '@/components/app/module-page/types'
import RecordDialog from '@/components/app/record-dialog/RecordDialog.vue'
import { toast } from '@/components/app/toast'

/*
 * another record's tab, in a dialog, without leaving your page. Any module opens one with
 * openRecordTab('Locations', uuid, 'users'); a RecordLink does it on a plain click. The dialogs stack and close
 * one by one (each is a modal-host entry, so Esc closes the top one only), and the open ones are in the link,
 * `?open=locations/<uuid>/users,roles/<uuid>/perms`, so a reload, a copied link, Back and Forward keep them.
 * A page with staged edits inside a dialog registers its leave guard; every way of closing that dialog (Close,
 * Esc, a trail step, Back, Forward, Open full page) asks first, as leaving the page does.
 */
export interface RecordDialogEntry {
  uid: number
  /** The module key ('Locations'). */
  module: string
  /** The record's id in its details address (a uuid). */
  id: string
  /** The open tab's key. */
  tab: string
  /** The record's name: the link's label at first, then the page's own (meta). */
  title: string
  /** The tabs the page offers this user (with counts), once it says; until then the module's declared tabs. */
  tabs: DetailsTab[] | null
  /** The modal-host entry that draws it. */
  modalId: number
  /** Full screen (remembered per kind of dialog). */
  full: boolean
}

export const recordDialogs = reactive<RecordDialogEntry[]>([])
let seq = 0

const PREF_KEY = 'bootbox.dialogFull'
function readPrefs(): Record<string, boolean> {
  try {
    return JSON.parse(localStorage.getItem(PREF_KEY) || '{}') as Record<string, boolean>
  } catch {
    return {}
  }
}
/** Full screen is remembered per kind of dialog ('record:Locations') for the user, on this device. */
export function fullScreenPref(kind: string): boolean {
  return !!readPrefs()[kind]
}
export function setFullScreenPref(kind: string, on: boolean): void {
  try {
    localStorage.setItem(PREF_KEY, JSON.stringify({ ...readPrefs(), [kind]: on }))
  } catch {
    // Remembering is a convenience; blocked storage only forgets it.
  }
}

export interface OpenRecordOptions {
  /** The record's name when the caller knows it (a link's label), shown until the page loads. */
  label?: string
  /** What the user needs, when it is not the module's own ('' for nothing). */
  permission?: string
}

/**
 * The permission before the record: without it no dialog opens and a toast says so, in the same words for a record that
 * exists and one that does not, so the answer tells nothing about the record.
 */
function mayOpen(key: string, permission: string): boolean {
  let auth: ReturnType<typeof useAuthStore>
  try {
    auth = useAuthStore()
  } catch {
    return true // outside the app (a unit test with no store)
  }
  if (!permission || !auth.profileLoaded || auth.can(permission)) return true
  const t = (i18n.global as unknown as { t: (k: string, p?: Record<string, unknown>) => string }).t
  const label = recordModule(key)?.label
  toast(t('recordDialog.denied', { kind: label ? t(label) : key }), t('recordDialog.deniedHelp'), 'Lock')
  return false
}

/**
 * Opens a record's tab in a record dialog, on top of whatever is open. Returns null when the module has no details
 * page a dialog can draw (the caller keeps its own fallback, e.g. RecordLink's side sheet), and when the user may not
 * open the module's records (a toast has said so: a caller with a fallback asks recordModule() first).
 */
export function openRecordTab<M extends RecordModuleKey>(module: M, id: string | number, tab?: RecordTabOf<M>, options: OpenRecordOptions = {}): RecordDialogEntry | null {
  const rm = recordModule(module)
  if (!rm || !mayOpen(rm.key, options.permission ?? rm.permission)) return null
  const entry = reactive<RecordDialogEntry>({
    uid: ++seq,
    module: rm.key,
    id: String(id),
    tab: (tab as string | undefined) || rm.tabs[0]?.key || 'overview',
    title: options.label ?? '',
    tabs: null,
    modalId: 0,
    full: fullScreenPref(`record:${rm.key}`),
  }) as RecordDialogEntry
  recordDialogs.push(entry)
  const handle = openModal(RecordDialog, { uid: entry.uid }, {
    onClose: () => {
      const i = recordDialogs.indexOf(entry)
      if (i >= 0) recordDialogs.splice(i, 1)
    },
  })
  entry.modalId = handle.id
  return entry
}

/* ---- leave guards: a dialog whose page has staged edits asks before it closes */

const guards = new Map<number, LeaveGuard>()

/** Registered by the page a dialog draws (useLeaveGuard, through the dialog's context); null removes it. */
export function setRecordDialogGuard(uid: number, guard: LeaveGuard | null): void {
  if (guard) guards.set(uid, guard)
  else guards.delete(uid)
}

/**
 * Runs `action` (which closes `entry`, or takes it away) now, or holds it while the page asks Stay / Discard and close
 * / Save and close. Returns true when it ran now.
 */
function guarded(entry: RecordDialogEntry, action: () => unknown): boolean {
  if (held(entry, action)) return false
  action()
  return true
}
/** True when the page's guard holds `action` (staged edits: it asks); the caller then does nothing yet. */
function held(entry: RecordDialogEntry, action: () => unknown): boolean {
  const guard = guards.get(entry.uid)
  return !!guard && !guard.hold(action)
}

/** Closes a record dialog through its page's leave guard: Close, Esc, the phone's back arrow. */
export function closeRecordDialog(entry: RecordDialogEntry): void {
  guarded(entry, () => {
    guards.delete(entry.uid)
    closeModal(entry.modalId)
  })
}

/** Closes the record dialogs above position `index` (the trail), top first; one with staged edits asks first. */
export function closeRecordDialogsAbove(index: number): void {
  const top = recordDialogs[recordDialogs.length - 1]
  if (!top || recordDialogs.length - 1 <= index) return
  guarded(top, () => {
    guards.delete(top.uid)
    closeModal(top.modalId)
    closeRecordDialogsAbove(index)
  })
}

/** The open dialogs a navigation to `to` would close (they are not in its ?open= at the same place), top first. */
export function closedBy(to: Pick<RouteLocationNormalized, 'path' | 'query'>, from: Pick<RouteLocationNormalized, 'path'>): RecordDialogEntry[] {
  if (to.path !== from.path) return [...recordDialogs].reverse()
  const want = parseOpen(typeof to.query.open === 'string' ? to.query.open : '')
  let n = 0
  while (n < recordDialogs.length && n < want.length && recordDialogs[n].module === want[n].module && recordDialogs[n].id === want[n].id) n++
  return recordDialogs.slice(n).reverse()
}

/* ---- the link: ?open=<path>/<id>/<tab>,… (bottom first) */

export function serializeOpen(list: readonly Pick<RecordDialogEntry, 'module' | 'id' | 'tab'>[] = recordDialogs): string {
  return list
    .map((e) => {
      const rm = recordModule(e.module)
      return rm ? `${rm.path}/${encodeURIComponent(e.id)}/${encodeURIComponent(e.tab)}` : ''
    })
    .filter(Boolean)
    .join(',')
}

export interface OpenLinkPart {
  module: string
  id: string
  tab: string | undefined
}

export function parseOpen(value: string): OpenLinkPart[] {
  const out: OpenLinkPart[] = []
  for (const part of value.split(',').filter(Boolean)) {
    const [path, id, tab] = part.split('/')
    const rm = path ? recordModuleByPath(path) : undefined
    if (rm && id) out.push({ module: rm.key, id: decodeURIComponent(id), tab: tab ? decodeURIComponent(tab) : undefined })
  }
  return out
}

/** Makes the open record dialogs match a link: keep the ones that match, close the rest top first, open the missing. */
export function syncRecordDialogs(value: string): void {
  const want = parseOpen(value)
  let n = 0
  while (n < recordDialogs.length && n < want.length && recordDialogs[n].module === want[n].module && recordDialogs[n].id === want[n].id) {
    if (want[n].tab) recordDialogs[n].tab = want[n].tab!
    n++
  }
  for (let i = recordDialogs.length - 1; i >= n; i--) closeModal(recordDialogs[i].modalId)
  for (let i = n; i < want.length; i++) openRecordTab(want[i].module, want[i].id, want[i].tab)
}

/** Same dialogs, one record's id changed (a page that moved to another address after a save, e.g. a role's copy). */
function sameStack(a: string, b: string): boolean {
  const x = a ? a.split(',') : []
  const y = b ? b.split(',') : []
  return x.length === y.length && x.every((p, i) => p.split('/')[0] === y[i].split('/')[0] && p.split('/')[2] === y[i].split('/')[2])
}

/**
 * Keeps `?open=` and the record dialogs in step, both ways (mounted once in the organization's layout). Opening a
 * dialog or switching its tab is a history entry, so Back closes the dialog (or returns to its previous tab) and stays
 * on the page; closing one replaces the address. A navigation that would close a dialog with staged edits (Back,
 * Forward, Open full page, a link) waits for its page's answer, then goes on.
 */
export function useRecordDialogLink(): void {
  const route = useRoute()
  const router = useRouter()
  const current = () => (typeof route.query.open === 'string' ? route.query.open : '')
  watch(
    () => serializeOpen(),
    (now, before) => {
      if (now === current()) return
      const query: LocationQueryRaw = { ...route.query }
      if (now) query.open = now
      else delete query.open
      const fewer = (before ? before.split(',').length : 0) > (now ? now.split(',').length : 0)
      void (fewer || sameStack(before ?? '', now) ? router.replace({ query }) : router.push({ query }))
    },
  )
  watch(
    current,
    (v) => {
      syncRecordDialogs(v)
      if (recordDialogs.length >= parseOpen(v).length) return
      const query: LocationQueryRaw = { ...route.query } // one the user may not open leaves the address too
      if (recordDialogs.length) query.open = serializeOpen()
      else delete query.open
      void router.replace({ query })
    },
    { immediate: true },
  )
  const stop = router.beforeEach((to, from) => {
    for (const entry of closedBy(to, from)) {
      if (held(entry, () => router.push(to.fullPath))) return false
    }
    return true
  })
  onBeforeUnmount(stop)
}
