import { defineBackend } from '@/app/backend'

/*
 * {{name}}'s server: {{api_url}}. It is not a Bootbox API, so this adapter says what it answers instead.
 * Every method left out stays Bootbox's own call (src/app/backend/index.ts, `kitBackend`), which this server may not
 * have: replace each one the app uses, and turn off what the server does not offer (the shell then hides it).
 *
 * Methods (each returns what kitBackend's does): login, confirm, resend, logout, profile, organizations, enter, menus,
 * slugAvailable, createOrganization, ping, select, notifications, markNotificationRead, registerDevice, removeDevice,
 * workflowStatuses, appVersion, forgotPassword, sendResetCode, resetPassword, forgotPasswordUrl. Headers and another
 * answer shape: contextHeaders, check. A module's own data goes through its own calls (src/modules/<name>/).
 */
export default defineBackend({
  capabilities: {
    // what a Bootbox API offers and this server, until said otherwise, does not
    organizations: false,
    serverMenus: false,
    notifications: false,
    approvals: false,
    push: false,
    sync: false,
    forgotPassword: false,
    twoFactor: false,
    drafts: false,
    media: false,
  },
})
