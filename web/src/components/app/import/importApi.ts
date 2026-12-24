import { API_URL, api, apiContext, apiHeaders, apiHooks } from '@/app/lib/api'
import { fileNameFrom } from '@/components/app/list-card/exportList'

/*
 * A module's import, on the API (/imports/{Module}/…): its template, the file read (headers, a suggested mapping),
 * the values that name nothing or more than one, the check (a dry run), and the start (a run).
 */
export interface ImportField {
  key: string
  label: string
  required: boolean
  refers: string | null
  choices: boolean
}
export interface ImportRead {
  token: string
  file: string
  headers: string[]
  rows: number
  fields: ImportField[]
  match: string[]
  mapping: Record<string, string | null>
}
export interface ImportValue {
  field: string
  label: string
  refers: string | null
  value: string
  rows: number
  state: 'unknown' | 'ambiguous'
  candidates: { id: number | string; label: string }[]
  options: { id: number | string; label: string }[]
}
export interface ImportWrongRow {
  row: number
  why: string
}
export interface ImportCheck {
  rows: number
  new: number
  existing: number
  wrong: number
  wrong_rows: ImportWrongRow[]
}
export interface ImportPlan {
  token: string
  mapping: Record<string, string | null>
  values: Record<string, Record<string, number | string>>
  context?: Record<string, unknown>
  exists: 'skip' | 'update'
  wrong: 'nothing' | 'skip'
}
export interface ImportRun {
  uuid: string
  title?: string
}

const base = (module: string) => `/imports/${module}`
const data = <T>(p: Promise<{ data: T }>) => p.then((r) => r.data)

export const importApi = {
  read(module: string, file: File) {
    const form = new FormData()
    form.append('file', file)
    return data(api<{ data: ImportRead }>(`${base(module)}/read`, { method: 'POST', body: form }))
  },
  values: (module: string, plan: Omit<ImportPlan, 'exists' | 'wrong'>) => data(api<{ data: { values: ImportValue[] } }>(`${base(module)}/values`, { method: 'POST', body: plan })).then((d) => d.values),
  check: (module: string, plan: ImportPlan) => data(api<{ data: ImportCheck }>(`${base(module)}/check`, { method: 'POST', body: plan })),
  /** 202 with a run; with no runs on the API, the import's result at once (no uuid). */
  start: (module: string, plan: ImportPlan) => data(api<{ data: ImportRun & Record<string, unknown> }>(`${base(module)}/start`, { method: 'POST', body: plan })),

  /** Saves the template (Excel) in the browser's downloads; resolves to its name, or null when it failed. */
  async template(module: string): Promise<string | null> {
    try {
      const res = await fetch(`${API_URL}${base(module)}/template`, { headers: apiHeaders('application/octet-stream') })
      if (res.status === 401 && apiContext.token) apiHooks.onUnauthorized?.()
      if (!res.ok) return null
      const name = fileNameFrom(res.headers.get('Content-Disposition')) ?? `${module.toLowerCase()} - import template.xlsx`
      const url = URL.createObjectURL(await res.blob())
      const a = document.createElement('a')
      a.href = url
      a.download = name
      document.body.appendChild(a)
      a.click()
      a.remove()
      setTimeout(() => URL.revokeObjectURL(url), 0)
      return name
    } catch {
      return null
    }
  },
}

/** "Name *" and "name" read the same: case, spaces, underscores and the required mark ignored. */
export const sameHeader = (s: string) => s.toLowerCase().replace(/[\s_*-]+/g, '')
