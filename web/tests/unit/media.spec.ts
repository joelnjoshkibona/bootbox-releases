import { describe, expect, it } from 'vitest'
import { fromMediaRow, typeOfName } from '@/components/app/media/media'

describe('media helpers', () => {
  it('classifies files by name and mime type', () => {
    expect(typeOfName('logo.PNG')).toBe('image')
    expect(typeOfName('scan', 'image/jpeg')).toBe('image')
    expect(typeOfName('terms.pdf')).toBe('pdf')
    expect(typeOfName('q3.xlsx')).toBe('sheet')
    expect(typeOfName('clip.mov')).toBe('video')
    expect(typeOfName('notes.docx')).toBe('doc')
  })

  it('maps a Media row to a picker item keyed by uuid', () => {
    expect(fromMediaRow({ uuid: 'u1', original_name: 'a.pdf', mime_type: 'application/pdf', size: 10, created_at: '2026-10-10', creator: { name: 'Amina Juma' } })).toEqual({ id: 'u1', name: 'a.pdf', type: 'pdf', size: 10, by: 'Amina Juma', at: '2026-10-10' })
  })
})
