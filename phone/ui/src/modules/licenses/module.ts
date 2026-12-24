import { defineModule } from '@/app/modules'
import { routes } from './routes'

/** Open-source licenses: the software in the app with its license texts, on Profile › Open-source licenses. */
export default defineModule({
  key: 'Licenses',
  routes,
})
