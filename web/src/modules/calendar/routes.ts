import type { RouteRecordRaw } from 'vue-router'

/** the calendar, under /:org. */
export const routes: RouteRecordRaw[] = [
  {
    path: 'calendar',
    name: 'calendar',
    component: () => import('@/modules/calendar/pages/CalendarPage.vue'),
    meta: { label: 'calendar.title' },
  },
]
