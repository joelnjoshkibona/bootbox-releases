import { computed, inject, provide, type ComputedRef, type InjectionKey } from 'vue'

/*
 * What a Field tells the control inside it: the id its label points at, whether it has an error, and the ids of
 * its help and error lines. A control reads it with useFieldControl and binds the three, so it is marked the same way
 * whatever it is, and only the control the Field holds is marked (a control inside a control reads nothing).
 */
export interface FieldContext {
  id: string
  invalid: ComputedRef<boolean>
  describedBy: ComputedRef<string | undefined>
}
export const FIELD: InjectionKey<FieldContext | null> = Symbol('field')

/** For a control: its id (its own first), aria-invalid ("true" or nothing) and aria-describedby, from the Field around it. */
export function useFieldControl(own: { id?: () => string | undefined; invalid?: () => boolean } = {}) {
  const field = inject(FIELD, null)
  provide(FIELD, null)
  return {
    id: computed(() => own.id?.() || field?.id),
    invalid: computed(() => (own.invalid?.() || field?.invalid.value ? 'true' : undefined)),
    describedBy: computed(() => field?.describedBy.value),
  }
}
