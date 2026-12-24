import { describe, expect, it, vi, beforeEach } from 'vitest'
import { _resetWorkflows, useWorkflow } from '@/app/lib/workflowStatuses'

/* A locked status (the module's `locked`, else a terminal one), and a gallery list. */
vi.mock('vue-i18n', () => ({ useI18n: () => ({ t: (k: string) => k }) }))
vi.mock('@/components/ui/MediaView.vue', () => ({ default: { props: ['value', 'title'], template: '<span data-testid="media-view">{{ value }}</span>' } }))

beforeEach(() => _resetWorkflows())

describe('a locked status', () => {
  it('is locked when it says so, else when it is terminal', () => {
    const w = useWorkflow('quote', [
      { code: 'draft', label: 'Draft', tone: 'muted', sort_order: 1 },
      { code: 'approved', label: 'Approved', tone: 'ok', sort_order: 2, locked: true },
      { code: 'accepted', label: 'Accepted', tone: 'ok', sort_order: 3, is_terminal: true },
    ])
    expect(w.rows.value.map((s) => [s.code, w.locked(s)])).toEqual([['draft', false], ['approved', true], ['accepted', true]])
  })
})
