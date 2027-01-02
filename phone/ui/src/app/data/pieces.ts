import { ApiError } from '@/app/lib/api'
import { BASE, local } from './local'

/** The app's own server takes 16 MB in one message, and a text of bytes is a third longer than they are. */
export const PIECE = 6 * 1024 * 1024

const base64Of = (blob: Blob) => new Promise<string>((done, failed) => {
  const reader = new FileReader()
  reader.onload = () => done(String(reader.result).split(',')[1] ?? '')
  reader.onerror = () => failed(reader.error ?? new Error('the file could not be read'))
  reader.readAsDataURL(blob)
})

/** Sends a file of any size to the app's own server, piece by piece; answers the key it lies under there. */
export async function sendPieces(blob: Blob): Promise<string> {
  const key = crypto.randomUUID?.() ?? '10000000-1000-4000-8000-100000000000'.replace(/[018]/g, (c) => (Number(c) ^ (crypto.getRandomValues(new Uint8Array(1))[0] & (15 >> (Number(c) / 4)))).toString(16))
  for (let at = 0; at < blob.size; at += PIECE) await local(`/pieces/${key}`, { method: 'POST', body: { at, data: await base64Of(blob.slice(at, at + PIECE)) } })
  return key
}

/** A kept file (`local:<id>`) of any size, read part by part. */
export async function readParts(ref: string): Promise<Blob> {
  const parts: Blob[] = []
  let type = ''
  for (let at = 0; ; ) {
    const res = await fetch(`${BASE}/files/${ref.slice('local:'.length)}/part?at=${at}`)
    if (!res.ok) throw new ApiError(res.status, res.statusText, {}, null)
    const part = await res.blob()
    if (!part.size) return new Blob(parts, { type })
    type ||= part.type
    parts.push(part)
    at += part.size
  }
}
