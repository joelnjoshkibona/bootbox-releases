import { readdirSync, readFileSync, existsSync } from 'node:fs'
import { join } from 'node:path'
import { describe, expect, it } from 'vitest'
import { collectDashboardWidgets, collectSettingsTabs, loadModules, type ModuleDefinition } from '@/app/modules'

/** Modules on the web: a module is a folder that declares itself; nothing about it is listed elsewhere. */
const SRC = join(__dirname, '..', '..', 'src')
const folders = readdirSync(join(SRC, 'modules'))

describe('modules load themselves', () => {
  it('every module folder has a module.ts with defineModule and a unique key', () => {
    const keys = new Set<string>()
    for (const dir of folders) {
      const file = join(SRC, 'modules', dir, 'module.ts')
      expect(existsSync(file), `${dir}/module.ts`).toBe(true)
      const text = readFileSync(file, 'utf8')
      expect(text, dir).toMatch(/export default defineModule\(/)
      const key = /defineModule\(\{\s*key: '([^']+)'/.exec(text)?.[1]
      expect(key, `${dir} names its key`).toBeTruthy()
      expect(keys.has(key!), `${key} used twice`).toBe(false)
      keys.add(key!)
    }
  })

  it('a module’s routes only open its own pages', () => {
    for (const dir of folders) {
      for (const file of ['routes.ts', 'module.ts']) {
        const p = join(SRC, 'modules', dir, file)
        if (!existsSync(p)) continue
        for (const [, target] of readFileSync(p, 'utf8').matchAll(/import\('@\/modules\/([\w-]+)\//g)) expect(target, `${dir}/${file}`).toBe(dir)
      }
    }
  })

  it('the router lists no module by hand', () => {
    const router = readFileSync(join(SRC, 'app', 'router', 'index.ts'), 'utf8')
    expect(router).not.toMatch(/@\/modules\/(?!auth\/home)/)
  })

  it('every module’s locales come in each of the app’s languages, file for file', () => {
    const codes = readdirSync(join(SRC, 'app', 'i18n', 'locales')).sort()
    for (const dir of folders) {
      const root = join(SRC, 'modules', dir, 'locales')
      if (!existsSync(root)) continue
      expect(readdirSync(root).sort(), dir).toEqual(codes)
      for (const code of codes) expect(readdirSync(join(root, code)).sort(), `${dir}/${code}`).toEqual(readdirSync(join(root, 'en')).sort())
    }
  })

  it('the loader refuses a repeated key and a module without one', () => {
    const def = (key: string): { default: ModuleDefinition } => ({ default: { key } })
    expect(() => loadModules({ '../modules/a/module.ts': def('Tasks'), '../modules/b/module.ts': def('Tasks') })).toThrow(/used twice/)
    expect(() => loadModules({ '../modules/a/module.ts': { default: {} as ModuleDefinition } })).toThrow(/defineModule/)
    expect(loadModules({ '../modules/a/module.ts': def('Tasks') }).map((m) => m.key)).toEqual(['Tasks'])
  })

  it('collects the Home cards of every module in order and refuses a repeated key', () => {
    const A = { template: '<i />' }
    const B = { template: '<b />' }
    const mods: ModuleDefinition[] = [{ key: 'Tasks' }, { key: 'Tickets' }]
    mods[0].dashboardWidgets = [{ key: 'mywork', component: A, order: 20, permission: 'Tasks.list' }]
    mods[1].dashboardWidgets = [{ key: 'triage', component: B, order: 10 }]
    expect(collectDashboardWidgets(mods).map((w) => [w.key, w.permission])).toEqual([['triage', undefined], ['mywork', 'Tasks.list']])
    mods[1].dashboardWidgets = [{ key: 'mywork', component: B }]
    expect(() => collectDashboardWidgets(mods)).toThrow(/declared twice/)
  })
})

describe('a module adds its own Settings tabs', () => {
  const A = { render: () => null }
  const B = { render: () => null }

  it('in their order, after General and before Notifications and Security, with their permission and layout', () => {
    const mods: ModuleDefinition[] = [
      { key: 'Tasks', settingsTabs: [{ key: 'tasks', label: 'tasks.settings', component: A, order: 20, permission: 'Tasks.edit' }] },
      { key: 'Billing', settingsTabs: [{ key: 'billing', label: 'billing.settings', component: B, order: 10, wide: true, editPermission: 'Billing.manage' }] },
    ]
    expect(collectSettingsTabs(mods).map((tab) => [tab.key, tab.permission, tab.editPermission, tab.wide])).toEqual([
      ['billing', undefined, 'Billing.manage', true],
      ['tasks', 'Tasks.edit', undefined, false],
    ])
  })

  it('refuses a key used twice or a core tab', () => {
    expect(() => collectSettingsTabs([{ key: 'X', settingsTabs: [{ key: 'security', label: 'x', component: A }] }])).toThrow(/core tab/)
    expect(() =>
      collectSettingsTabs([
        { key: 'X', settingsTabs: [{ key: 'same', label: 'x', component: A }] },
        { key: 'Y', settingsTabs: [{ key: 'same', label: 'y', component: B }] },
      ]),
    ).toThrow(/declared twice/)
  })
})

