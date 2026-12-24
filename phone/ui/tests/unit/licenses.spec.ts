import fs from 'node:fs'
import os from 'node:os'
import path from 'node:path'
import { describe, expect, it } from 'vitest'
import { licensesOf } from '../../build/licenses'

/* Open-source licenses ask that their text goes with every copy of the app: the list holds each package that is in it, and names one whose text is missing (a release build stops on it). */
describe('open-source licenses', () => {
  it('lists the packages in the app with their texts, not the tools or the product’s own, and names one without a text', () => {
    const root = fs.mkdtempSync(path.join(os.tmpdir(), 'licenses-'))
    const put = (file: string, text: string) => { fs.mkdirSync(path.dirname(path.join(root, file)), { recursive: true }); fs.writeFileSync(path.join(root, file), text) }
    put('node_modules/vue/package.json', JSON.stringify({ name: 'vue', version: '3.5.43', license: 'MIT' }))
    put('node_modules/vue/LICENSE', 'Copyright (c) 2018-present, Yuxi (Evan) You')
    put('vendor/laravel/framework/LICENSE.md', 'Copyright (c) Taylor Otwell')
    put('vendor/kilima/quiet/README.md', 'no license here')
    put('licenses/amina.txt', 'Copyright (c) Amina')
    put('vendor/composer/installed.json', JSON.stringify({
      'dev-package-names': ['pest/pest'],
      packages: [
        { name: 'laravel/framework', version: 'v13.17.0', license: ['MIT'] },
        { name: 'pest/pest', version: '4.0.0', license: ['MIT'] },
        { name: 'bootbox/biometric', version: '1.0.0', license: ['proprietary'] },
        { name: 'amina/plugin', version: '1.2.0', license: ['MIT'] },
        { name: 'kilima/quiet', version: '1.0.0', license: ['MIT'] },
      ],
    }))
    const { list, missing } = licensesOf([path.join(root, 'node_modules/vue')], path.join(root, 'vendor'), path.join(root, 'licenses'))
    expect(list.map((l) => [l.name, l.version, l.text])).toEqual([
      ['amina/plugin', '1.2.0', 'Copyright (c) Amina'],
      ['laravel/framework', '13.17.0', 'Copyright (c) Taylor Otwell'],
      ['vue', '3.5.43', 'Copyright (c) 2018-present, Yuxi (Evan) You'],
    ])
    expect(missing).toEqual(['kilima/quiet'])
    fs.rmSync(root, { recursive: true })
  })
})
