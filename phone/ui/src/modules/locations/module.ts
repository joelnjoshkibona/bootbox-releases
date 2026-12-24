import { defineModule } from '@/app/modules'
import { routes } from './routes'

/** The organization's locations: the list, a location's page, New, Edit and Delete, on the kit's API. */
export default defineModule({
  key: 'Locations',
  modes: ['connected', 'sync'], // needs the server
  routes,
  menu: [{ key: 'locations', title: 'locations.menu', icon: 'MapPin', path: '/locations', perm: 'Locations.list', group: 'manage' }],
})
