import type { Component } from 'vue'

/**
 * finds a Lucide icon by name. Icons the code names are in app.js (`staticIcons`); any other icon (a name that
 * only data holds, such as the icon a menu or another record stores) is fetched once from its own small file and kept.
 * A failed fetch (offline, a dropped connection) is retried, sooner when the browser comes back online, so a known
 * icon always arrives in the end. Unknown names resolve to null and show nothing, as before.
 */
export interface IconSources {
  staticIcons: Record<string, Component>
  loaders: Record<string, () => Promise<{ default: Component }>>
  aliases: Record<string, string>
}

/** `XIcon` and `LucideX` are Lucide's other export names for `X`. */
export function baseName(name: string): string {
  if (name.length > 6 && name.startsWith('Lucide') && /[A-Z0-9]/.test(name[6])) return name.slice(6)
  if (name.length > 4 && name.endsWith('Icon')) return name.slice(0, -4)
  return name
}

/** kebab-case, the way Lucide names its icon files (build/iconNames.ts uses the same function). */
export function fileOf(name: string): string {
  return name
    .replace(/([a-z0-9])([A-Z])/g, '$1-$2')
    .replace(/([A-Z])([A-Z][a-z])/g, '$1-$2')
    .replace(/([a-zA-Z])([0-9])/g, '$1-$2')
    .toLowerCase()
}

const own = (o: object, k: string) => Object.prototype.hasOwnProperty.call(o, k)

export function createIconLoader(src: IconSources, opts: { retryMs?: (attempt: number) => number } = {}) {
  const retryMs = opts.retryMs ?? ((n: number) => Math.min(30_000, 1000 * 2 ** n))
  const loaded = new Map<string, Component>()
  const pending = new Map<string, Promise<Component>>()

  function fileFor(name: string): string | null {
    if (!name) return null
    const base = baseName(name)
    for (const n of base === name ? [name] : [base, name]) {
      if (own(src.aliases, n)) return src.aliases[n]
      if (own(src.loaders, fileOf(n))) return fileOf(n)
    }
    return null
  }

  function staticOf(name: string): Component | undefined {
    if (!name) return undefined
    if (own(src.staticIcons, name)) return src.staticIcons[name]
    const base = baseName(name)
    return own(src.staticIcons, base) ? src.staticIcons[base] : undefined
  }

  /** The icon now: its component, `null` for a name Lucide does not have, `undefined` while it still has to load. */
  function now(name: string): Component | null | undefined {
    const s = staticOf(name)
    if (s) return s
    const file = fileFor(name)
    if (!file) return null
    return loaded.get(file)
  }

  function wait(attempt: number): Promise<void> {
    return new Promise((resolve) => {
      const done = () => {
        clearTimeout(timer)
        if (typeof window !== 'undefined') window.removeEventListener('online', done)
        resolve()
      }
      const timer = setTimeout(done, retryMs(attempt))
      if (typeof window !== 'undefined') window.addEventListener('online', done)
    })
  }

  /** Resolves with the icon (null for an unknown name); never rejects, it retries until the file arrives. */
  function load(name: string): Promise<Component | null> {
    const s = now(name)
    if (s !== undefined) return Promise.resolve(s)
    const file = fileFor(name) as string
    let p = pending.get(file)
    if (!p) {
      p = (async () => {
        for (let attempt = 0; ; attempt++) {
          try {
            const c = (await src.loaders[file]()).default
            loaded.set(file, c)
            return c
          } catch {
            await wait(attempt)
          }
        }
      })()
      pending.set(file, p)
    }
    return p
  }

  return { now, load }
}

/**
 * every icon name a user can pick (the icon pickers): the files in the map as names (`list-checks` → ListChecks),
 * kept only where the name finds its file again, sorted.
 */
export function iconNamesOf(loaders: Record<string, unknown>, staticIcons: Record<string, unknown> = {}): string[] {
  const lazy = Object.keys(loaders)
    .map((file) => file.split('-').map((w) => w.charAt(0).toUpperCase() + w.slice(1)).join(''))
    .filter((name) => own(loaders, fileOf(name)))
  // the ones the code names are in app.js, under their plain names (not the XIcon / LucideX copies)
  const bundled = Object.keys(staticIcons).filter((n) => baseName(n) === n)
  return [...new Set([...lazy, ...bundled])].sort()
}

