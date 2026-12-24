/**
 * How every ApiSelect opens, unless one says otherwise (`presentation`). `dialog` (the default): a dialog in the middle of
 * the screen (from the bottom on phones) with Clear and Save, where several choices are one change. `popover`: a list under
 * the field, a bottom sheet on phones, each choice saved as it is made. A product that wants the list sets it once, before
 * the app mounts: `apiSelectDefaults.presentation = 'popover'`.
 */
export type ApiSelectPresentation = 'popover' | 'dialog'

export const apiSelectDefaults: { presentation: ApiSelectPresentation } = { presentation: 'dialog' }
