/**
 * The pure half of the icon split (no Node APIs, so unit tests can import it). The Vite plugin in lucideIcons.ts
 * reads Lucide's barrel and the source files and hands them to these functions.
 */
import { baseName, fileOf } from '../src/components/ui/icon/loader.ts'

export { baseName, fileOf }

/** Lucide's barrel (dist/esm/lucide-vue-next.js): every export name, mapped to its icon file (without `.js`). */
export function parseLucideExports(barrel: string): Map<string, string> {
  const names = new Map<string, string>()
  for (const m of barrel.matchAll(/export\s*\{([^}]*)\}\s*from\s*['"]\.\/icons\/([^'"]+)\.js['"]/g)) {
    for (const part of m[1].split(',')) {
      const name = part.trim().match(/^default\s+as\s+([A-Za-z0-9_$]+)$/)?.[1]
      if (name) names.set(name, m[2])
    }
  }
  return names
}

/** Export names that are icons under their plain name (drops the `XIcon` / `LucideX` copies when `X` exists). */
export function plainNames(all: Map<string, string>): Map<string, string> {
  const out = new Map<string, string>()
  for (const [name, file] of all) {
    const base = baseName(name)
    if (base !== name && all.get(base) === file) continue
    out.set(name, file)
  }
  return out
}

/** Icon names a source file spells as a whole string literal ('Check', "Plus", `Store`, name="Eye"). */
export function iconNamesIn(source: string, known: Map<string, string>): Set<string> {
  const found = new Set<string>()
  for (const m of source.matchAll(/['"`]([A-Z][A-Za-z0-9]*)['"`]/g)) {
    const name = baseName(m[1])
    if (known.has(name)) found.add(name)
  }
  return found
}

/**
 * The source of `virtual:bootbox-icons`:
 * - `staticIcons`: the icons the code names, imported from their own files (they stay in app.js);
 * - `loaders`: one dynamic import per other icon file (each its own small chunk, fetched when first shown);
 * - `aliases`: the other names whose file is not their kebab-case (Lucide's older names, a few digit spellings).
 */
export function iconsModule(staticNames: Iterable<string>, plain: Map<string, string>, iconDir: string): string {
  // One import per static icon file; every plain name of that file (an old alias too) points at it.
  const importOf = new Map<string, string>()
  for (const n of [...new Set(staticNames)].sort()) {
    const file = plain.get(n)
    if (file && !importOf.has(file)) importOf.set(file, n)
  }
  const files = [...importOf.keys()]
  const local = new Map(files.map((f, i) => [f, `I${i}`]))
  const statEntries: string[] = []
  const aliases: Record<string, string> = {}
  for (const [name, file] of [...plain].sort(([a], [b]) => (a < b ? -1 : 1))) {
    if (local.has(file)) statEntries.push(`${JSON.stringify(name)}: ${local.get(file)}`)
    else if (fileOf(name) !== file) aliases[name] = file
  }
  const lazyFiles = [...new Set(plain.values())].filter((f) => !local.has(f)).sort()
  const lines = [
    // Straight from each icon's file, not the barrel: importing the barrel would pull every icon into app.js.
    ...files.map((f) => `import ${local.get(f)} from ${JSON.stringify(`${iconDir}/${f}.js`)}`),
    `export const staticIcons = { ${statEntries.join(', ')} }`,
    `export const loaders = {`,
    ...lazyFiles.map((f) => `  ${JSON.stringify(f)}: () => import(${JSON.stringify(`${iconDir}/${f}.js`)}),`),
    `}`,
    `export const aliases = ${JSON.stringify(aliases)}`,
  ]
  return lines.join('\n') + '\n'
}
