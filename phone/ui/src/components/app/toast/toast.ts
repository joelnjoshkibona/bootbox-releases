import { markRaw } from 'vue'
import { toast as sonner } from 'vue-sonner'
import ToastCard from '@/components/app/toast/ToastCard.vue'

export type ToastTone = 'default' | 'danger'

/** A button on a toast (e.g. "Download"). Clicking runs `onClick`, then the toast closes. */
export interface ToastAction {
  label: string
  onClick: () => void
}

export interface ToastOptions {
  description?: string
  icon?: string
  tone?: ToastTone
  duration?: number
  /** Up to two short buttons under the text. Give such a toast a longer `duration` so there is time to press one. */
  actions?: ToastAction[]
  /**
   * a step that can be put back (archive, delete) takes Undo instead of a confirmation. The toast stays 5 s with
   * a bar that drains, and Undo runs this then closes it. Something that cannot be put back keeps its confirmation.
   */
  undo?: () => void
}

/** how long a toast with Undo stays. */
export const UNDO_DURATION = 5000

/** Prototype toast duration (3.4s). */
export const TOAST_DURATION = 3400

const card = markRaw(ToastCard)

/**
 * Shows a toast: title + optional one-line description + icon (prototype G.toast(title, desc, icon)).
 * Pass translated strings. Not for errors that need action; those stay inline under the field.
 */
export function toast(title: string, descriptionOrOptions: string | ToastOptions = {}, icon?: string): string | number {
  const o: ToastOptions = typeof descriptionOrOptions === 'string' ? { description: descriptionOrOptions, icon } : descriptionOrOptions
  const id: string | number = sonner.custom(card, {
    duration: o.undo ? UNDO_DURATION : (o.duration ?? TOAST_DURATION),
    componentProps: {
      title,
      description: o.description || undefined,
      icon: o.icon ?? 'CircleCheck',
      tone: o.tone ?? 'default',
      undo: o.undo
        ? () => {
            o.undo?.()
            sonner.dismiss(id)
          }
        : undefined,
      undoFor: o.undo ? UNDO_DURATION : undefined,
      actions: o.actions?.map((a) => ({
        label: a.label,
        onClick: () => {
          a.onClick()
          sonner.dismiss(id)
        },
      })),
    },
  })
  return id
}

export function dismissToast(id?: string | number): void {
  sonner.dismiss(id)
}

/** Composable form of the same helper, for components that prefer `const { toast } = useToast()`. */
export function useToast() {
  return { toast, dismiss: dismissToast }
}
