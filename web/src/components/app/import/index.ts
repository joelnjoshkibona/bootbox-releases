import { openModal } from '@/app/composables/useModal'
import ImportWizard from '@/components/app/import/ImportWizard.vue'

export { default as ImportWizard } from '@/components/app/import/ImportWizard.vue'
export { importApi, sameHeader, type ImportCheck, type ImportField, type ImportPlan, type ImportRead, type ImportValue } from '@/components/app/import/importApi'

/** What an Import button opens: the module (Tasks), what its rows are called, and a scoped list's fixed fields. */
export interface ImportOptions {
  module: string
  noun: string
  context?: Record<string, unknown>
  fixed?: { label: string; value: string }[]
}

/** Opens the import wizard for a module's list (ListShare's Import). */
export const openImport = (o: ImportOptions) => openModal(ImportWizard, { ...o })
