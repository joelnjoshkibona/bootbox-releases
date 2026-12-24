/** What an avatar needs: a first and last name, and a stable number that picks one of the five colors. */
export interface AvatarLike {
  first_name: string
  last_name: string | null
  /** 1–5: the color (--c1 … --c5) */
  tint: number
  /** no name to show (a guest): gray with the user icon */
  anonymous?: boolean
}
export const avatarInitials = (a: AvatarLike) => (a.anonymous ? '' : ((a.first_name[0] ?? '') + (a.last_name ? a.last_name[0] : '')).toUpperCase())

/** Anyone's avatar from their name and uuid: their initials in one of the five colors, chosen from the uuid (so it stays the same). */
export function avatarOf(u: { name: string; uuid: string }): AvatarLike {
  const parts = u.name.trim().split(/\s+/).filter(Boolean)
  const n = [...u.uuid].reduce((a, c) => a + c.charCodeAt(0), 0) % 5
  return { tint: n + 1, first_name: parts[0] ?? '?', last_name: parts.length > 1 ? parts[parts.length - 1] : null }
}
