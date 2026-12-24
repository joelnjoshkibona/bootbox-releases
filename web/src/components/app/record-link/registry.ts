import { markRaw, type Component } from 'vue'

/**
 * Related-record preview (FRONTEND_RULES → Details pages): a link opens the target module's OWN details panel in a
 * side sheet. Each module registers its panel once; the panel receives `{ id, preview: true }` and emits `close`.
 */
const panels = new Map<string, Component>()

export function registerRelatedPanel(module: string, panel: Component): void {
  panels.set(module, markRaw(panel))
}

export function relatedPanel(module: string): Component | undefined {
  return panels.get(module)
}
