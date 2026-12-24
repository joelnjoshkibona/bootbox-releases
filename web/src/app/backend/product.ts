import type { Backend } from './types'

/**
 * the product's own backend, src/backend/index.ts (product code), when it has one; null keeps the kit's API.
 * Kept apart from ./index.ts: the product's file imports defineBackend from there, so ./index.ts must be complete
 * before the product's file runs. The router installs it at start-up.
 */
export const productBackend: Backend | null =
  Object.values(import.meta.glob<{ default: Backend }>('../../backend/index.ts', { eager: true }))[0]?.default ?? null
