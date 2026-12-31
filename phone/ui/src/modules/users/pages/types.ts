/** One row of GET /users/list: the organization columns on top of the user. */
export interface UserRow {
  id: number
  uuid: string
  name: string
  email: string | null
  phone: string | null
  username: string | null
  status_id: number | string
  main_role: { key: MainRoleKey; label: string } | null
  primary_location: { uuid: string; name: string } | null
  two_factor: 'on' | 'pending' | 'off'
  sign_in_ids: { username: string | null; phone: string | null; email: string | null }
  last_active_at: string | null
  /** permissions granted directly on the primary row. */
  direct_count: number
  /** Whether you may send the user a link to set a new password, and if not why (the server's words). */
  reset_link?: { can: boolean; reason: string | null }
  /** While the user waits for a new password: when the link was sent, and until when it works. */
  reset_link_sent_at?: string | null
  reset_link_expires_at?: string | null
}

/** A main role's key: the platform's four, or a product's own (GET /roles/main). */
export type MainRoleKey = 'owner' | 'admin' | 'editor' | 'viewer' | (string & {})

export interface InviteResult {
  user: UserRow
  delivery: 'email' | 'sms' | 'link'
  invite_link?: string
}
