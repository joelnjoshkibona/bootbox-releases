/** POST /view-as/start body: a real user, or a role built from a main role plus an optional custom role. */
export type ViewAsStart =
  | { mode: 'user'; user_uuid: string; location_uuid?: string }
  | { mode: 'role'; main_role: string; role_uuid?: string; location_uuid?: string }

/** GET /view-as/preview: what a role would get, for the dialog's summary box. */
export interface ViewAsPreview {
  perms_count: number
  scope_label: string
  menus: string[]
}

export interface ViewAsOption {
  value: string
  label: string
  /** Tree depth below the organization (locations only): 0 is the organization itself. */
  depth?: number
}

/** A user the admin can look at: the row in the "A user" list. */
export interface ViewAsUser {
  uuid: string
  name: string
  /** Second line: "Editor · Arusha Branch" (GET /view-as/users: role_label · primary_location). */
  sub?: string
  /** Locations they are assigned to (primary first). "Start at location" shows when there is more than one. */
  locations?: ViewAsOption[]
}

/** Where the dialog gets its data: the page injects the API-backed loaders, the Design page injects samples. */
export interface ViewAsLoaders {
  users: (q: string, signal: AbortSignal) => Promise<ViewAsUser[]>
  /** Custom roles only. */
  roles: (signal: AbortSignal) => Promise<ViewAsOption[]>
  /** The main roles a preview may start from (the platform's and the product's); without it, Viewer, Editor, Admin. */
  mainRoles?: (signal: AbortSignal) => Promise<ViewAsOption[]>
  locations: (signal: AbortSignal) => Promise<ViewAsOption[]>
  preview: (params: { main_role: string; role_uuid?: string; location_uuid?: string }, signal: AbortSignal) => Promise<ViewAsPreview>
}
