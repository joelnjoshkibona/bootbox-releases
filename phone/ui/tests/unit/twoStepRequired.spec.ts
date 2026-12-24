import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { api, ApiError, apiContext, apiHooks } from '../../src/app/lib/api'
import { isTwoStepRefusal, owesTwoStep } from '../../src/app/lib/twoStepOwed'

/*
 * An organization that requires an authenticator app holds a user without one at the setup step: the app follows the
 * profile while the server can be asked, and any request the server refuses for it brings the step, whatever asked.
 * With no server (this phone) or no signal, nothing changes: the requirement is the server's.
 */
const refused = { status: false, code: 403, reason: 'two_step_required', message: 'Set up two-step verification to continue.', data: null }

describe('when the setup step holds the user', () => {
  it('the profile says the step is owed, and there is a server to set it up with', () => {
    const online = { onPhone: false, offline: false }
    expect(owesTwoStep({ two_step_owed: true }, online)).toBe(true)
    expect(owesTwoStep({ two_step_owed: false }, online)).toBe(false)
    // an older server, or no profile yet: nothing is held
    expect(owesTwoStep({}, online)).toBe(false)
    expect(owesTwoStep(null, online)).toBe(false)
  })

  it('an app with no server, or one without signal, works on as before', () => {
    expect(owesTwoStep({ two_step_owed: true }, { onPhone: true, offline: false })).toBe(false)
    expect(owesTwoStep({ two_step_owed: true }, { onPhone: false, offline: true })).toBe(false)
  })

  it('only the server refusing for the step counts, not any other 403', () => {
    expect(isTwoStepRefusal(403, refused)).toBe(true)
    expect(isTwoStepRefusal(403, { message: 'This action is unauthorized.' })).toBe(false)
    expect(isTwoStepRefusal(401, refused)).toBe(false)
    expect(isTwoStepRefusal(403, null)).toBe(false)
  })
})

describe('a request refused until the step is done', () => {
  let told: string[] = []
  beforeEach(() => {
    told = []
    apiContext.token = 'token'
    apiContext.organization = 'kilima-retail'
    apiHooks.onTwoStepRequired = (path) => told.push(path)
  })
  afterEach(() => {
    apiHooks.onTwoStepRequired = null
    apiContext.token = null
    apiContext.organization = null
    vi.unstubAllGlobals()
  })
  const answering = (status: number, body: unknown) => vi.stubGlobal('fetch', vi.fn(async () => new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } })))

  it('brings the step whatever screen asked, and the screen still gets its failure', async () => {
    answering(403, refused)
    const failure = await api('/approvals/pending').then(() => null, (e: ApiError) => e)
    expect(failure).toBeInstanceOf(ApiError)
    expect(failure?.status).toBe(403)
    expect(told).toEqual(['/approvals/pending'])
  })

  it('a permission the user lacks stays the screen’s own No access', async () => {
    answering(403, { status: false, code: 403, message: 'This action is unauthorized.', data: null })
    await api('/users').catch(() => undefined)
    expect(told).toEqual([])
  })
})
