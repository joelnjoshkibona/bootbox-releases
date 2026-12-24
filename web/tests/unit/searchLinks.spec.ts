import { describe, expect, it } from 'vitest'
import { defineComponent } from 'vue'
import { createMemoryHistory, createRouter } from 'vue-router'
import { searchResultTo } from '@/app/lib/searchLinks'

const Page = defineComponent({ render: () => null })
const router = createRouter({
  history: createMemoryHistory(),
  routes: [
    { path: '/:org', component: Page, children: [
      { path: 'roles', name: 'roles', component: Page },
      { path: 'roles/:uuid', name: 'role', component: Page },
      { path: 'users', name: 'users', component: Page },
    ] },
    { path: '/:pathMatch(.*)*', name: 'not-found', component: Page },
  ],
})

describe('a global search result', () => {
  it('opens its record when the module has a record page', () => {
    expect(searchResultTo(router, '/kilima-retail/roles', { id: 'r-1', title: 'Field officer' })).toBe('/kilima-retail/roles/r-1')
  })

  it("goes to the module's list, searched for its title, when there is no record page", () => {
    expect(searchResultTo(router, '/kilima-retail/users', { id: 'u-1', title: 'Amina Juma' })).toEqual({ path: '/kilima-retail/users', query: { search: 'Amina Juma' } })
  })
})
