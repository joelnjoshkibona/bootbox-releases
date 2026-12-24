import { markRaw, shallowReactive, type Component } from 'vue'

/**
 * The shared modal host (FRONTEND_RULES: every dialog opens through `useModal().openModal(...)`, never a
 * local `ref(false)`). The host (components/app/modal-host/ModalHost.vue, mounted once in App.vue) renders the
 * stack below; each entry is a dialog/sheet component that takes `open` + `update:open`. Reka's layer stack
 * makes Escape close the top-most one only.
 */
export interface ModalEntry {
  id: number
  component: Component
  props: Record<string, unknown>
  open: boolean
}

export interface ModalOptions {
  /** Called once when the modal closes, with the value given to close() (undefined when dismissed). */
  onClose?: (result?: unknown) => void
}

export interface ModalHandle {
  id: number
  close: (result?: unknown) => void
  /** Resolves when the modal closes, with the value given to close() (undefined when dismissed). */
  result: Promise<unknown>
}

/** Time the closed entry stays mounted so the dialog can restore focus and finish leaving. */
const LEAVE_MS = 200

export const modalStack = shallowReactive<ModalEntry[]>([])

const pending = new Map<number, { resolve: (v: unknown) => void; onClose?: (v?: unknown) => void }>()
let nextId = 1

export function openModal(component: Component, props: Record<string, unknown> = {}, options: ModalOptions = {}): ModalHandle {
  const id = nextId++
  let resolve!: (v: unknown) => void
  const result = new Promise<unknown>((r) => (resolve = r))
  pending.set(id, { resolve, onClose: options.onClose })
  modalStack.push({ id, component: markRaw(component), props, open: true })
  return { id, close: (v?: unknown) => closeModal(id, v), result }
}

export function closeModal(id: number, result?: unknown): void {
  const i = modalStack.findIndex((m) => m.id === id)
  const p = pending.get(id)
  if (i < 0 || !p) return
  pending.delete(id)
  modalStack.splice(i, 1, { ...modalStack[i], open: false })
  p.onClose?.(result)
  p.resolve(result)
  setTimeout(() => {
    const j = modalStack.findIndex((m) => m.id === id)
    if (j >= 0) modalStack.splice(j, 1)
  }, LEAVE_MS)
}

/** Closes every open modal, top-most first (sign-out, organization switch). */
export function closeAll(): void {
  for (const m of [...modalStack].reverse()) if (m.open) closeModal(m.id)
}

export function useModal() {
  return { openModal, closeModal, closeAll, stack: modalStack }
}
