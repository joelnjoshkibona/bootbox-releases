import { describe, expect, it } from 'vitest'
import { agenda, itemsOn, monthGrid, rangeOf, segment, step, weekDays, type CalendarItem } from '@/components/app/calendar/calendar'

/* the calendar's days, weeks (Monday first) and bars. */
const item = (title: string, start: string, end: string | null = null): CalendarItem => ({ module: 'Tasks', uuid: title, title, start, end })

describe('the calendar', () => {
  it('lays a month out in six Monday-first weeks', () => {
    const g = monthGrid('2026-11-21') // 1 November 2026 is a Sunday
    expect(g).toHaveLength(6)
    expect(g[0][0]).toBe('2026-10-26')
    expect(g[0][6]).toBe('2026-11-01')
    expect(g[5][6]).toBe('2026-12-06')
    expect(weekDays('2026-11-21')).toEqual(['2026-11-16', '2026-11-17', '2026-11-18', '2026-11-19', '2026-11-20', '2026-11-21', '2026-11-22'])
  })

  it('asks for what a view shows, and steps by its span', () => {
    expect(rangeOf('month', '2026-11-21')).toEqual({ start: '2026-10-26', end: '2026-12-06' })
    expect(rangeOf('week', '2026-11-21')).toEqual({ start: '2026-11-16', end: '2026-11-22' })
    expect(rangeOf('agenda', '2026-11-21')).toEqual({ start: '2026-11-21', end: '2026-12-20' })
    expect(step('month', '2026-01-31', 1)).toBe('2026-02-01')
    expect(step('month', '2026-01-15', -1)).toBe('2025-12-01')
    expect(step('week', '2026-11-21', 1)).toBe('2026-11-28')
  })

  it('puts a record on its days, and a bar across the week it spans', () => {
    const project = item('Shop', '2026-11-18', '2026-11-30')
    const task = item('Count', '2026-11-20')
    expect(itemsOn([task, project], '2026-11-20').map((i) => i.title)).toEqual(['Shop', 'Count'])
    expect(itemsOn([task, project], '2026-11-17')).toEqual([])
    const week = weekDays('2026-11-21')
    expect(segment(project, week)).toEqual({ from: 2, to: 6, before: false, after: true })
    expect(segment(project, weekDays('2026-11-25'))).toEqual({ from: 0, to: 6, before: true, after: true })
    expect(segment(project, weekDays('2026-12-01'))).toEqual({ from: 0, to: 0, before: true, after: false })
    expect(segment(task, weekDays('2026-11-30'))).toBeNull()
    expect(agenda([task, project], '2026-11-19', 3).map((d) => [d.day, d.items.length])).toEqual([['2026-11-19', 1], ['2026-11-20', 2], ['2026-11-21', 1]])
  })
})
