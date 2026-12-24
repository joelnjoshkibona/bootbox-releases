import { defineModule } from '@/app/modules'
import { routes } from './routes'

export default defineModule({
  key: 'Dashboard',
  // the first screen unless a product module claims it with `home: true`
  home: 'fallback',
  routes,
})
