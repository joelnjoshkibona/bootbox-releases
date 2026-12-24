/// <reference types="vite/client" />

declare module 'virtual:bootbox-icons' {
  import type { Component } from 'vue'
  /** icons the code names, in app.js (build/lucideIcons.ts). */
  export const staticIcons: Record<string, Component>
  /** one dynamic import per other Lucide icon file. */
  export const loaders: Record<string, () => Promise<{ default: Component }>>
  /** names whose file is not their kebab-case. */
  export const aliases: Record<string, string>
}
