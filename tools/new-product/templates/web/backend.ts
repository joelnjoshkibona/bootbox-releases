import { defineBackend } from '@/app/backend'

/*
 * {{name}}'s server: {{api_url}}. It is not a Bootbox API, so this adapter says what it answers instead.
 * Every method left out stays Bootbox's own call (src/app/backend/index.ts, `kitBackend`), which this server may not
 * have: replace each one the app uses, and turn off what the server does not offer (the shell then hides it).
 *
 * Methods (each returns what kitBackend's does): login, confirm, resend, logout, profile, organizations, enter, menus
 * (the sidebar: only what it lists is reachable), list, ping. Headers and another answer shape: contextHeaders, check.
 * Forgot password elsewhere: forgotPasswordUrl. The core screens' data (Users, Roles, Locations, Logs, Queue) under the
 * server's own addresses: modules, select, modulePaths. A module's own data goes through its own calls
 * (src/modules/<name>/).
 */
export default defineBackend({
  capabilities: {
    // what a Bootbox API offers and this server, until said otherwise, does not
    createOrganizations: false,
    serverDrafts: false,
    media: false,
    search: false,
    notifications: false,
    viewAs: false,
    accessRequests: false,
    securitySettings: false,
    approvals: false,
    platformStats: false,
    locationExtras: false,
    twoFactor: false,
  },
})
