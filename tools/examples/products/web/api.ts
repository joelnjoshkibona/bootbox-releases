import type { ChildParent } from '@/app/modules'
import { api } from '@/app/lib/api'
import { payload } from '@/app/lib/payload'

/** One product as the API sends it (/products/…). */
export interface ProductsRow {
  uuid: string
  name: string
  sku: string | null
  price: number
  created_at: string | null
  updated_at?: string | null
  creator?: { name: string } | null
  updater?: { name: string } | null
}
export interface ProductsInput {
  name: string
  sku?: string | null
  price: number
}

/** under a parent's child tab the same calls go through its routes (/{parent path}/{uuid}/{tab key}/…). */
export const productsBase = (parent?: ChildParent) => (parent ? `/${parent.path}/${parent.uuid}/${parent.key}` : '/products')

export const productsApi = {
  listPath: '/products/list',
  view: async (uuid: string) => payload<ProductsRow>(await api(`/products/${uuid}/view`)),
  create: async (body: ProductsInput, parent?: ChildParent) => payload<ProductsRow>(await api(`${productsBase(parent)}/create`, { method: 'POST', body })),
  edit: async (uuid: string, body: Partial<ProductsInput>, parent?: ChildParent) => payload<ProductsRow>(await api(`${productsBase(parent)}/${uuid}/edit`, { method: 'PUT', body })),
}
