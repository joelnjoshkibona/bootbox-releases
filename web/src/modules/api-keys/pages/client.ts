import { api } from '@/app/lib/api'
import { payload } from '@/app/lib/payload'
import type { ContextBody } from '@/app/forms'

/** a key as the page shows it; never its secret, apart from the answer to its making. */
export interface ApiKey {
  uuid: string
  name: string
  prefix: string
  scopes: string[]
  rate_limit: number
  last_used_at: string | null
  expires_at: string | null
  status: 'active' | 'expired'
  user: { uuid: string; name: string } | null
  created_at: string | null
  secret?: string
}

export interface NewKey extends ContextBody {
  name: string
  scopes: string[]
  rate_limit: number
  expires_at: string
}

export const apiKeysClient = {
  async list(): Promise<{ keys: ApiKey[]; scopes: string[]; all: boolean }> {
    return payload(await api('/api-keys'))
  },
  async make(body: NewKey): Promise<ApiKey> {
    return payload(await api('/api-keys', { method: 'POST', body: { ...body, expires_at: body.expires_at || null } }))
  },
  async revoke(uuid: string): Promise<void> {
    await api(`/api-keys/${uuid}`, { method: 'DELETE' })
  },
}
