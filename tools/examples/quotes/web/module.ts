import { defineModule, type ModuleTab } from '@/app/modules'
import { routes } from './routes'

/** The quote's tabs: a link can open any of them, in a record dialog, from any module. */
const tabs = [
  { key: 'overview', label: 'quotes.tabs.overview' },
  { key: 'lines', label: 'quotes.tabs.lines' },
  { key: 'history', label: 'quotes.tabs.history' },
] as const satisfies readonly ModuleTab[]

declare module '@/app/modules' {
  interface RecordTabMap {
    Quotes: (typeof tabs)[number]['key']
  }
}

export default defineModule({
  key: 'Quotes',
  routes,
  // a link to a quote anywhere opens its details page in a record dialog.
  path: 'quotes',
  label: 'quotes.record',
  tabs,
  page: () => import('@/modules/quotes/pages/QuotesDetailPage.vue'),
  // openForm('quotes.create', { prefill }) and ?form=quotes.create open the form from anywhere.
  forms: { create: { component: () => import('@/modules/quotes/pages/QuotesFormDialog.vue'), title: 'quotes.form.newTitle' } },
})
