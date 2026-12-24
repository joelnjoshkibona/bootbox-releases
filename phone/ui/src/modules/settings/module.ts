import { defineModule } from '@/app/modules'
import { routes } from './routes'

export default defineModule({
  key: 'Settings',
  modes: ['connected', 'sync'],  // needs the server
  routes,
})
