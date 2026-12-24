/**
 * A module's status map (prototype STAT, LSTAT, RQ_STATUS): one entry per status value.
 * `label` is an i18n key (t(label)); `cls` is the pill fill + text, `dot` the 6px dot color.
 * Color never carries meaning alone: every pill shows its word.
 */
export interface StatusDef {
  label: string
  cls: string
  dot: string
}

export type StatusMap = Record<string, StatusDef>

const registry = new Map<string, StatusMap>()

/** Modules register their map once (in their lib.ts) and pass its name as `map`. */
export function registerStatusMap(name: string, map: StatusMap): void {
  registry.set(name, map)
}

export function resolveStatusMap(map: StatusMap | string | undefined): StatusMap | undefined {
  return typeof map === 'string' ? registry.get(map) : map
}
