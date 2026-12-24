import { local } from '@/app/data/local'

export interface LockStatus {
  has_pin: boolean
  tries_left: number
}
export interface PinCheck {
  ok: boolean
  tries_left?: number
  sign_out?: boolean
}

/** The phone's own PIN store (/api/local/lock/*, in every data mode): the PIN is hashed on the phone and never sent anywhere. */
export const lockApi = {
  status: () => local<LockStatus>('/lock'),
  setPin: (pin: string, current?: string) => local<PinCheck>('/lock/pin', { method: 'POST', body: { pin, ...(current ? { current } : {}) } }),
  verify: (pin: string) => local<Required<PinCheck>>('/lock/verify', { method: 'POST', body: { pin } }),
  clear: () => local<LockStatus>('/lock/clear', { method: 'POST' }),
}
