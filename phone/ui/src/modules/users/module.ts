import { defineModule } from '@/app/modules'
import { routes } from './routes'

export default defineModule({
  key: 'Users',
  modes: ['connected', 'sync'],  // needs the server
  routes,
})
