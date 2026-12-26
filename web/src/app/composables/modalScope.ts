import { defineComponent, getCurrentInstance, inject, provide, type InjectionKey } from 'vue'
import { modalStack } from '@/app/composables/useModal'

/**
 * Which modal-host entry a component is drawn in (0: the page, under every dialog). The host wraps each entry in a
 * ModalScope, so a form, a picker or a listener can tell its own dialog from the others: the form on top from the one
 * under it, a picker inside a form opened from a picker.
 */
export const MODAL_ID: InjectionKey<number> = Symbol('modal-id')

export const ModalScope = defineComponent({
  name: 'ModalScope',
  props: { id: { type: Number, required: true } },
  setup(props, { slots }) {
    provide(MODAL_ID, props.id)
    return () => slots.default?.()
  },
})

/** The modal entry this component is in; 0 outside a component or on the page. */
export function useModalId(): number {
  return getCurrentInstance() ? inject(MODAL_ID, 0) : 0
}

/** True when no open dialog is above this one (0: the page, so no dialog is open). */
export function isTopModal(id: number): boolean {
  try {
    const open = modalStack.filter((m) => m.open)
    return id === 0 ? open.length === 0 : open[open.length - 1]?.id === id
  } catch {
    return true // a test without the modal host
  }
}
