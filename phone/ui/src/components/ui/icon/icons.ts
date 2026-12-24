import { aliases, loaders, staticIcons } from 'virtual:bootbox-icons'
import { createIconLoader } from '@/components/ui/icon/loader'

/** the app's one icon loader over the generated map (build/lucideIcons.ts). */
export const icons = createIconLoader({ staticIcons, loaders, aliases })
