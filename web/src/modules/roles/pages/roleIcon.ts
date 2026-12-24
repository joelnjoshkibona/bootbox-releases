import type { RoleRow } from '@/modules/roles/pages/roles'

/** Crown for the locked Owner, Shield for a main role, ShieldPlus for a custom one (prototype roleIcon). */
export const roleIcon = (r: Pick<RoleRow, 'locked' | 'role_type'>): string => (r.locked ? 'Crown' : r.role_type === 'system' ? 'Shield' : 'ShieldPlus')
