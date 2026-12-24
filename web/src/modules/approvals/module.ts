import { backend } from '@/app/backend'
import { defineModule } from '@/app/modules'
import { routes } from './routes'

export default defineModule({
  key: 'Approvals',
  routes,
  // Home's cards: what waits for the user's sign-off, then what they asked of others (where the backend has approvals)
  dashboardWidgets: [
    { key: 'approvals.waiting', order: 200, shown: () => backend().capabilities.approvals, component: () => import('@/modules/approvals/pages/WaitingForYou.vue') },
    { key: 'approvals.asked', order: 201, shown: () => backend().capabilities.approvals, component: () => import('@/modules/approvals/pages/AskedOfYou.vue') },
  ],
})
