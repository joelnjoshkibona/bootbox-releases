import { defineModule } from '@/app/modules'
import { routes } from './routes'

/** every module's dated records on one page. */
export default defineModule({
  key: 'Calendar',
  routes,
})
