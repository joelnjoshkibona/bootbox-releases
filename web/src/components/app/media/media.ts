import { inject, provide, reactive, type InjectionKey } from 'vue'
import { api, apiContext, API_URL } from '@/app/lib/api'

/**
 * Media module client (FRONTEND_RULES → "Backend contract"):
 *   POST /media/attach (multipart, field `file`: any member, for a form), GET /media/list, GET /media/{uuid}/info,
 *   GET /media/{uuid}/download (needs the bearer token, so it is fetched as a blob).
 * Fields hold media uuids; uploads land in Media at once (unattached media is cleaned after 24h).
 */

export type FileKind = 'image' | 'pdf' | 'sheet' | 'doc' | 'video'
export type MediaAccept = 'any' | 'image' | 'pdf'
/** The four kinds a file question can allow; FilePicker `kinds` takes a list of these. */
export type UploadKind = 'pdf' | 'image' | 'doc' | 'sheet'

/** File extensions per allowed kind (the server also sniffs the content). No old .doc / .xls: they can carry macros. */
export const KIND_EXTENSIONS: Record<UploadKind, string[]> = {
  pdf: ['pdf'],
  image: ['jpg', 'jpeg', 'png', 'webp'],
  doc: ['docx'],
  sheet: ['xlsx'],
}

/** The allowed kind a file belongs to, by its extension, or null (a GIF, a CSV and a video are not allowed kinds). */
export function uploadKindOf(name: string): UploadKind | null {
  const ext = /\.([a-z0-9]+)$/i.exec(name)?.[1]?.toLowerCase() ?? ''
  return (Object.keys(KIND_EXTENSIONS) as UploadKind[]).find((k) => KIND_EXTENSIONS[k].includes(ext)) ?? null
}

/** The `accept` attribute of the hidden file input for these kinds. */
export const acceptAttrFor = (kinds: UploadKind[]): string => kinds.flatMap((k) => KIND_EXTENSIONS[k].map((e) => `.${e}`)).join(',')

/** Icon per file kind; the label is t(`media.types.${kind}`). */
export const FTYPE: Record<FileKind, { icon: string }> = {
  image: { icon: 'Image' },
  pdf: { icon: 'FileText' },
  sheet: { icon: 'Sheet' },
  doc: { icon: 'FileType' },
  video: { icon: 'Film' },
}

export interface MediaItem {
  id: string
  name: string
  type: FileKind
  size: number
  by?: string
  at?: string
  /** A displayable URL (an object URL for local uploads). */
  url?: string | null
  /** Placeholder artwork index for seeded images without a file (demos). */
  art?: number
  unattached?: boolean
}

export const fmtSize = (b: number) => (b < 1024 ? `${b} B` : b < 1048576 ? `${(b / 1024).toFixed(0)} KB` : `${(b / 1048576).toFixed(1)} MB`)

export const typeOfName = (n: string, mime = ''): FileKind =>
  mime.startsWith('image/') || /\.(png|jpe?g|webp|gif|svg)$/i.test(n)
    ? 'image'
    : /\.pdf$/i.test(n) || mime === 'application/pdf'
      ? 'pdf'
      : /\.(xlsx?|csv)$/i.test(n)
        ? 'sheet'
        : /\.(mp4|mov|webm)$/i.test(n) || mime.startsWith('video/')
          ? 'video'
          : 'doc'

export interface MediaListQuery {
  search?: string
  accept: MediaAccept
}

/** Thrown by upload(): `retryable` is false when the server refused the file itself. */
export class MediaUploadError extends Error {
  constructor(
    message: string,
    public retryable: boolean,
  ) {
    super(message)
  }
}

export interface MediaSource {
  info(id: string): Promise<MediaItem>
  list(query: MediaListQuery, signal?: AbortSignal): Promise<MediaItem[]>
  upload(file: File, onProgress: (percent: number) => void, signal: AbortSignal): Promise<MediaItem>
  download(item: MediaItem): Promise<Blob>
  /** Takes a picked file back (the respondent source deletes it from the attempt); the Media source keeps unattached files for the clean-up job. */
  remove?(id: string): Promise<void>
}

interface MediaRow {
  uuid: string
  original_name?: string
  mime_type?: string
  size?: number
  created_at?: string
  creator?: { name?: string } | null
}

export function fromMediaRow(row: MediaRow): MediaItem {
  const name = row.original_name ?? row.uuid
  return { id: row.uuid, name, type: typeOfName(name, row.mime_type ?? ''), size: Number(row.size ?? 0), by: row.creator?.name ?? undefined, at: row.created_at ?? undefined }
}

function authHeaders(): Record<string, string> {
  const h: Record<string, string> = { Accept: 'application/json' }
  if (apiContext.token) h.Authorization = `Bearer ${apiContext.token}`
  if (apiContext.organization) h['X-Organization'] = apiContext.organization
  if (apiContext.locationId) h['X-Location-Id'] = String(apiContext.locationId)
  return h
}

export const apiMediaSource: MediaSource = {
  async info(id) {
    const res = await api<{ data: MediaRow }>(`/media/${encodeURIComponent(id)}/info`)
    return fromMediaRow(res.data)
  },
  async list(query, signal) {
    const filters: Record<string, unknown> = {}
    if (query.search?.trim()) filters.original_name = { operator: 'contains', value: query.search.trim() }
    if (query.accept === 'image') filters.mime_type = { operator: 'begins', value: 'image/' }
    if (query.accept === 'pdf') filters.mime_type = { operator: 'eq', value: 'application/pdf' }
    const res = await api<{ data: { data?: MediaRow[] } | MediaRow[] }>('/media/list', { query: { filters, params: { per_page: 60, sort: 'created_at', order: 'desc' } }, signal })
    const rows = Array.isArray(res.data) ? res.data : (res.data?.data ?? [])
    return rows.map(fromMediaRow)
  },
  upload(file, onProgress, signal) {
    return new Promise((resolve, reject) => {
      const xhr = new XMLHttpRequest()
      xhr.open('POST', `${API_URL}/media/attach`)
      Object.entries(authHeaders()).forEach(([k, v]) => xhr.setRequestHeader(k, v))
      xhr.upload.onprogress = (e) => e.lengthComputable && onProgress((e.loaded / e.total) * 100)
      xhr.onload = () => {
        let json: { data?: MediaRow; message?: string; errors?: Record<string, string[]> } | null = null
        try {
          json = JSON.parse(xhr.responseText)
        } catch {
          json = null
        }
        if (xhr.status >= 200 && xhr.status < 300 && json?.data) resolve(fromMediaRow(json.data))
        else reject(new MediaUploadError(json?.errors?.file?.[0] ?? json?.message ?? '', xhr.status >= 500 || xhr.status === 429))
      }
      xhr.onerror = () => reject(new MediaUploadError('', true))
      xhr.onabort = () => reject(new DOMException('Aborted', 'AbortError'))
      signal.addEventListener('abort', () => xhr.abort())
      const body = new FormData()
      body.append('file', file)
      xhr.send(body)
    })
  },
  async download(item) {
    const res = await api<Response>(`/media/${encodeURIComponent(item.id)}/download`, { raw: true })
    if (!res.ok) throw new Error(res.statusText)
    return res.blob()
  },
}

export const mediaSourceKey: InjectionKey<MediaSource> = Symbol('mediaSource')

export function provideMediaSource(source: MediaSource) {
  provide(mediaSourceKey, source)
  return source
}

export function useMediaSource(): MediaSource {
  return inject(mediaSourceKey, apiMediaSource)
}

/** Per-source item cache: what a picker knows about each media id (shared by every picker). */
type Entry = { state: 'loading' } | { state: 'failed' } | { state: 'ok'; item: MediaItem }
const stores = new WeakMap<MediaSource, ReturnType<typeof createStore>>()

function createStore(source: MediaSource) {
  const items = reactive<Record<string, Entry>>({})
  const thumbs = new Map<string, Promise<string | null>>()
  return {
    items,
    remember(item: MediaItem) {
      items[item.id] = { state: 'ok', item }
    },
    load(id: string) {
      if (items[id]) return
      items[id] = { state: 'loading' }
      source
        .info(id)
        .then((item) => (items[id] = { state: 'ok', item }))
        .catch(() => (items[id] = { state: 'failed' }))
    },
    /** An object URL for an image that lives behind the authenticated download endpoint. */
    thumb(item: MediaItem): Promise<string | null> {
      let p = thumbs.get(item.id)
      if (!p) {
        p = source
          .download(item)
          .then((blob) => URL.createObjectURL(blob))
          .catch(() => null)
        thumbs.set(item.id, p)
      }
      return p
    },
  }
}

export function useMediaStore(source: MediaSource = useMediaSource()) {
  let store = stores.get(source)
  if (!store) {
    store = createStore(source)
    stores.set(source, store)
  }
  return store
}

/** Saves a media file the user asked to download (fetched as a blob with the session token). */
export async function saveMedia(source: MediaSource, item: MediaItem) {
  const blob = await source.download(item)
  const url = URL.createObjectURL(blob)
  const a = document.createElement('a')
  a.href = url
  a.download = item.name
  document.body.appendChild(a)
  a.click()
  a.remove()
  setTimeout(() => URL.revokeObjectURL(url), 1000)
}

/**
 * A form knows when a file of it is still uploading, so it cannot be saved without it (a test
 * found a record saved before its photo had been handed over). The form provides it; every FilePicker inside counts in.
 */
export const uploadsKey: InjectionKey<{ busy: number }> = Symbol('uploads')
export function provideUploads(): { busy: number } {
  const uploads = reactive({ busy: 0 })
  provide(uploadsKey, uploads)
  return uploads
}
export const useUploads = (): { busy: number } | null => inject(uploadsKey, null)

