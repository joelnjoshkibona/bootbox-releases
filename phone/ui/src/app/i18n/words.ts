type Messages = Record<string, any> // eslint-disable-line @typescript-eslint/no-explicit-any -- nested message trees

/**
 * A product's words: the platform's terms (organization, location) renamed, and whole messages replaced by key, from
 * src/product/words/{en,sw}.json, which a product writes and Bootbox never does:
 *
 *   { "terms": { "location": "Depot", "locations": "Depots", "aLocation": "a depot" },
 *     "messages": { "locations.details.saved": "Depot saved" } }
 *
 * A platform message links a term instead of saying the word, always braced so the punctuation after it stays its own:
 * "Search @.lower:{'terms.locations'}". Swahili is optional: a key a product leaves out keeps the platform's Swahili.
 */
export interface ProductWords {
  terms?: Record<string, string>
  messages?: Record<string, string>
  /**
   * A language the platform has no folder for, added by the product: its name in its own words and its Intl tag
   * (its "name" and "intl", as a language.json gives them). Its words are the messages and terms above; the rest shows in English.
   */
  language?: { name: string; intl: string }
}

/** The platform's terms, each with its three forms: one, many and with its article. */
export const TERMS: Record<string, readonly [one: string, many: string, withArticle: string]> = {
  organization: ['organization', 'organizations', 'anOrganization'],
  location: ['location', 'locations', 'aLocation'],
}

/** The base messages with a product's words laid over them; the base is not changed. */
export function withProductWords(base: Messages, words: ProductWords | undefined): Messages {
  const out: Messages = structuredClone(base)
  if (!words) return out
  out.terms = { ...(out.terms ?? {}), ...(words.terms ?? {}) }
  if (words.language) out.language = { ...(out.language ?? {}), ...words.language }
  for (const [key, text] of Object.entries(words.messages ?? {})) {
    const path = key.split('.')
    let at = out
    for (const part of path.slice(0, -1)) at = at[part] = typeof at[part] === 'object' && at[part] !== null ? at[part] : {}
    at[path[path.length - 1]] = text
  }
  return out
}

/** What is wrong with a product's words against the platform's messages: an unknown key, a term missing a form. */
export function productWordsProblems(base: Messages, words: ProductWords, language: string): string[] {
  const problems: string[] = []
  const forms = Object.values(TERMS).flat()
  for (const name of Object.keys(words.terms ?? {})) {
    if (!forms.includes(name)) problems.push(`${language}: terms.${name} is not a platform term (${forms.join(', ')})`)
  }
  for (const [term, termForms] of Object.entries(TERMS)) {
    const given = termForms.filter((f) => words.terms?.[f] !== undefined)
    if (given.length && given.length < termForms.length) problems.push(`${language}: the ${term} term needs all of ${termForms.join(', ')}`)
  }
  for (const key of Object.keys(words.messages ?? {})) {
    const found = key.split('.').reduce<unknown>((at, part) => (at && typeof at === 'object' ? (at as Messages)[part] : undefined), base)
    if (typeof found !== 'string') problems.push(`${language}: messages.${key} is not a platform message`)
  }
  return problems
}

/** A linked term in a message, braced or not: @:{'terms.location'}, @.lower:terms.locations. */
export const LINKED_TERM = /@(?:\.(?:lower|upper|capitalize))?:(?:\{'terms\.\w+'\}|terms\.\w+)/g

/** Every message (dotted key, text) of a nested tree. */
export function leaves(tree: Messages, prefix = ''): [string, string][] {
  return Object.entries(tree).flatMap(([k, v]) => (typeof v === 'string' ? [[prefix + k, v] as [string, string]] : v && typeof v === 'object' ? leaves(v, `${prefix}${k}.`) : []))
}
