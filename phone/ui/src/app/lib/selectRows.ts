import { backend } from '@/app/backend'

/** The rows of GET /select/{module} with each option's `data` kept, for the phone's own pickers. */
export async function selectRows<T>(module: string, query: Record<string, unknown> = {}, signal?: AbortSignal): Promise<{ value: string; label: string; sub?: string; data: T }[]> {
  let body = ((await backend().select(module, query, signal)) ?? {}) as Record<string, unknown>
  if (body.data && !Array.isArray(body.data) && typeof body.data === 'object') body = body.data as Record<string, unknown>
  const list = Array.isArray(body.data) ? body.data : []
  return list.map((r) => {
    const o = r as { value?: string; id?: string; uuid?: string; label?: string; sub?: string; data?: T }
    return { value: String(o.uuid ?? o.value ?? o.id ?? ''), label: o.label ?? '', sub: o.sub, data: (o.data ?? o) as T }
  })
}
