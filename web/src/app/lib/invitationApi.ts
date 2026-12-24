import { api } from '@/app/lib/api'

/** The Accept invitation page's endpoints. All public: the invitation token is the only key. */
export type InvitationState = 'valid' | 'used' | 'expired' | 'invalid'
export type InvitationChannel = 'email' | 'sms' | 'none'

export interface InvitationInfo {
  state: InvitationState
  organization?: string | null
  inviter?: string | null
  name?: string | null
  channel?: InvitationChannel
  contact?: string | null
  sign_in_as?: string | null
  /** The server's Minimum Password Length setting, which the password checklist shows. */
  password_min_length?: number
}

interface Envelope<T> {
  data: T
}

export const invitationApi = {
  lookup: (token: string) => api<Envelope<InvitationInfo>>('/invitations/lookup', { method: 'POST', body: { token } }).then((r) => r.data),
  /** Sends the code; when no channel can carry one the ticket comes back at once. */
  start: (token: string) => api<Envelope<{ channel: InvitationChannel; contact?: string | null; ticket?: string }>>('/invitations/verify', { method: 'POST', body: { token } }).then((r) => r.data),
  resend: (token: string) => api('/invitations/resend-otp', { method: 'POST', body: { token } }),
  checkCode: (token: string, otp: string) => api<Envelope<{ ticket: string }>>('/invitations/otp', { method: 'POST', body: { token, otp } }).then((r) => r.data.ticket),
  setPassword: (token: string, ticket: string, password: string) => api('/invitations/set-password', { method: 'POST', body: { token, ticket, password, password_confirmation: password } }),
}
