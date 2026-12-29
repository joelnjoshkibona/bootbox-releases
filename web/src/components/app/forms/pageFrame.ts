import type { ComputedRef, InjectionKey } from 'vue'
import type { FormWidth } from '@/app/forms'

/** What a form that opens as a page tells its FormHost (FormPage provides it); null for Open full page. */
export interface FormPageFrame {
  width: FormWidth
  bare: boolean
  /** The module's list: the breadcrumb, and Back when nothing else opened the form. */
  list: string
  /** Its name in the user's menu; empty when the menu does not hold it. */
  listLabel: string
}
export const formPageFrame: InjectionKey<ComputedRef<FormPageFrame | null>> = Symbol('form-page-frame')
