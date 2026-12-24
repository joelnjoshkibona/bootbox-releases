import { describe, expect, it } from 'vitest'
import { logsBack, timelineTarget } from '@/app/lib/logs'

describe('logs: where an entry goes', () => {
  it('opens errors, activity and queue runs, and nothing for the request bookends', () => {
    expect(timelineTarget({ type: 'error', uuid: 'e1' }, 'acme')).toBe('/acme/logs/errors/e1')
    expect(timelineTarget({ type: 'activity', uuid: 'a1' }, 'acme')).toBe('/acme/logs/activity/a1')
    expect(timelineTarget({ type: 'queue', uuid: 'q1' }, 'acme')).toBe('/acme/queue/q1')
    expect(timelineTarget({ type: 'request_in', uuid: 'r1' }, 'acme')).toBeNull()
    expect(timelineTarget({ type: 'response_out', uuid: 'r1' }, 'acme')).toBeNull()
    expect(timelineTarget({ type: 'error', uuid: '' }, 'acme')).toBeNull()
  })

  it('goes back to ?back= when it is an in-app path, else to the list tab', () => {
    expect(logsBack({ back: '/acme/logs?tab=requests' }, 'acme', 'errors')).toBe('/acme/logs?tab=requests')
    expect(logsBack({}, 'acme', 'errors')).toEqual({ path: '/acme/logs', query: {} })
    expect(logsBack({}, 'acme', 'activity')).toEqual({ path: '/acme/logs', query: { tab: 'activity' } })
    expect(logsBack({ back: '//evil.example' }, 'acme', 'requests')).toEqual({ path: '/acme/logs', query: { tab: 'requests' } })
    expect(logsBack({ back: 'https://evil.example' }, 'acme', 'requests')).toEqual({ path: '/acme/logs', query: { tab: 'requests' } })
  })
})
