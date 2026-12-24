/** One product as the list and the form read it (the API's record, or the phone's copy of it). */
export interface ProductsRow {
  uuid: string
  name: string
  sku: string | null
  price: number
  version?: number
  updated_at?: string
}
