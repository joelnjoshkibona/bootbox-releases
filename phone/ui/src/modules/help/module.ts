import { defineModule } from '@/app/modules'
import { routes } from './routes'

/** Help and guides: the articles with a section "On the phone", built into the app; Profile › Help and guides. */
export default defineModule({
  key: 'Help',
  routes,
  menu: [{ key: 'help', title: 'phone.help.title', icon: 'LifeBuoy', path: '/help', group: 'you' }],
})
