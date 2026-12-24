/** api/lang, where the API's copy of the export strings lives. */
export const API_LANG: string
/** The web's languages: the folders of its own words. */
export const LANGUAGES: string[]
/** Keys (a trailing dot: every key under it) the API's export columns use. */
export const EXPORT_KEYS: string[]
/** Every key (a trailing dot: every key under it) a module's `*Csv.php` asks for with `$t->t(…)`. */
export function csvKeys(modulesDir?: string): string[]
/** The export strings of one locale, flat and sorted. */
export function exportStrings(locale: string, root?: string): Record<string, string>
/** The text of api/lang/{locale}/exports.json as the script writes it. */
export function exportStringsFile(locale: string): string
