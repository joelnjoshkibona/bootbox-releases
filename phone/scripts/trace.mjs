#!/usr/bin/env node
/**
 * Turns the places of an error in the app log into files and lines of the source.
 *
 *   npm run trace -- 1.2.0-7 "TypeError: … at load app.js:1:2345 < Home-1a2b.js:1:99"
 *   npm run trace -- 1.2.0-7-bundle2 < exported-log.txt
 *
 * The first word names the release: version, build and, on a bundle update, its number. Its source maps were kept by
 * scripts/release.sh on the machine that made it ($BOOTBOX_SOURCE_MAPS, else ~/.bootbox-source-maps), never in the app.
 */
import { existsSync, readFileSync } from 'node:fs'
import { createRequire } from 'node:module'
import { homedir } from 'node:os'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'

const phone = join(dirname(fileURLToPath(import.meta.url)), '..')
const { SourceMapConsumer } = createRequire(join(phone, 'ui/package.json'))('source-map-js')

const [release, ...words] = process.argv.slice(2)
const fail = (why) => {
  console.error(why)
  process.exit(1)
}
if (!release) fail('Which release? npm run trace -- <version>-<build> "<the error>"')
const env = existsSync(join(phone, '.env')) ? readFileSync(join(phone, '.env'), 'utf8') : ''
const appId = (env.match(/^NATIVEPHP_APP_ID=(.*)$/m)?.[1] ?? '').replace(/["']/g, '').trim()
const folder = join(process.env.BOOTBOX_SOURCE_MAPS ?? join(homedir(), '.bootbox-source-maps'), appId, release)
if (!existsSync(folder)) fail(`No source maps at ${folder}: they are on the machine that made this release.`)

const maps = new Map()
const mapOf = (file) => {
  const path = join(folder, `${file}.map`)
  if (!maps.has(file)) maps.set(file, existsSync(path) ? new SourceMapConsumer(JSON.parse(readFileSync(path, 'utf8'))) : null)
  return maps.get(file)
}
const text = words.length ? words.join(' ') : readFileSync(0, 'utf8')
console.log(
  text.replace(/([\w.-]+\.js):(\d+):(\d+)/g, (all, file, line, column) => {
    // a place counts its columns from 1, a source map from 0
    const at = mapOf(file)?.originalPositionFor({ line: Number(line), column: Number(column) - 1 })
    return at?.source ? `${at.source.replace(/^(\.\.\/)+/, '')}:${at.line}${at.name ? ` (${at.name})` : ''}` : all
  }),
)
