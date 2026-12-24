import { defineModule } from '@/app/modules'
import { routes } from './routes'

export default defineModule({
  key: 'Approvals',
  modes: ['connected', 'sync'],  // needs the server
  routes,
})
