import { emptyContext, formPageAddress, registeredForm, serializeForm, type FormContextInput } from '@/app/forms'
import { apiContext } from '@/app/lib/api'
import { recordModule, recordModuleByPath } from '@/app/recordModules'

/*
 * A form or a record as a link, for a notification, an email or a button: the same links the open dialogs keep in the
 * address, never a new shape.
 *
 *   linkTo({ form: 'tasks.create', lock: { location_id: uuid }, title })  → /kilima-retail/tasks?form=tasks.create&lock[location_id]=…&ftitle=…
 *   linkTo({ record: 'Tasks', id: uuid, tab: 'history' })                 → /kilima-retail/tasks?open=tasks/<uuid>/history
 *
 * A form that opens as a page has its own address instead: linkTo({ form: 'invoices.create' }) → /kilima-retail/invoices/create
 *
 * A record opens in its record dialog over the module's list, so Close leaves the user on that list and Open full page
 * goes to the record's page. The organization is the one open (or `org`). There is no `after: 'pick'`: a link has no
 * picker to hand the record back to.
 */
export type LinkTarget =
  | ({ form: string; org?: string } & Omit<FormContextInput, 'after' | 'draft'> & { after?: 'stay' | 'open' | 'back' })
  | { record: string; id: string | number; tab?: string; org?: string }

export function linkTo(target: LinkTarget): string {
  const org = target.org ?? apiContext.organization ?? ''
  if ('record' in target) {
    const rm = recordModule(target.record) ?? recordModuleByPath(target.record)
    if (!rm) throw new Error(`No record page for ${target.record}: declare its path and page in its module.ts`)
    const tab = target.tab || rm.tabs[0]?.key || 'overview'
    return `/${org}/${rm.path}?open=${rm.path}/${encodeURIComponent(String(target.id))}/${encodeURIComponent(tab)}`
  }
  const f = registeredForm(target.form)
  if (!f) throw new Error(`No form ${target.form}: declare it in its module.ts (forms)`)
  const { prefill = {}, lock = {}, hide = {}, disable = {}, title = '', after = '' } = target
  const page = formPageAddress(f.id, { prefill, lock, hide, disable, title, after: after || undefined })
  const query = page?.query ?? serializeForm({ id: f.id, context: { ...emptyContext(), prefill, lock, hide, disable, title, after } })
  const search = Object.entries(query).map(([k, v]) => `${k.replace(/[^[\]]+/g, encodeURIComponent)}=${encodeURIComponent(v)}`).join('&')
  return `/${org}${page?.path ?? `/${f.path}`}${search && `?${search}`}`
}
