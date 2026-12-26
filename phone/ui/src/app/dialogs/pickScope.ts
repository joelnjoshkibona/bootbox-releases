import { getCurrentInstance, inject, type InjectionKey } from 'vue'

/**
 * Provided by FormHost to the form a picker's create row opened (openPickForm): its own pickers offer no create row (one
 * level deep), and its draft is kept beside the form underneath's, never over it (the same module's new form, picked
 * from the form of a new one).
 */
export const PICK_FORM: InjectionKey<boolean> = Symbol('pick-form')

/** True inside a form opened from a picker. */
export const isPickForm = (): boolean => (getCurrentInstance() ? inject(PICK_FORM, false) : false)
