import { defineModule } from '@/app/modules'
import { routes } from './routes'

/** a user's API keys (the avatar menu). */
export default defineModule({
  key: 'ApiKeys',
  routes,
})
