import { defineStore } from 'pinia'
import { computed, ref, watch } from 'vue'
import { applyAccent } from '@/app/composables/useAccent'
import { DEFAULT_ACCENT, type AccentTokens } from '@/components/app/accent-swatches'
import { apiContext } from '@/app/lib/api'
import { backend } from '@/app/backend'
import { APP_NAME, ON_PHONE, THIS_PHONE_SLUG, remembered } from '@/app/lib/thisPhone'

export type OrgRole = 'owner' | 'admin' | 'editor' | 'viewer'

/** An organization the signed-in user belongs to. */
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
  /** The role's own name, shown when the app has no translation for its key (a product's main role). */
  roleName?: string | null
  /** Forms that are not archived, for the "Owner · 8 forms" line. */
  formCount?: number | null
}

/** An organization as GET /organizations/mine returns it. */
export interface MyOrg {
  uuid: string
  name: string
  slug: string
  initial: string
  /** A preset key or a `#rrggbb`; null: the product default. */
  accent: string | null
  /** the tokens the API derived and stored; every client paints these. */
  accent_tokens?: AccentTokens | null
  role: OrgRole
  /** the role's own name (a product's main role has no translation). */
  role_name?: string | null
  last_used_at: string | null
  /** the organization "/" opens (the user chose to open their last one). */
  opens_at_start?: boolean
  /** minutes away before this app locks (the owner's setting); 0 = off. */
  app_lock_minutes?: number
}

/** The picker's shape (Org, above) for an API organization. */
export function toOrg(o: MyOrg): Org {
  return { id: o.uuid, name: o.name, slug: o.slug, initial: o.initial, accent: o.accent, role: o.role, roleName: o.role_name ?? null }
}

export const useOrgStore = defineStore('org', () => {
  const orgs = ref<MyOrg[]>([])
  const loaded = ref(false)
  const slug = ref<string | null>(apiContext.organization)

  const current = computed(() => orgs.value.find((o) => o.slug === slug.value) ?? null)
  const switcherOrgs = computed(() => orgs.value.map(toOrg))

  async function fetchMine(force = false): Promise<MyOrg[]> {
    if (loaded.value && !force) return orgs.value
    if (ON_PHONE) {
      // on-the-phone mode is one organization, this phone, and its user is its owner
      orgs.value = [{ uuid: THIS_PHONE_SLUG, name: APP_NAME, slug: THIS_PHONE_SLUG, initial: APP_NAME.charAt(0).toUpperCase(), accent: (import.meta.env.VITE_DEFAULT_ACCENT as string | undefined) ?? DEFAULT_ACCENT, role: 'owner', last_used_at: null, opens_at_start: true }]
      loaded.value = true
      return orgs.value
    }
    orgs.value = await remembered('orgs', () => backend().organizations())
    loaded.value = true
    return orgs.value
  }

  /**
   * Makes `:org` of the route the current organization: every request now carries X-Organization, and the app
   * takes its accent: primary, ring and the curtain. Every way into an organization (route guard,
   * enter, slug change) comes through here; null (the picker, sign-out) restores the product default.
   */
  function setCurrent(next: string | null) {
    slug.value = next
    apiContext.organization = next
    apiContext.locationId = null
    applyAccent(current.value?.accent_tokens ?? current.value?.accent)
  }

  /* The accent changes without a new organization when Settings saves another one and the list is refetched. */
  watch(
    () => current.value?.accent,
    (accent, before) => {
      if (accent === before) return
      const tokens = current.value?.accent_tokens
      applyAccent(tokens && tokens.value === accent ? tokens : accent)
    },
  )

  /**
   * POST /organizations/enter; `openLast` remembers this choice for the next sign-in. Left out (the switcher),
   * the choice stays as it was and only the last organization moves.
   */
  async function enter(orgSlug: string, openLast?: boolean): Promise<void> {
    if (!ON_PHONE) await backend().enter(orgSlug, openLast ?? null)
    const keep = openLast ?? orgs.value.some((x) => x.opens_at_start)
    for (const x of orgs.value) x.opens_at_start = keep && x.slug === orgSlug
    const o = orgs.value.find((x) => x.slug === orgSlug)
    if (o) o.last_used_at = new Date().toISOString()
    setCurrent(orgSlug)
  }

  /** the slug "/" opens, or null for the chooser. */
  async function startSlug(): Promise<string | null> {
    return (await fetchMine()).find((o) => o.opens_at_start)?.slug ?? null
  }

  async function slugAvailable(value: string): Promise<boolean> {
    return backend().slugAvailable(value)
  }

  /** Creates an organization (the caller becomes its owner) and adds it to the list. */
  async function create(input: { name: string; slug: string; accent: string }): Promise<MyOrg> {
    const created = await backend().createOrganization(input)
    orgs.value.push(created)
    return created
  }

  function clear() {
    orgs.value = []
    loaded.value = false
    setCurrent(null)
  }

  return { orgs, loaded, slug, current, switcherOrgs, fetchMine, setCurrent, enter, startSlug, slugAvailable, create, clear }
})
