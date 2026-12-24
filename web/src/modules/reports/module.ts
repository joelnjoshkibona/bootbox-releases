import { defineModule } from '@/app/modules'
import { routes } from './routes'

/** the reports the modules declare, and the report viewer. */
export default defineModule({
  key: 'Reports',
  routes,
})
