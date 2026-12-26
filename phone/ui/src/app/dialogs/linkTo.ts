import { watch } from 'vue'
import { useRoute, useRouter, type Router } from 'vue-router'
import { modulePath } from '@/app/data'
import { registeredForm, serializeForm, type FormContextInput } from '@/app/forms'
import { apiContext } from '@/app/lib/api'
import { toast } from '@/components/app/toast'

/*
 * A form or a record as a link, for a notification, a message or a share: the web's links (web/src/app/dialogs/linkTo.ts),
 * never a new shape, with the product's scheme and host in front (its NATIVEPHP_DEEPLINK_HOST, else its
 * NATIVEPHP_DEEPLINK_SCHEME), so the link opens the app:
 *
 *   linkTo({ form: 'tasks.create', lock: { location_id: uuid }, title })  → https://<host>/kilima-retail/tasks?form=tasks.create&lock[location_id]=…&ftitle=…
 *   linkTo({ record: 'Tasks', id: uuid, tab: 'notes' })                   → bootbox://kilima-retail/tasks?open=tasks/<uuid>/notes
 *
 * The phone opens records by their page, /{org}/tasks/{uuid}: openRecord goes there, and a link with ?open= is followed
 * there too (useRecordLink, in the shell), its tab chosen. There is no `after: 'pick'`: a link has no picker to hand the
 * record back to.
 */
export type LinkTarget =
  | ({ form: string; org?: string } & Omit<FormContextInput, 'after'> & { after?: 'stay' | 'open' | 'back' })
  | { record: string; id: string | number; tab?: string; org?: string }

const env = import.meta.env as Record<string, string | undefined>

/** What opens the app: https://<host> for a product with verified links, else <scheme>:/ ('' in a build with neither). */
export function linkBase(host = env.VITE_DEEPLINK_HOST, scheme = env.VITE_DEEPLINK_SCHEME): string {
  if (host) return `https://${host.replace(/^https?:\/\//, '').replace(/\/+$/, '')}`
  return scheme ? `${scheme}:/` : ''
}

/** The link's path and query inside the app: /{org}/tasks?form=… or /{org}/tasks?open=tasks/<uuid>/<tab>. */
export function linkPath(target: LinkTarget): string {
  const org = target.org ?? apiContext.organization ?? ''
  if ('record' in target) {
    const path = modulePath(target.record)
    const open = [path, encodeURIComponent(String(target.id)), ...(target.tab ? [encodeURIComponent(target.tab)] : [])].join('/')
    return `/${org}/${path}?open=${open}`
  }
  const f = registeredForm(target.form)
  if (!f) throw new Error(`No form ${target.form}: declare it in its module.ts (forms)`)
  const { prefill, lock, hide, disable, title, after } = target
  const query = serializeForm(f.id, { prefill, lock, hide, disable, title, after })
  return `/${org}/${f.id.slice(0, f.id.lastIndexOf('.'))}?${Object.entries(query).map(([k, v]) => `${k.replace(/[^[\]]+/g, encodeURIComponent)}=${encodeURIComponent(v)}`).join('&')}`
}

/** The link, with the product's scheme and host. */
export function linkTo(target: LinkTarget): string {
  return `${linkBase()}${linkPath(target)}`
}

/** The record page's address in the app, when this app has one for it (its module's route at /{org}/{path}/{uuid}). */
function recordPage(router: Router, module: string, id: string | number, tab?: string, org = apiContext.organization ?? '') {
  const path = `/${org}/${modulePath(module)}/${encodeURIComponent(String(id))}`
  const found = router.resolve(path)
  return found.name === 'page' || !found.matched.length ? null : { path, query: tab ? { tab } : {} }
}

/**
 * Opens a record's page ('Tasks', uuid, 'notes'), its tab chosen when it has that one. False when this app has no page
 * for the module's records (a toast says so).
 */
export async function openRecord(module: string, id: string | number, tab?: string): Promise<boolean> {
  const { router } = await import('@/app/router')
  const to = recordPage(router, module, id, tab)
  if (!to) {
    const { i18n } = await import('@/app/i18n')
    toast(i18n.global.t('phone.notYet.title'), i18n.global.t('phone.notYet.text'), 'PencilRuler')
    return false
  }
  await router.push(to)
  return true
}

/** A link with ?open=<path>/<id>/<tab> (the web's record dialog) opens that record's page instead, its tab chosen. */
export function useRecordLink(): void {
  const route = useRoute()
  const router = useRouter()
  watch(
    () => route.query.open,
    (open) => {
      if (typeof open !== 'string' || !open) return
      const [path, id, tab] = open.split(',')[0].split('/').map(decodeURIComponent)
      const to = path && id ? recordPage(router, path, id, tab, String(route.params.org ?? '')) : null
      if (to) void router.replace(to)
    },
    { immediate: true },
  )
}
