import { reactive } from 'vue'

/*
 * Sidebar state shared by every SideNav instance (desktop rail/expanded and the phone sheet),
 * like the prototype's NAV object: which dropdown is open (always one: accordion), which panel
 * is pushed, the panel search, and the rail flyout.
 */
export interface NavState {
  open: string | number | null
  panel: string | number | null
  lastPanel: string | number | null
  dir: 'push' | 'pop'
  q: string
  flyout: string | number | null
}

export const NAV = reactive<NavState>({ open: null, panel: null, lastPanel: null, dir: 'push', q: '', flyout: null })

export function resetNav() {
  Object.assign(NAV, { open: null, panel: null, lastPanel: null, dir: 'push', q: '', flyout: null })
}
