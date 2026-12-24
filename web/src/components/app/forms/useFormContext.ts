import { computed } from 'vue'
import { contextBody, emptyContext, type FormContext } from '@/app/forms'

/**
 * A form reads its settings here (openForm, app/forms.ts):
 *
 *   const fc = useFormContext(() => props.context)
 *   const N = reactive({ parent_id: fc.start('parent_id', null), code: fc.start('code', '') })
 *   <LockedField v-if="fc.locked('parent_id')" :label="…" :value="fc.locked('parent_id')!.label" />
 *   <ApiSelect v-else-if="!fc.hidden('parent_id')" … :disabled="!!fc.disabled('parent_id')" />
 *   api.create({ ...values, ...fc.body() })
 */
export function useFormContext(get: () => FormContext | undefined) {
  const ctx = computed(() => get() ?? emptyContext())
  return {
    context: ctx,
    /** The locked field as the server named it (its value and its name), or undefined. */
    locked: (field: string) => ctx.value.locked[field],
    /** True when the field is hidden: not shown, its value fixed. */
    hidden: (field: string) => field in ctx.value.hidden,
    /** True when the field is locked or hidden. */
    fixed: (field: string) => field in ctx.value.locked || field in ctx.value.hidden,
    /** The reason a field is shown grayed out, or undefined. */
    disabled: (field: string): string | undefined => ctx.value.disable[field],
    /** The field's starting value: fixed, else prefilled, else the fallback. */
    start<T>(field: string, fallback: T): T | string | number {
      const fixed = ctx.value.locked[field] ?? ctx.value.hidden[field]
      if (fixed) return fixed.value
      return field in ctx.value.prefill ? ctx.value.prefill[field] : fallback
    },
    /** The dialog's title when the context gives one. */
    title: (fallback: string) => ctx.value.title || fallback,
    /** What Save does next, or the form's own default. */
    after: (fallback: 'stay' | 'open' | 'back') => ctx.value.after || fallback,
    /** What a save sends besides its values, so the server checks the fixed fields again. */
    body: () => contextBody(ctx.value),
  }
}
