import { defineModule } from '@/app/modules'
import { rootRoutes, routes } from './routes'

export default defineModule({
  key: 'Auth',
  modes: ['connected', 'sync'],  // needs the server
  rootRoutes,
  // the user's own account, opened from Profile: two-step verification and trusted devices
  routes,
})
