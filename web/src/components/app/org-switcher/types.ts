import { ACCENTS, type Accent } from '@/components/app/accent-swatches/accents'

/** Organization accent colors: the one accents table (accent-swatches/accents.ts), under its older name. */
export const ORG_ACCENTS: Record<string, Accent> = ACCENTS

export type OrgRole = 'owner' | 'admin' | 'editor' | 'viewer'

/** An organization the signed-in user belongs to (passed in; the switcher never fetches). */
export interface Org {
  id: string | number
  name: string
  /** Path slug: bootbox.uzasystems.com/{slug}. */
  slug: string
  /** Letter on the avatar; defaults to the first letter of the name. */
  initial?: string
  /** A preset key of ACCENTS or a `#rrggbb`; defaults to the product accent. */
  accent?: string | null
  /** The user's main role here. */
  role: OrgRole | string
  /** the role's own name, shown when the app has no translation for its key (a product's main role). */
  roleName?: string | null
  /** Forms that are not archived, for the "Owner · 8 forms" line. */
  formCount?: number | null
}
