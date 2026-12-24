import { defineModule } from '@/app/modules'
import { routes } from './routes'

/** Background health (B5): the checks the modules supply (`defineModule({ health })`), on Profile › Background health. */
export default defineModule({
  key: 'BackgroundHealth',
  routes,
})
