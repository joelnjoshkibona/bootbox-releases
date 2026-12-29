// evaluated before createWebHistory below, so the app's Back guard sits under the router's first entry.
import { installBackend } from '@/app/backend'
import { productBackend } from '@/app/backend/product'
import { createRouter, createWebHistory, type RouteRecordRaw } from 'vue-router'
import { modules, withScreens } from '@/app/modules'
import { formPageRoutes } from '@/app/forms'
import { installCurtain } from '@/app/router/curtain'
import type { SearchScope } from '@/components/app/header-search'
import { installGuards } from '@/app/router/guards'
import { installConnection } from '@/app/lib/connection'

declare module 'vue-router' {
  interface RouteMeta {
    /** Reachable without signing in. */
    public?: boolean
    /** 'auth': sign-in screens, which do not play the page curtain between each other. */
    area?: 'auth'
    /** Route under /:org: the organization must be one of the user's (guards.ts). */
    org?: boolean
    /** i18n key of the page name shown in "Opening {page}…" on the curtain. */
    label?: string
    /** false: never play the curtain for this route. */
    curtain?: boolean
    /** Contextual top-bar search for this page; no scope hides the search box. */
    search?: SearchScope
    /** The form this page draws ('invoices.create'), for a form that opens as a page (app/forms.ts). */
    form?: string
  }
}

// the routes are what the modules declare (src/modules/*/module.ts); nothing is listed here.
for (const m of modules) m.setup?.()

// a module may draw one page of another instead (ModuleDefinition.screens)
const routes: RouteRecordRaw[] = withScreens([
  ...modules.flatMap((m) => m.rootRoutes ?? []),
  {
    path: '/:org',
    component: () => import('@/app/frame/OrgLayout.vue'),
    meta: { org: true },
    children: [
      ...modules.flatMap((m) => m.routes ?? []),
      // a form opened as a full page (Open full page on its dialog, or a link): ?form=<module>.<mode>&lock[…]=…&draft=…
      { path: 'form', name: 'form-page', component: () => import('@/app/pages/FormPage.vue'), meta: { label: 'curtain.pages.default' } },
      // the forms that open as a page from the start: /:org/invoices/create, /:org/invoices/<uuid>/edit
      ...formPageRoutes(() => import('@/app/pages/FormPage.vue')),
      // A menu link whose module has no page yet: "Coming soon", or "No access" without its permission.
      { path: ':section/:rest(.*)*', name: 'module', component: () => import('@/app/pages/ModulePage.vue'), meta: { label: 'curtain.pages.default' } },
    ],
  },
  { path: '/:pathMatch(.*)*', name: 'not-found', component: () => import('@/app/pages/NotFoundPage.vue'), meta: { public: true } },
])

export const router = createRouter({
  // a product may be served under a path (vite build --base=/v2/); VITE_ROUTER_BASE when its pages and its files
  // live under different paths (pages at /v2/, files at /v2-static/), so no folder in the web root shadows the pages.
  history: createWebHistory(import.meta.env.VITE_ROUTER_BASE || import.meta.env.BASE_URL),
  routes,
})

installBackend(productBackend) // the backend's own headers and answer check, before the first request
installGuards(router)
for (const m of modules) for (const guard of m.guards ?? []) router.beforeEach(guard) // the modules' own, after the platform's
installCurtain(router) // after the guards: a redirect must not close the curtain twice
installConnection(router) // No connection instead of empty pages
