/** Laravel answers may wrap the payload in `{ data }`; the contract does not, so unwrap only when needed. */
export function payload<T>(res: unknown): T {
  const r = res as Record<string, unknown> | null
  if (r && typeof r === 'object' && 'data' in r && !('token' in r) && !('next' in r) && r.data && typeof r.data === 'object' && !Array.isArray(r.data)) return r.data as T
  return res as T
}
