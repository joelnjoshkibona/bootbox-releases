import { whenParts } from '@/app/lib/relativeTime'

/** "just now", "5 min ago", "yesterday" for the sync line and page (the words are dashboard.when.*). */
export function ago(iso: string | null, t: (k: string, p?: Record<string, unknown>, n?: number) => string): string {
  if (!iso) return t('phone.sync.never')
  const p = whenParts(iso.includes('T') || iso.endsWith('Z') ? iso : iso.replace(' ', 'T') + 'Z')
  const words = 'n' in p ? t(`dashboard.when.${p.key}`, { n: p.n }, p.n) : t(`dashboard.when.${p.key}`)
  return words.charAt(0).toLowerCase() + words.slice(1) // it sits inside a sentence: "Last synced just now"
}
