import { defineModule } from '@/app/modules'

/** one country's wards (Tanzania): a location's ward, which fills in its region and district. */
export default defineModule({
  key: 'Wards',
  extraFields: [
    {
      on: 'Locations',
      key: 'ward_id',
      label: 'wards.field',
      feature: 'wards',
      after: 'address',
      view: (record) => (record.ward as { label: string } | null | undefined)?.label,
      component: () => import('@/modules/wards/pages/LocationWardField.vue'),
    },
  ],
})
