import { defineBackend } from '@/app/backend'
import type { ListPage } from '@/app/data'

/*
 * A phone whose records come from a server that is not Bootbox's: its own paths and its own page shape, turned into
 * the list contract here. The kit's API keeps sign-in and the rest; a product installs it as src/backend/index.ts
 * (export default otherServer), the example's test installs it with setBackend().
 */
const ERP = 'https://erp.example/api/v2'

interface ErpPage<T> {
  items: T[]
  page: number
  pages: number
  size: number
  count: number
}

const erp = async <T>(path: string, init: RequestInit = {}): Promise<T> => {
  const res = await fetch(`${ERP}${path}`, { ...init, headers: { Accept: 'application/json', 'Content-Type': 'application/json' } })
  if (!res.ok) throw new Error(`The ERP refused: ${res.status}`)
  return (await res.json()) as T
}

const resource = (module: string) => module.toLowerCase()

export const otherServer = defineBackend({
  data: {
    async list<T>(module: string, query: { params?: { page?: number; per_page?: number } } = {}): Promise<ListPage<T>> {
      const page = await erp<ErpPage<T>>(`/${resource(module)}?page=${query.params?.page ?? 1}&size=${query.params?.per_page ?? 25}`)
      return { data: page.items, meta: { current_page: page.page, last_page: page.pages, per_page: page.size, total: page.count } }
    },
    view: <T>(module: string, id: string) => erp<T>(`/${resource(module)}/${id}`),
    save: <T>(module: string, record: Record<string, unknown>, id?: string) =>
      erp<T>(id ? `/${resource(module)}/${id}` : `/${resource(module)}`, { method: id ? 'PATCH' : 'POST', body: JSON.stringify(record) }),
    remove: async (module: string, id: string) => void (await erp(`/${resource(module)}/${id}`, { method: 'DELETE' })),
    action: <T>(module: string, name: string, id: string, input: Record<string, unknown> = {}) =>
      erp<T>(`/${resource(module)}/${id}:${name}`, { method: 'POST', body: JSON.stringify(input) }),
  },
})
