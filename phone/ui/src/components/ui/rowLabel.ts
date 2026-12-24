import type { ComputedRef, InjectionKey } from 'vue'

/** The label of the Row a value sits in (components/ui/Row.vue). */
export const rowLabelKey: InjectionKey<ComputedRef<string>> = Symbol('rowLabel')
