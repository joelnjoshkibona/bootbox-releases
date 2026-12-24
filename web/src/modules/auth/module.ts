import { defineModule } from '@/app/modules'
import { rootRoutes, routes } from './routes'

export default defineModule({
  key: 'Auth',
  rootRoutes,
  routes,
})
