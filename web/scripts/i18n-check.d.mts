/** Keys whose words in another language are rightly the same as the English, with the reason. */
export const SAME_AS_ENGLISH: Record<string, string>
/** Every problem found between locales/en and every other language's folder; empty when they are right. */
export function checkLocales(roots?: string | string[]): string[]
/** Lines not yet in a language (English is shown), filled by checkLocales(). */
export const warnings: string[]
/** The app's locale folder and every module's. */
export const LOCALE_ROOTS: string[]
