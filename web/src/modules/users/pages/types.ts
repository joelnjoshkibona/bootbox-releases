/** One row of GET /users/list: the organization columns on top of the user. */
export interface UserRow {
  id: number
  uuid: string
  name: string
  email: string | null
  phone: string | null
  username: string | null
  status_id: number | string
  /** The user's main role: one of the kit's four, or the backend's own key. */
  main_role: { key: string; label: string } | null
  primary_location: { uuid: string; name: string } | null
  two_factor: 'on' | 'pending' | 'off'
  sign_in_ids: { username: string | null; phone: string | null; email: string | null }
  last_active_at: string | null
  /** permissions granted directly on the primary row. */
  direct_count: number
  /** what a product says beside the role ("On leave until 5 Dec"), or null. */
  flag?: { text: string } | null
  /** Whether you may send the user a link to set a new password, and if not why (the server's words). */
  reset_link?: { can: boolean; reason: string | null }
  /** While the user waits for a new password: when the link was sent, and until when it works. */
  reset_link_sent_at?: string | null
  reset_link_expires_at?: string | null
}

/** A main role's key: the platform's four, or a product's own (GET /roles/main). */
export type MainRoleKey = 'owner' | 'admin' | 'editor' | 'viewer' | (string & {})
/** The platform's own main roles, used when GET /roles/main cannot be read. */
export const MAIN_ROLES: MainRoleKey[] = ['owner', 'admin', 'editor', 'viewer']

export interface InviteResult {
  user: UserRow
  delivery: 'email' | 'sms' | 'link' | 'none'
  invite_link?: string
}
