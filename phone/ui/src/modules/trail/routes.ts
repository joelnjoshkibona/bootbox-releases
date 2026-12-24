import type { RouteRecordRaw } from 'vue-router'

/**
 * A build without the trail carries none of its pages (nor the map library). The switch is read here, not through
 * TRAIL_ON from ./trail: Vite 8's bundler only drops the import() of a branch it can see is dead in this same file, and
 * would otherwise still write TrailMap's file (and leaflet's styles into app.css). Keep it in step with TRAIL_ON.
 */
export const routes: RouteRecordRaw[] =
  import.meta.env.VITE_LOCATION_TRAIL === '1' ? [{ path: 'trail', name: 'trail', component: () => import('./screens/TrailMap.vue') }] : []
