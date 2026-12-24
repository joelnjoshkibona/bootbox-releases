import { defineModule } from '@/app/modules'
import { routes } from './routes'

/** the Sync page and the conflict screen (sync mode), or Data and backups (on-the-phone mode). */
export default defineModule({
  key: 'Sync',
  modes: ['phone', 'sync'],
  routes,
})
