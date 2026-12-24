import { api } from '@/app/lib/api'
import { payload } from '@/app/lib/payload'

/** What a user's ID card carries (POST /scenarios/users/{uuid}/id-card). */
export interface IdCard {
  name: string
  badge_number: string | null
  username: string
}

export const scenariosApi = {
  async idCard(uuid: string): Promise<IdCard> {
    return payload<IdCard>(await api(`/scenarios/users/${uuid}/id-card`, { method: 'POST' }))
  },
}
