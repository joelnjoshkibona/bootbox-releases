import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

const nativeCall = vi.fn(async () => ({}))
vi.mock('@/app/lib/native', () => ({ IS_APP: false, nativeCall: (...a: unknown[]) => nativeCall(...(a as [])) }))

import { followBackWith, onBackPressed, phoneBack, stopPhoneBack, takeBack } from '@/app/lib/phoneBack'

const press = () => document.dispatchEvent(new CustomEvent('native-event', { detail: { event: 'Blutrixx\\DeviceUtils\\Events\\BackPressed', payload: {} } }))

describe('phoneBack: Back delivered by the plugin (SetBackIntercept)', () => {
  let back: ReturnType<typeof vi.spyOn>
  beforeEach(() => {
    vi.useFakeTimers()
    back = vi.spyOn(window.history, 'back').mockImplementation(() => {})
    globalThis.fetch = vi.fn(async () => new Response('{"enabled":true}', { status: 200 })) as typeof fetch
    nativeCall.mockClear()
    document.body.innerHTML = ''
  })
  afterEach(() => {
    stopPhoneBack()
    back.mockRestore()
    vi.useRealTimers()
  })

  it('asks the plugin for every press, and a press reaches the page', async () => {
    expect(await takeBack()).toBe(true)
    expect(fetch).toHaveBeenCalledWith('/device/back-intercept', expect.objectContaining({ method: 'POST', body: '{"enabled":true}' }))
    window.history.replaceState({ back: '/org', current: '/org/messages/t/1' }, '')
    press()
    expect(back).toHaveBeenCalledOnce()
  })

  it('closes an open sheet first and stays', () => {
    window.history.replaceState({ back: '/org' }, '')
    document.body.innerHTML = '<div role="dialog" data-state="open"></div>'
    const esc = vi.fn()
    document.querySelector('[role="dialog"]')!.addEventListener('keydown', esc)
    onBackPressed()
    expect(esc).toHaveBeenCalledOnce()
    expect(back).not.toHaveBeenCalled()
  })

  it('on the first screen: "press back again", and a second press within 2 s puts the app in the background', () => {
    window.history.replaceState({ back: null, current: '/org' }, '')
    onBackPressed()
    expect(phoneBack.hint).toBe(true)
    expect(nativeCall).not.toHaveBeenCalled()
    onBackPressed()
    expect(nativeCall).toHaveBeenCalledWith('System.MinimizeApp')
    expect(back).not.toHaveBeenCalled()
  })

  it('a menu page with nothing behind goes to the first page; only the first page offers to leave', () => {
    const went: string[] = []
    followBackWith((p) => went.push(p), () => '/org')
    window.history.replaceState({ back: null, current: '/org/messages/settings' }, '', '/org/messages/settings')
    onBackPressed()
    expect(went).toEqual(['/org'])
    expect(phoneBack.hint).toBe(false)

    window.history.replaceState({ back: null, current: '/org' }, '', '/org/')
    onBackPressed()
    expect(went).toEqual(['/org'])
    expect(phoneBack.hint).toBe(true)

    // a page with its own Back still goes to its parent first
    document.body.innerHTML = '<button data-phone-back="/org/messages/settings"></button>'
    window.history.replaceState({ back: null }, '', '/org/messages/backup')
    onBackPressed()
    expect(went).toEqual(['/org', '/org/messages/settings'])
    followBackWith(() => {})
    window.history.replaceState(null, '', '/')
  })
})
